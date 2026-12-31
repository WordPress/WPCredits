<?php
/**
 * The hours a mentor says they gave: the question once a month on the Mentor Report Card, and what is kept.
 *
 * What is pinned here and why:
 *
 * - **Months are the site's:** the month a moment is in, the month just ended and the last twelve, at 23:30 on 31 December
 *   and 00:30 on 1 January site time, in a time zone ahead of and behind UTC, and for a February of 29 days.
 * - **What a box starts at:** the hours of the mentor's past, not canceled calls and sessions of that month alone, to the
 *   half hour; a call still to end, a canceled one and another mentor's are not in it; one led by two mentors is in both.
 * - **What is an answer:** 0, 0.5 and 200 are; 200.5, a quarter of an hour, words and nothing are not; up to three areas,
 *   from the mentor's own list, or the site's when they have none.
 * - **Who answers:** the mentor alone and about themselves, an Administrator who is a mentor included; another account's
 *   number or month under a nonce, and a wrong nonce, write nothing; nor does a save while the question is off.
 * - **What a refusal or another tab does:** the typing is kept; two tabs saving one month leave one answer, two saving two
 *   months leave both.
 * - **Sums:** an answer's hours are shared equally between its areas; the areas and the part with no area add up to the
 *   total to the tenth of an hour, for every month, quarter and semester of several hundred answers.
 * - **The months asked about:** from the month just ended when the question is switched on, never one before it, nor one
 *   whose month of asking the question was off for; for anybody else nobody was asked, which is not "not answered". Who
 *   was asked is kept once the next month's question begins, or the setting is switched off: a mentor who leaves, comes back or starts later changes it no more.
 *   A record that is removed or erased since is no mentor to count: it is in no number.
 * - **The switch tried for a day at most:** the months that switch-on added go again, but for those somebody answered.
 * - **Off:** no card for anybody, and what was answered stays on the record.
 *
 * Nobody is emailed by any of it. The record, its history, the lock, the calls' query and the form's parts are the
 * plugin's own.
 *
 * Run from the plugin root:  php bin/test-mentor-hours.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/stubs/mentor-hours-world.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-hours.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-hours-card.php';

class_alias( 'WPCPM_Mentor_Hours', 'Hours' );
class_alias( 'WPCPM_Mentor_Hours_Card', 'Card' );

Hours::$clock = 'now';

/** The card one person draws of a mentor's page. */
function card( $mentor, $viewer = 0, $get = array() ) {
	request( $viewer > 0 ? $viewer : $mentor, $get );
	return Card::render( $GLOBALS['users'][ $mentor ], $GLOBALS['users'][ $viewer > 0 ? $viewer : $mentor ] );
}

/** A press of Save: what came of it, the address or the refusal. */
function save( $mentor, $month, $hours, array $areas = array(), array $over = array() ) {
	$uid = $over['uid'] ?? $mentor;
	request( $uid );
	$_POST             = array( 'mentor' => (string) $mentor, 'month' => $month, 'hours' => $hours, 'areas' => $areas );
	$_POST['_wpnonce'] = $over['nonce'] ?? wp_create_nonce( 'wpcpm_mentor_hours_' . $mentor . '_' . $month );
	$_POST             = array_merge( $_POST, $over['post'] ?? array() );
	$_REQUEST          = $_POST;
	try {
		Card::handle();
	} catch ( Went $went ) {
		return str_replace( 'https://example.test', '', $went->getMessage() );
	} catch ( Died $died ) {
		return $died->getCode() . ' ' . $died->getMessage();
	}
	return 'nothing came of it';
}

/** The answers a record holds, each as "hours: areas". */
function kept( $post ) {
	return array_map( static function ( $a ) { return $a['hours'] . ': ' . implode( ', ', $a['areas'] ); }, Hours::given( get_post_meta( $post, '_wpcpm_mrec_given', true ) ) );
}

/** The value the hours box starts at, or "no box". */
function box( $html ) { return preg_match( '#<input type="number"[^>]* name="hours"[^>]* value="([^"]*)"#', $html, $m ) ? $m[1] : 'no box'; }

/** The areas offered; the ticked ones with a star. */
function areas( $html ) {
	preg_match_all( '#<input type="checkbox"[^>]* name="areas\[\]"[^>]*>#', $html, $m );
	return array_map( static function ( $box ) { preg_match( '# value="([^"]*)"#', $box, $v ); return $v[1] . ( false !== strpos( $box, ' checked' ) ? '*' : '' ); }, $m[0] );
}

// ---------------------------------------------------------------- months
fresh();
ck( '31 December, 23:30 site time: it is still December', Hours::month_of( at( '2026-12-31 23:30' ) ), '2026-12' );
ck( 'and the month just ended is November', Hours::ended( at( '2026-12-31 23:30' ), 1 ), array( '2026-11' ) );
ck( '1 January, 00:30 site time, 31 December in UTC: it is January', Hours::month_of( at( '2027-01-01 00:30' ) ), '2027-01' );
ck( 'and the month just ended is December of the year before', Hours::ended( at( '2027-01-01 00:30' ), 2 ), array( '2026-12', '2026-11' ) );
$GLOBALS['zone'] = 'America/New_York';
ck( 'behind UTC, 31 December 23:30 is January in UTC and still December', Hours::month_of( at( '2026-12-31 23:30' ) ), '2026-12' );
$GLOBALS['zone'] = 'Europe/Warsaw';
ck( 'the last twelve that ended', Hours::ended( at( '2027-01-04 10:00' ) ), array( '2026-12', '2026-11', '2026-10', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05', '2026-04', '2026-03', '2026-02', '2026-01' ) );
ck( 'on 29 February the month just ended is January', Hours::ended( at( '2028-02-29 12:00' ), 1 ), array( '2028-01' ) );
ck( 'on 1 March of a leap year it is February', Hours::ended( at( '2028-03-01 00:10' ), 1 ), array( '2028-02' ) );
ck( 'on 31 March it is February, not March again', Hours::ended( at( '2027-03-31 12:00' ), 1 ), array( '2027-02' ) );
ck( 'a month in words, with its year and in a format asked for', array( Hours::month_words( '2026-12' ), Hours::month_words( '2028-02', 'F' ) ), array( 'December 2026', 'February' ) );
$GLOBALS['zone'] = 'Pacific/Kiritimati';
ck( 'in words it is the same month in any time zone', Hours::month_words( '2026-12' ), 'December 2026' );
ck( 'what is a month', array_map( array( 'WPCPM_Mentor_Hours', 'is_month' ), array( '2026-12', '2026-13', '2026-00', '2026-1', "2026-12\n", 202612, null ) ), array( true, false, false, false, false, false, false ) );

fresh();
ck( 'the periods to choose from in January', Hours::periods( now() )['quarters'], array( '2026-Q4', '2026-Q3', '2026-Q2', '2026-Q1' ) );
ck( 'and the semesters', Hours::periods( now() )['semesters'], array( '2026-H2', '2026-H1', '2025-H2', '2025-H1' ) );
ck( 'a quarter under way is there once a month of it has ended', Hours::periods( at( '2027-02-01 00:10' ) )['quarters'][0], '2027-Q1' );
ck( 'with the months that ended alone', Hours::months_in( '2027-Q1', at( '2027-03-01 00:10' ) ), array( '2027-01', '2027-02' ) );
ck( 'a semester', Hours::months_in( '2026-H2', now() ), array( '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12' ) );
ck( 'a month, one still to end, and what is no period', array( Hours::months_in( '2026-12', now() ), Hours::months_in( '2027-01', now() ), Hours::months_in( '2026-H3', now() ), Hours::months_in( '2026-Q5', now() ), Hours::months_in( 'all', now() ), Hours::months_in( null, now() ) ), array( array( '2026-12' ), array(), array(), array(), array(), array() ) );
ck( 'the periods in words', array_map( array( 'WPCPM_Mentor_Hours', 'period_words' ), array( '2026-12', '2026-Q1', '2026-Q2', '2026-Q3', '2026-Q4', '2026-H1', '2026-H2' ) ), array( 'December 2026', 'January to March 2026', 'April to June 2026', 'July to September 2026', 'October to December 2026', 'January to June 2026', 'July to December 2026' ) );

ck( 'and with "so far" while a month of a quarter or a semester is not over', array( Hours::period_label( '2026-Q4', now() ), Hours::period_label( '2027-Q1', at( '2027-02-10 10:00' ) ), Hours::period_label( '2027-H1', at( '2027-06-30 23:30' ) ), Hours::period_label( '2027-H1', at( '2027-07-01 00:30' ) ), Hours::period_label( '2026-12', now() ) ), array( 'October to December 2026', 'January to March 2027, so far', 'January to June 2027, so far', 'January to June 2027', 'December 2026' ) );

// ---------------------------------------------------------------- the months asked about
/** Of the twenty-four months that ended, those mentors were asked about. */
function asked_about() { return array_keys( Hours::asked( array(), Hours::ended( now(), 24 ) ) ); }
fresh();
Hours::init();
ck( 'a save of the settings is followed', in_array( array( 'WPCPM_Mentor_Hours', 'follow' ), $GLOBALS['actions']['update_option_wpcpm_settings'] ?? array(), true ), true );
ask( false, '2026-12-20 10:00' );
ck( 'never switched on: nobody was asked about any month, and nothing is kept', array( asked_about(), $GLOBALS['opts'] ), array( array(), array() ) );
ask( true, '2027-01-04 10:00' );
ck( 'switched on in January: about December, and no month before', asked_about(), array( '2026-12' ) );
$GLOBALS['now'] = at( '2027-02-28 23:30' );
ck( 'in February about January too', asked_about(), array( '2027-01', '2026-12' ) );
ask( false, '2027-03-10 10:00' );
ck( 'switched off in March: about February still, as it was asked for ten days', asked_about(), array( '2027-02', '2027-01', '2026-12' ) );
$GLOBALS['now'] = at( '2027-05-19 10:00' );
ck( 'and about no month after', asked_about(), array( '2027-02', '2027-01', '2026-12' ) );
ask( true, '2027-05-20 10:00' );
ck( 'on again in May: about April, and not March, whose month of asking it was off for', asked_about(), array( '2027-04', '2027-02', '2027-01', '2026-12' ) );
ask( false, '2027-05-21 10:00' );
ask( true, '2027-05-22 10:00' );
ck( 'off and on again a day later, it is about the same months', array( asked_about(), $GLOBALS['opts']['wpcpm_mentor_hours_asked']['on'] ), array( array( '2027-04', '2027-02', '2027-01', '2026-12' ), array( array( '2026-12', '2027-02' ), array( '2027-04', '' ) ) ) );
// ---------------------------------------------------------------- the switch tried
/** After some moves of the switch and answers, each with its moment: the months asked about, and those with a list of who. */
function tried( array $steps ) {
	fresh();
	mentor( 21, 'Ada Example' );
	foreach ( $steps as $step ) {
		if ( 'on' === $step[0] || 'off' === $step[0] ) { ask( 'on' === $step[0], $step[1] ); continue; }
		$GLOBALS['now'] = at( $step[1] );
		if ( 'run' === $step[0] ) { Hours::follow(); } else { save( 21, $step[0], '2' ); }
	}
	return array( asked_about(), array_keys( $GLOBALS['opts']['wpcpm_mentor_hours_asked']['who'] ?? array() ) );
}
ck( 'tried for a minute, it leaves no month', tried( array( array( 'on', '2027-01-02 10:00' ), array( 'off', '2027-01-02 10:01' ) ) ), array( array(), array() ) );
ck( 'and a month later it is asked about its own month alone', tried( array( array( 'on', '2027-01-02 10:00' ), array( 'off', '2027-01-02 10:01' ), array( 'run', '2027-02-01 00:20' ), array( 'on', '2027-03-02 10:00' ) ) )[0], array( '2027-02' ) );
ck( 'a day is 24 hours: to the second it is a try, a second more and the month was asked about', array( tried( array( array( 'on', '2027-01-02 10:00' ), array( 'off', '2027-01-03 10:00:00' ) ) )[0], tried( array( array( 'on', '2027-01-02 10:00' ), array( 'off', '2027-01-03 10:00:01' ) ) )[0] ), array( array(), array( '2026-12' ) ) );
ck( 'a month somebody answered in the meantime stays', tried( array( array( 'on', '2027-01-02 10:00' ), array( '2026-12', '2027-01-02 10:05' ), array( 'off', '2027-01-02 10:10' ) ) )[0], array( '2026-12' ) );
$night = static function ( $answered ) { return tried( array_merge( array( array( 'on', '2027-01-31 23:00' ) ), $answered, array( array( 'run', '2027-02-01 00:20' ), array( 'off', '2027-02-01 01:00' ) ) ) ); };
ck( 'over the end of a month it added two, and both go', $night( array() ), array( array(), array() ) );
ck( 'but for the one that was answered, the first or the second', array( $night( array( array( '2026-12', '2027-01-31 23:10' ) ) )[0], $night( array( array( '2027-01', '2027-02-01 00:10' ) ) )[0] ), array( array( '2026-12' ), array( '2027-01' ) ) );
ck( 'the months of an earlier switch-on stay when it is tried again', tried( array( array( 'on', '2027-01-04 10:00' ), array( 'off', '2027-01-10 10:00' ), array( 'on', '2027-01-12 10:00' ), array( 'off', '2027-01-12 10:01' ) ) )[0], array( '2026-12' ) );
ck( 'also when the second try runs over the end of the month: only the month it added goes', tried( array( array( 'on', '2027-01-04 10:00' ), array( 'off', '2027-01-31 20:00' ), array( 'on', '2027-01-31 22:00' ), array( 'run', '2027-02-01 00:20' ), array( 'off', '2027-02-01 01:00' ) ) )[0], array( '2026-12' ) );
ck( 'off and on within a month and then left on, it goes on as if it never stopped', array( tried( array( array( 'on', '2027-01-04 10:00' ), array( 'off', '2027-01-10 10:00' ), array( 'on', '2027-01-12 10:00' ) ) )[0], tried( array( array( 'on', '2027-01-04 10:00' ), array( 'off', '2027-01-10 10:00' ), array( 'on', '2027-01-12 10:00' ), array( 'run', '2027-03-01 00:20' ), array( 'off', '2027-03-10 10:00' ) ) )[0] ), array( array( '2026-12' ), array( '2027-02', '2027-01', '2026-12' ) ) );
fresh();
ask( true, '2026-12-31 23:30' );
$first = asked_about();
fresh();
ask( true, '2027-01-01 00:30' );
ck( 'the first month is the site\'s: November half an hour before the year ends, December half an hour after', array( $first, asked_about() ), array( array( '2026-11' ), array( '2026-12' ) ) );
fresh();
ck( 'on with nothing kept yet, it is asked about the month just ended, and the next look keeps that', array( asked_about(), $GLOBALS['opts'], ask( true, '2027-01-04 10:00' ), $GLOBALS['opts']['wpcpm_mentor_hours_asked']['on'] ), array( array( '2026-12' ), array(), null, array( array( '2026-12', '' ) ) ) );
foreach ( array( 'an empty text' => '', 'false' => false, 'a number' => 5, 'a list with no months' => array( 'on' => '', 'who' => 'x' ), 'a list of something else' => array( 1, 2 ) ) as $what => $held ) {
	fresh();
	mentor( 21, 'Ada Example' );
	$GLOBALS['opts']['wpcpm_mentor_hours_asked'] = $held;
	try { $drawn = false !== strpos( plain( card( 21 ) ), 'did you give in December?' ); } catch ( Throwable $e ) { $drawn = $e->getMessage(); }
	try { ask( true, '2027-01-04 10:00' ); $on = $GLOBALS['opts']['wpcpm_mentor_hours_asked']['on']; } catch ( Throwable $e ) { $on = $e->getMessage(); }
	ck( 'kept as ' . $what . ', it reads as nothing asked: the card asks about the month just ended, and the next look keeps that', array( $drawn, $on ), array( true, array( array( '2026-12', '' ) ) ) );
}
$GLOBALS['settings']['people_on_site'] = 0;
$GLOBALS['now']                        = at( '2027-01-12 10:00' );
Hours::follow();
ck( 'a site that stops keeping the mentors\' records asks no longer', $GLOBALS['opts']['wpcpm_mentor_hours_asked']['on'], array( array( '2026-12', '2026-12' ) ) );

// ---------------------------------------------------------------- hours as typed and in words
ck( 'what is a number of hours', array_map( array( 'WPCPM_Mentor_Hours', 'read' ), array( '0', '0.5', '200', '3,5', ' 12 ', '7.50', '12.0' ) ), array( 0.0, 0.5, 200.0, 3.5, 12.0, 7.5, 12.0 ) );
ck( 'and what is not', array_map( array( 'WPCPM_Mentor_Hours', 'read' ), array( '200.5', '201', '0.25', '-1', '', 'ten', '1e2', '3.', '.5', "3\n4" ) ), array_fill( 0, 10, null ) );
ck( 'hours in words', array_map( array( 'WPCPM_Mentor_Hours', 'words' ), array( 0.0, 0.5, 1.0, 1.5, 200.0 ) ), array( '0 hours', '0.5 hours', '1 hour', '1.5 hours', '200 hours' ) );

// ---------------------------------------------------------------- the calls of a month
fresh();
$ada = mentor( 21, 'Ada Example' );
mentor( 22, 'Ben Example' );
call( 21, '2026-12-02 10:00', 30 );
call( 21, '2026-12-09 10:00', 45 );
call( array( 21, 22 ), '2026-12-16 18:00', 90 );
call( 22, '2026-12-17 10:00', 60 );
call( 21, '2026-12-18 10:00', 60, 'trash' );
call( 21, '2026-11-30 23:30', 60 );
call( 21, '2026-12-31 23:30', 30 );
ck( 'December: 30, 45 and 90 minutes and the last half hour of the year, not the canceled hour nor the one that began in November', Hours::called( 21, '2026-12', now() ), 3.5 );
ck( 'a session led by two mentors is in the hours of both', Hours::called( 22, '2026-12', now() ), 2.5 );
ck( 'the call that began on 30 November at 23:30 is November\'s', Hours::called( 21, '2026-11', now() ), 1.0 );
ck( 'a call that has not ended yet is not counted', Hours::called( 21, '2026-12', at( '2026-12-16 18:30' ) ), 1.5 );
ck( 'a month without calls', Hours::called( 21, '2026-10', now() ), 0.0 );
call( 22, '2026-10-05 10:00', 10 );
ck( 'ten minutes are half an hour, not nothing', Hours::called( 22, '2026-10', now() ), 0.5 );
$GLOBALS['zone'] = 'Asia/Tokyo';
ck( 'the month of a call is the site\'s: 23:30 on 31 December in Warsaw is January in Tokyo', Hours::called( 21, '2027-01', at( '2027-01-04 10:00' ) ), 0.5 );

// ---------------------------------------------------------------- the question
fresh();
$ada = mentor( 21, 'Ada Example' );
call( 21, '2026-12-02 10:00', 120 );
call( 21, '2026-12-09 10:00', 90 );
$html = card( 21 );
ck( 'the card asks about the month just ended', false !== strpos( plain( $html ), 'About how many hours did you give in December? Required' ), true );
ck( 'the box starts at the hours of the calls', box( $html ), '3.5' );
ck( 'and the line says so', false !== strpos( plain( $html ), 'Your calls and sessions on the site add up to 3.5 hours. Add the time you gave elsewhere, such as on Slack or reviewing work.' ), true );
ck( 'the mentor\'s own areas, none ticked', areas( $html ), array( 'Core', 'Polyglots', 'Training', 'Community' ) );
ck( 'the box takes half hours from 0 to 200', 1 === preg_match( '#<input type="number"[^>]* min="0" max="200" step="0.5"#', $html ), true );
ck( 'one form that posts, and Save', array( substr_count( $html, '<form method="post" action="https://example.test/wp-admin/admin-post.php"' ), preg_match_all( '#<button type="submit"[^>]*>Save</button>#', $html ) ), array( 1, 1 ) );
ck( 'nothing is kept by the drawing', array( kept( $ada ), $GLOBALS['said'] ), array( array(), array() ) );
ck( 'nothing on it says what others gave, or a rank', 0 === preg_match( '/other mentors|average|rank|top/i', plain( $html ) ), true );

fresh();
mentor( 21, 'Ada Example', array( 'expertise' => '' ) );
$html = card( 21 );
ck( 'with no calls the box is empty', box( $html ), '' );
ck( 'and the line says nothing about calls', false === stripos( plain( $html ), 'calls' ) && false !== strpos( plain( $html ), 'Count all the time you gave, such as on Slack or reviewing work.' ), true );
ck( 'a mentor with no areas on record chooses from the site\'s list', areas( $html ), array( 'Community', 'Core', 'Documentation', 'Polyglots', 'Training' ) );
fresh();
mentor( 21, 'Ada Example', array( 'expertise' => 'Core, Polyglots ,core' ) );
ck( 'areas kept as a list of words are read as areas, each once', areas( card( 21 ) ), array( 'Core', 'Polyglots' ) );

fresh();
$ada             = mentor( 21, 'Ada Example', array( 'since' => at( '2026-12-20 09:00' ) ) );
ck( 'a mentor who started in that month is asked about it', box( card( 21 ) ), '' );
$new = mentor( 22, 'Ben Example', array( 'since' => at( '2027-01-01 00:30' ) ) );
ck( 'one who started after it is not, and with no answers there is no card', card( 22 ), '' );
ck( 'nor can they save it', array( save( 22, '2026-12', '3' ), kept( $new ) ), array( '/mentor/#wpcpm-hours', array() ) );
ck( 'one with no start on record is asked', box( ( mentor( 23, 'Cam Example', array( 'since' => '' ) ) ? card( 23 ) : '' ) ), '' );
mentor( 24, 'Dee Example', array( 'state' => 'inactive' ) );
ck( 'an inactive mentor is not asked', card( 24 ), '' );
$GLOBALS['users'][25] = new WP_User( 25, 'Eve Example' );
ck( 'nor an account with no mentor record', card( 25 ), '' );

$gone = mentor( 26, 'Fay Example', array( 'email' => 'fay@example.org' ) );
save( 26, '2026-12', '3' );
erase( $gone );
ck( 'nor a mentor whose record is erased, though it is active and the account stays: no card, and no save', array( WPCPM_Mentor_Records::get( $gone )['state'], card( 26 ), save( 26, '2026-12', '5' ), kept( $gone ) ), array( 'active', '', '/mentor/#wpcpm-hours', array() ) );
ck( 'and they are not counted among those asked', Hours::sums( array_values( array_filter( Hours::mentors(), static function ( $row ) { return 26 === $row['user_id']; } ) ), array( '2026-12' ) )['asked'], 0 );

// ---------------------------------------------------------------- a save
fresh();
$ada = mentor( 21, 'Ada Example' );
ck( 'a save goes back to the card', save( 21, '2026-12', '3.5', array( 'Core', 'Polyglots' ) ), '/mentor/#wpcpm-hours' );
ck( 'the answer is kept', kept( $ada ), array( '2026-12' => '3.5: Core, Polyglots' ) );
ck( 'with when it was saved', Hours::given( get_post_meta( $ada, '_wpcpm_mrec_given', true ) )['2026-12']['at'], now() );
$html = card( 21 );
ck( 'the card says what was kept and how to change it', false !== strpos( plain( $html ), 'Saved for December 2026: 3.5 hours. To correct it, press Change beside the month.' ), true );
ck( 'and then holds the answer, the year\'s total and no form', array( false !== strpos( plain( $html ), 'Your total for 2026: 3.5 hours. December 2026 3.5 hours Core, Polyglots Change December 2026' ), box( $html ) ), array( true, 'no box' ) );
ck( 'the outcome is said once', false === strpos( card( 21 ), 'Saved for' ), true );
ck( 'Change opens the answer in the form', array( box( card( 21, 0, array( 'wpcpm_hours_month' => '2026-12' ) ) ), areas( card( 21, 0, array( 'wpcpm_hours_month' => '2026-12' ) ) ) ), array( '3.5', array( 'Core*', 'Polyglots*', 'Training', 'Community' ) ) );
ck( 'with a way back', 1 === preg_match( '#<a class="[^"]*" href="https://example.test/mentor/\#wpcpm-hours">Cancel</a>#', card( 21, 0, array( 'wpcpm_hours_month' => '2026-12' ) ) ), true );
$rows = count( array_filter( $GLOBALS['posts'], static function ( $p ) { return WPCPM_Mentor_Records::POST_TYPE !== $p->post_type; } ) );
save( 21, '2026-12', '3.5', array( 'Core', 'Polyglots' ) );
ck( 'the same answer again writes nothing', count( array_filter( $GLOBALS['posts'], static function ( $p ) { return WPCPM_Mentor_Records::POST_TYPE !== $p->post_type; } ) ), $rows );
save( 21, '2026-12', '0' );
ck( 'a saved 0 is an answer', array( kept( $ada ), false !== strpos( plain( card( 21 ) ), 'December 2026 0 hours Change' ) ), array( array( '2026-12' => '0: ' ), true ) );
save( 21, '2026-12', '0.5' );
ck( 'half an hour with no area says so', array( kept( $ada ), false !== strpos( plain( card( 21 ) ), 'December 2026 0.5 hours No area given Change' ) ), array( array( '2026-12' => '0.5: ' ), true ) );
save( 21, '2026-12', '200' );
ck( '200 hours', kept( $ada ), array( '2026-12' => '200: ' ) );
ck( 'nobody is emailed', $GLOBALS['mails'], array() );

// ---------------------------------------------------------------- a refused save
fresh();
$ada = mentor( 21, 'Ada Example' );
ck( '200.5 hours come back to the open form', save( 21, '2026-12', '200.5', array( 'Core' ) ), '/mentor/?wpcpm_hours_month=2026-12#wpcpm-hours' );
$html = card( 21 );
ck( 'nothing is saved, and it says why', array( kept( $ada ), false !== strpos( plain( $html ), 'Nothing was saved. One answer needs a change.' ), substr_count( plain( $html ), 'Enter a number from 0 to 200, in half hours, such as 3.5.' ) ), array( array(), true, 2 ) );
ck( 'and what was typed is there', array( box( $html ), areas( $html ) ), array( '200.5', array( 'Core*', 'Polyglots', 'Training', 'Community' ) ) );
ck( 'once', box( card( 21 ) ), '' );
save( 21, '2026-12', '3', array( 'Core', 'Polyglots', 'Training', 'Community' ) );
$html = card( 21 );
ck( 'four areas are refused, all four still ticked', array( kept( $ada ), substr_count( plain( $html ), 'Choose three areas at the most.' ), areas( $html ) ), array( array(), 2, array( 'Core*', 'Polyglots*', 'Training*', 'Community*' ) ) );
ck( 'the refusal leads to the first box of the areas', false !== strpos( $html, 'href="#wpcpm-hours-area-Core"' ) && false !== strpos( $html, 'id="wpcpm-hours-area-Core"' ), true );
save( 21, '2026-12', '3', array( 'Something Else' ) );
ck( 'an area that is not on the list is refused', array( kept( $ada ), false !== strpos( plain( card( 21 ) ), 'Choose areas from this list.' ) ), array( array(), true ) );
save( 21, '2026-12', '' );
ck( 'an empty box is refused, not read as 0', kept( $ada ), array() );
card( 21 );
$GLOBALS['refuse_writes'] = true;
ck( 'a record that takes no write', save( 21, '2026-12', '4', array( 'Core' ) ), '/mentor/?wpcpm_hours_month=2026-12#wpcpm-hours' );
unset( $GLOBALS['refuse_writes'] );
$html = card( 21 );
ck( 'says so and keeps the typing', array( kept( $ada ), false !== strpos( plain( $html ), 'Your hours could not be saved. What you typed is still here: press Save again.' ), box( $html ) ), array( array(), true, '4' ) );
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => now(), 'until' => now() + 3600, 'by' => 7 );
save( 21, '2026-12', '6' );
$html = card( 21 );
ck( 'while the record is frozen nothing is kept but the typing', array( kept( $ada ), box( $html ), box( card( 21 ) ) ), array( array(), '6', '6' ) );
unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );

// ---------------------------------------------------------------- who saves, and what
fresh();
asking( '2024-01' );
$ada = mentor( 21, 'Ada Example' );
$ben = mentor( 22, 'Ben Example' );
$GLOBALS['users'][7] = new WP_User( 7, 'Pat Example', array( 'administrator' ) );
ck( 'somebody else\'s account number in the post, under one\'s own nonce', save( 21, '2026-12', '9', array(), array( 'post' => array( 'mentor' => '22' ) ) ), '403 The link has expired.' );
ck( 'and under a nonce that fits it', save( 22, '2026-12', '9', array(), array( 'uid' => 21 ) ), '403 You can only save your own hours.' );
ck( 'an Administrator cannot answer for a mentor', save( 21, '2026-12', '9', array(), array( 'uid' => 7 ) ), '403 You can only save your own hours.' );
ck( 'a wrong nonce', save( 21, '2026-12', '9', array(), array( 'nonce' => 'nonce-21-something' ) ), '403 The link has expired.' );
ck( 'another month under this month\'s nonce', save( 21, '2026-12', '9', array(), array( 'post' => array( 'month' => '2026-11' ) ) ), '403 The link has expired.' );
ck( 'the month under way', save( 21, '2027-01', '9' ), '/mentor/#wpcpm-hours' );
ck( 'a month more than twelve back', save( 21, '2025-12', '9' ), '/mentor/#wpcpm-hours' );
ck( 'what is no month', save( 21, 'December', '9' ), '/mentor/#wpcpm-hours' );
ck( 'none of it wrote', array( kept( $ada ), kept( $ben ), $GLOBALS['said'] ), array( array(), array(), array() ) );
ck( 'and the card says so', false !== strpos( plain( card( 21 ) ), 'Nothing was saved: the site does not ask you about that month.' ), true );

fresh();
$pat = mentor( 12, 'Pat Example' );
ck( 'a mentor who is also an Administrator answers for themselves', array( save( 12, '2026-12', '2', array( 'Core' ) ), kept( $pat ) ), array( '/mentor/#wpcpm-hours', array( '2026-12' => '2: Core' ) ) );
$ben = mentor( 22, 'Ben Example' );
$html = card( 22, 12 );
ck( 'and reads another mentor\'s card with no form', array( box( $html ), strpos( $html, '<form' ), strpos( $html, 'Change' ), plain( $html ) ), array( 'no box', false, false, 'Hours they gave December 2026 Not answered' ) );
save( 22, '2026-12', '4.5', array( 'Training' ) );
ck( 'with the answers in the same words', plain( card( 22, 12 ) ), 'Hours they gave Their total for 2026: 4.5 hours. December 2026 4.5 hours Training' );
ck( 'the outcome of the mentor\'s own save stays theirs to read', false !== strpos( plain( card( 22 ) ), 'Saved for December 2026: 4.5 hours.' ), true );

// ---------------------------------------------------------------- the months answered
fresh();
$ada = mentor( 21, 'Ada Example' );
update_post_meta( $ada, '_wpcpm_mrec_given', array(
	'2025-11' => array( 'hours' => 8.0, 'areas' => array( 'Core' ), 'at' => 1 ),
	'2026-01' => array( 'hours' => 2.5, 'areas' => array( 'Core' ), 'at' => 1 ),
	'2026-10' => array( 'hours' => 4.0, 'areas' => array( 'Old Area' ), 'at' => 1 ),
) );
$text = plain( card( 21 ) );
ck( 'the year\'s total, then the question', false !== strpos( $text, 'Hours you gave Your total for 2026: 6.5 hours. About how many hours did you give in December?' ), true );
ck( 'then the months, newest first', false !== strpos( $text, 'Save Other months 3 October 2026 4 hours Old Area Change October 2026 January 2026 2.5 hours Core Change January 2026 November 2025 8 hours Core' ), true );
ck( 'a month older than twelve has no way to change it', substr_count( $text, 'Change' ), 2 );
$html = card( 21, 0, array( 'wpcpm_hours_month' => '2026-10' ) );
ck( 'an older month opens in the same form, its year said', false !== strpos( plain( $html ), 'About how many hours did you give in October 2026?' ), true );
ck( 'an area the answer names is still offered when the record no longer lists it', areas( $html ), array( 'Core', 'Polyglots', 'Training', 'Community', 'Old Area*' ) );
ck( 'and it is not in the list under the form', substr_count( plain( $html ), 'October 2026' ), 1 );
save( 21, '2026-10', '5', array( 'Old Area' ) );
ck( 'and it can be saved', kept( $ada ), array( '2026-10' => '5: Old Area', '2026-01' => '2.5: Core', '2025-11' => '8: Core' ) );
update_post_meta( $ada, '_wpcpm_mrec_expertise', array( 'polyglots', 'old area', 'Core' ) );
ck( 'an area whose letter case changed on the record keeps its tick, once and in its place, and a save keeps it', array( areas( card( 21, 0, array( 'wpcpm_hours_month' => '2026-10' ) ) ), save( 21, '2026-10', '5.5', array( 'Old Area' ) ), kept( $ada )['2026-10'] ), array( array( 'polyglots', 'Old Area*', 'Core' ), '/mentor/#wpcpm-hours', '5.5: Old Area' ) );
foreach ( array( '2025-11', '2026-09', '2027-01', 'x', '' ) as $asked ) {
	ck( 'an address that names ' . $asked . ' opens the question about December', false !== strpos( plain( card( 21, 0, array( 'wpcpm_hours_month' => $asked ) ) ), 'did you give in December?' ), true );
}
$GLOBALS['now'] = at( '2027-02-03 10:00' );
ck( 'in February the year is the new one, and a year with no answer has no total', false === strpos( plain( card( 21 ) ), 'total' ), true );

// ---------------------------------------------------------------- a missed month
fresh();
$ada = mentor( 21, 'Ada Example' );
$ben = mentor( 22, 'Ben Example', array( 'since' => at( '2027-02-10 09:00' ) ) );
ask( true, '2027-01-04 10:00' );
save( 21, '2026-12', '6', array( 'Core' ) );
$GLOBALS['now'] = at( '2027-04-01 09:00' );
Hours::follow();
call( 21, '2027-02-03 10:00', 90 );
$text = plain( card( 21 ) );
ck( 'the months they were asked about and did not answer are in the list, each with Answer, the answered with Change', false !== strpos( $text, 'Save Other months 2 of 3 not answered February 2027 Not answered Answer February 2027 January 2027 Not answered Answer January 2027 December 2026 6 hours Core Change December 2026' ), true );
ck( 'no month from before the question began, and for one who started in February none before it', array( strpos( $text, 'November 2026' ), false !== strpos( plain( card( 22 ) ), 'Other months 1 of 1 not answered February 2027 Not answered Answer February 2027' ), strpos( plain( card( 22 ) ), 'January 2027' ) ), array( false, true, false ) );
$GLOBALS['users'][7] = new WP_User( 7, 'Pat Example', array( 'administrator' ) );
ck( 'an Administrator reads the same months, with nothing to press', array( false !== strpos( plain( card( 21, 7 ) ), 'Other months 2 of 3 not answered February 2027 Not answered January 2027 Not answered December 2026 6 hours Core' ), preg_match( '/Answer |Change /', plain( card( 21, 7 ) ) ) ), array( true, 0 ) );
$html = card( 21, 0, array( 'wpcpm_hours_month' => '2027-02' ) );
ck( 'Answer opens the question about that month, at the hours of its calls, with a way back', array( false !== strpos( plain( $html ), 'About how many hours did you give in February 2027?' ), box( $html ), substr_count( $html, '>Cancel</a>' ) ), array( true, '1.5', 1 ) );
ck( 'the list then has the month just ended, and not the one in the form', array( false !== strpos( plain( $html ), 'Other months 2 of 3 not answered March 2027 Not answered Answer March 2027 January 2027' ), substr_count( plain( $html ), 'February 2027' ) ), array( true, 1 ) );
save( 21, '2027-02', '2', array( 'Core' ) );
ck( 'the answer is kept, and the list says so', array( kept( $ada ), false !== strpos( plain( card( 21 ) ), 'Other months 1 of 3 not answered February 2027 2 hours Core Change February 2027 January 2027 Not answered Answer' ) ), array( array( '2027-02' => '2: Core', '2026-12' => '6: Core' ), true ) );
ck( 'a month nobody was asked about, or they were not, takes no answer', array( save( 21, '2026-11', '2' ), save( 22, '2027-01', '2' ), kept( $ben ), count( kept( $ada ) ) ), array( '/mentor/#wpcpm-hours', '/mentor/#wpcpm-hours', array(), 2 ) );
$GLOBALS['now'] = at( '2028-01-10 09:00' );
ck( 'after a year a missed month is off the list, and an answered one stays without a button', array( strpos( plain( card( 21 ) ), 'December 2026 6 hours Core Change' ), false !== strpos( plain( card( 21 ) ), 'December 2026 6 hours Core' ), strpos( plain( card( 21, 0, array( 'wpcpm_hours_month' => '2026-12' ) ) ), 'did you give in December 2026' ), false !== strpos( plain( card( 21 ) ), 'January 2027 Not answered Answer' ) ), array( false, true, false, true ) );
$GLOBALS['now'] = at( '2028-02-10 09:00' );
ck( 'the oldest that can be answered is the twelfth back', strpos( plain( card( 21 ) ), 'January 2027' ), false );

// ---------------------------------------------------------------- two tabs
fresh();
$ada = mentor( 21, 'Ada Example' );
save( 21, '2026-12', '3', array( 'Core' ) );
save( 21, '2026-12', '5', array( 'Training' ) );
ck( 'two tabs saving one month leave one answer, the last', kept( $ada ), array( '2026-12' => '5: Training' ) );
$other = Hours::given( get_post_meta( $ada, '_wpcpm_mrec_given', true ) );
$other['2026-11'] = array( 'hours' => 1.0, 'areas' => array(), 'at' => 5 );
ck( 'another month saved between this save\'s reading and its writing is still there', array(
	( static function () use ( $ada, $other ) {
		// The first read of the save, then the other tab's write, then the rest of the save.
		$GLOBALS['wpdb'] = new class( $ada, $other ) extends WPCPM_Test_Options_Wpdb {
			private $post, $other, $done = false;
			public function __construct( $post, $other ) { $this->post = $post; $this->other = $other; }
			public function query( $sql ) { if ( ! $this->done ) { $this->done = true; $GLOBALS['pmeta'][ $this->post ]['_wpcpm_mrec_given'] = array( $this->other ); } return parent::query( $sql ); }
		};
		return save( 21, '2026-12', '6', array( 'Core' ) );
	} )(),
	kept( $ada ),
), array( '/mentor/#wpcpm-hours', array( '2026-12' => '6: Core', '2026-11' => '1: ' ) ) );

// ---------------------------------------------------------------- off
fresh();
$ada = mentor( 21, 'Ada Example' );
save( 21, '2026-12', '3', array( 'Core' ) );
$GLOBALS['settings']['mentor_hours_ask'] = 0;
ck( 'off: no card for the mentor', card( 21 ), '' );
$GLOBALS['users'][7] = new WP_User( 7, 'Pat Example', array( 'administrator' ) );
ck( 'nor for an Administrator', card( 21, 7 ), '' );
ck( 'a form still open somewhere saves nothing', array( save( 21, '2026-12', '9' ), kept( $ada ) ), array( '/mentor/#wpcpm-hours', array( '2026-12' => '3: Core' ) ) );
unset( $GLOBALS['settings']['mentor_hours_ask'] );
ck( 'a site that never set it does not ask', Hours::asks(), false );
$GLOBALS['settings'] = array( 'people_on_site' => 0, 'mentor_hours_ask' => 1 );
ck( 'nor one that does not keep the mentors\' records', Hours::asks(), false );

// ---------------------------------------------------------------- what a record may hold
ck( 'what cannot be read as an answer is left out, and the newest comes first', Hours::given( array( '2026-01' => array( 'hours' => '2.5', 'areas' => 'Core, core, Training', 'at' => '9' ), 'x' => array( 'hours' => 1 ), '2026-02' => 'no', '2026-03' => array( 'areas' => array() ), '2026-04' => array( 'hours' => 900, 'areas' => array( 'A', 'B', 'C', 'D' ) ) ) ), array( '2026-04' => array( 'hours' => 200.0, 'areas' => array( 'A', 'B', 'C' ), 'at' => 0 ), '2026-01' => array( 'hours' => 2.5, 'areas' => array( 'Core', 'Training' ), 'at' => 9 ) ) );
ck( 'nothing kept', array( Hours::given( '' ), Hours::given( null ), Hours::given( 5 ) ), array( array(), array(), array() ) );

// ---------------------------------------------------------------- every mentor
fresh();
asking( '2026-10' );
$one = mentor( 21, 'Ada Example' );
mentor( 22, 'Ben Example', array( 'state' => 'inactive' ) );
save( 21, '2026-12', '2.5', array( 'Core' ) );
save( 21, '2026-10', '4', array( 'Training', 'Core' ) );
$GLOBALS['queries'] = array();
$all                = Hours::mentors();
ck( 'every mentor on record with their answers, in one read', array( array_column( $all, 'name' ), array_map( 'count', array_column( $all, 'given' ) ), count( $GLOBALS['queries'] ) ), array( array( 'Ada Example', 'Ben Example' ), array( 2, 0 ), 1 ) );
ck( 'what one of them gave over some months: how many they answered, the hours and each area once', array( Hours::of( $all[0]['given'], array( '2026-10', '2026-11', '2026-12' ) ), Hours::of( $all[0]['given'], array( '2026-11' ) ) ), array( array( 'answered' => 2, 'hours' => 6.5, 'areas' => array( 'Core', 'Training' ) ), array( 'answered' => 0, 'hours' => 0.0, 'areas' => array() ) ) );
unset( $GLOBALS['opts']['wpcpm_mentor_hours_asked'] );

// ---------------------------------------------------------------- the sums
/** A mentor as `mentors()` reads one, with answers as month => [hours, areas]. */
function gave( array $answers, array $more = array() ) {
	static $post = 0;
	return $more + array( 'post_id' => ++$post, 'state' => 'active', 'user_id' => 1, 'since' => 0, 'given' => Hours::given( array_map( static function ( $a ) { return array( 'hours' => $a[0], 'areas' => $a[1] ); }, $answers ) ) );
}
/** The areas of some sums as "name hours mentors", a small one with a star. */
function by_area( array $sums ) { return array_map( static function ( $a ) { return $a['name'] . ' ' . $a['hours'] . ' ' . $a['mentors'] . ( $a['small'] ? '*' : '' ); }, $sums['areas'] ); }
$dec  = array( '2026-12' );
$some = Hours::sums( array( gave( array( '2026-12' => array( 10, array( 'Core', 'Training' ) ) ) ), gave( array( '2026-12' => array( 3, array( 'core' ) ), '2026-11' => array( 50, array( 'Core' ) ) ) ), gave( array( '2026-12' => array( 1.5, array() ) ) ), gave( array( '2026-12' => array( 0, array( 'Polyglots' ) ) ) ), gave( array() ) ), $dec );
ck( 'hours that name two areas are half each, an area is one whatever its letter case, and none is for hours with no area', array( by_area( $some ), $some['none']['hours'], $some['none']['mentors'], $some['total'] ), array( array( 'Core 8 2*', 'Training 5 1*' ), 1.5, 1, 14.5 ) );
ck( 'an answer of no hours is an answer, and counts for no area', array( $some['answered'], $some['asked'] ), array( 4, 5 ) );
ck( 'half an hour in three areas still adds up to half an hour', array( by_area( $third = Hours::sums( array( gave( array( '2026-12' => array( 0.5, array( 'Core', 'Training', 'Polyglots' ) ) ) ) ), $dec ) ), $third['total'] ), array( array( 'Core 0.2 1*', 'Polyglots 0.2 1*', 'Training 0.1 1*' ), 0.5 ) );
$five = array_fill( 0, 5, gave( array( '2026-12' => array( 1, array( 'Core' ) ) ) ) );
ck( 'an area of five mentors is not small, of four it is, and one mentor over three months is one mentor', array( by_area( Hours::sums( $five, $dec ) ), by_area( Hours::sums( array_slice( $five, 1 ), $dec ) ), by_area( Hours::sums( array( gave( array( '2026-10' => array( 1, array( 'Core' ) ), '2026-11' => array( 1, array( 'Core' ) ), '2026-12' => array( 1, array( 'Core' ) ) ) ) ), Hours::months_in( '2026-Q4', now() ) ) ) ), array( array( 'Core 5 5' ), array( 'Core 4 4*' ), array( 'Core 3 1*' ) ) );
ck( 'asked are the active mentors with an account who had started, and whoever answered', array_map( static function ( $more ) use ( $dec ) { return Hours::sums( array( gave( ...$more ) ), $dec )['asked']; }, array(
	array( array() ),
	array( array(), array( 'state' => 'inactive' ) ),
	array( array(), array( 'user_id' => 0 ) ),
	array( array(), array( 'since' => at( '2026-12-31 23:30' ) ) ),
	array( array(), array( 'since' => at( '2027-01-01 00:30' ) ) ),
	array( array( '2026-12' => array( 2, array() ) ), array( 'state' => 'inactive' ) ),
) ), array( 1, 0, 0, 1, 0, 1 ) );
ck( 'over months of which one was asked about, those asked about it, and the month; over months nobody was asked about, nobody', array_map( static function ( $months ) { $sums = Hours::sums( array( gave( array( '2026-12' => array( 2, array() ) ) ), gave( array() ) ), $months ); return array( $sums['answered'], $sums['asked'], $sums['months'] ); }, array( array( '2026-10', '2026-11', '2026-12' ), array( '2026-11' ) ) ), array( array( 1, 2, array( '2026-12' ) ), array( 0, 0, array() ) ) );
$empty = Hours::sums( array( gave( array() ) ), $dec );
ck( 'a period nobody answered', array( $empty['total'], $empty['answered'], $empty['areas'], $empty['none']['hours'] ), array( 0, 0, array(), 0 ) );
mt_srand( 164 );
$crowd = array();
$pool  = array( 'Core', 'Community', 'Documentation', 'Polyglots', 'Training', 'Photos', 'Themes' );
for ( $i = 0; $i < 114; ++$i ) {
	$answers = array();
	foreach ( Hours::ended( at( '2027-07-04 10:00' ), 24 ) as $month ) {
		if ( mt_rand( 0, 2 ) > 0 ) { shuffle( $pool ); $answers[ $month ] = array( mt_rand( 0, 80 ) / 2, array_slice( $pool, 0, mt_rand( 0, 3 ) ) ); }
	}
	$crowd[] = gave( $answers );
}
$off = array();
foreach ( array_merge( ...array_values( Hours::periods( at( '2027-07-04 10:00' ) ) ) ) as $period ) {
	$months = Hours::months_in( $period, at( '2027-07-04 10:00' ) );
	$sums   = Hours::sums( $crowd, $months );
	$typed  = 0;
	foreach ( $crowd as $one ) { $typed += array_sum( array_column( array_intersect_key( $one['given'], array_flip( $months ) ), 'hours' ) ); }
	$tenths = array_sum( array_map( static function ( $a ) { return (int) round( 10 * $a['hours'] ); }, $sums['areas'] ) ) + (int) round( 10 * $sums['none']['hours'] );
	if ( (int) round( 10 * $sums['total'] ) !== $tenths || (float) $sums['total'] !== (float) $typed || $sums['total'] <= 0 ) { $off[] = $period; }
}
ck( 'on every month, quarter and semester the areas and "No area given" add up to the total, to the tenth, and the total to what was typed', $off, array() );

// ---------------------------------------------------------------- who was asked, kept
/** How many were asked about some months, and the months whose list is kept. */
function asked_of( array $months ) { return array( Hours::sums( Hours::mentors(), $months )['asked'], array_keys( $GLOBALS['opts']['wpcpm_mentor_hours_asked']['who'] ?? array() ) ); }
fresh();
Hours::init();
ck( 'the hourly run of the calls keeps them too', in_array( array( 'WPCPM_Mentor_Hours', 'follow' ), $GLOBALS['actions'][ WPCPM_Mentor_Calls::CRON_REMINDERS ] ?? array(), true ), true );
$ada = mentor( 21, 'Ada Example' );
$ben = mentor( 22, 'Ben Example' );
$cam = mentor( 23, 'Cam Example' );
$dee = mentor( 24, 'Dee Example', array( 'state' => 'inactive' ) );
mentor( 25, 'Eve Example', array( 'since' => at( '2027-01-12 09:00' ) ) );
mentor( 0, 'Fay Example' );
ask( true, '2027-01-04 10:00' );
save( 21, '2026-12', '3', array( 'Core' ) );
save( 23, '2026-12', '2' );
$state = static function ( $post, $state ) { update_post_meta( $post, '_wpcpm_mrec_state', $state ); };
$state( $cam, 'inactive' );
ck( 'in January, whoever is asked now or answered: three, with the one who answered and left', asked_of( $dec ), array( 3, array() ) );
$GLOBALS['now'] = at( '2027-02-01 00:20' );
Hours::follow();
ck( 'once February\'s question began, those of December are kept, and January\'s, still asked, are not', array( asked_of( $dec ), $GLOBALS['opts']['wpcpm_mentor_hours_asked']['who'] ), array( array( 3, array( '2026-12' ) ), array( '2026-12' => array( $ada, $ben, $cam ) ) ) );
$state( $ben, 'inactive' );
$state( $dee, 'active' );
$GLOBALS['queries'] = array();
Hours::follow();
ck( 'one who leaves after that and one who comes back change December no more, and a later run reads no mentor', array( $GLOBALS['queries'], asked_of( $dec ) ), array( array(), array( 3, array( '2026-12' ) ) ) );
ck( 'January, still asked, is those of today', asked_of( array( '2027-01' ) )[0], 3 );
ck( 'over both months, everybody asked about either, once', asked_of( array( '2026-12', '2027-01' ) )[0], 5 );
/** How many answered December, out of how many. */
$of = static function () use ( $dec ) { $sums = Hours::sums( Hours::mentors(), $dec ); return array( $sums['answered'], $sums['asked'] ); };
ck( 'two of the three answered', $of(), array( 2, 3 ) );
wp_update_post( array( 'ID' => $ben, 'post_status' => WPCPM_People_Keys::STATUS_REMOVED ) );
ck( 'a record that is removed since is not in the number', $of(), array( 2, 2 ) );
wp_delete_post( $ben, true );
ck( 'nor one that is no longer there', $of(), array( 2, 2 ) );
erase( $ada );
ck( 'one that is erased is neither asked nor answered', $of(), array( 1, 1 ) );
$GLOBALS['now'] = at( '2027-05-02 10:00' );
Hours::follow();
ck( 'months whose turn no run saw are kept by the next one', array_keys( $GLOBALS['opts']['wpcpm_mentor_hours_asked']['who'] ), array( '2026-12', '2027-03', '2027-02', '2027-01' ) );

fresh();
$ada = mentor( 21, 'Ada Example' );
$ben = mentor( 22, 'Ben Example' );
$cam = mentor( 23, 'Cam Example', array( 'state' => 'inactive' ) );
ask( true, '2027-01-04 10:00' );
ask( false, '2027-01-08 10:00' );
ck( 'switched off, it keeps who was asked about the month just ended', $GLOBALS['opts']['wpcpm_mentor_hours_asked']['who'], array( '2026-12' => array( $ada, $ben ) ) );
$state( $ben, 'inactive' );
$state( $cam, 'active' );
$GLOBALS['now']     = at( '2027-01-20 10:00' );
$GLOBALS['queries'] = array();
Hours::follow();
ck( 'so one who leaves before the month is out and one who comes back do not change it, and a later run reads no mentor', array( $GLOBALS['queries'], asked_of( $dec ) ), array( array(), array( 2, array( '2026-12' ) ) ) );
ask( true, '2027-01-22 10:00' );
ck( 'on again in that month, those of today are asked, and the one who came back has the question', array( asked_of( $dec ), false !== strpos( plain( card( 23 ) ), 'did you give in December?' ) ), array( array( 2, array() ), true ) );
$state( $ada, 'inactive' );
ck( 'and the number follows them again', asked_of( $dec )[0], 1 );
ask( false, '2027-02-03 10:00' );
ck( 'off in February, it keeps December\'s and January\'s', $GLOBALS['opts']['wpcpm_mentor_hours_asked']['who'], array( '2027-01' => array( $cam ), '2026-12' => array( $cam ) ) );

// ------------------------------------------------------------------ layout cases
fresh();
asking( '2026-01' );
mentor( 21, 'Ada Example', array( 'expertise' => array( 'Core', 'Community Team', 'Contributor Experience and Mentorship', 'Polyglots' ) ) );
mentor( 22, 'Ben Example', array( 'expertise' => '' ) );
call( 21, '2026-12-02 10:00', 210 );
$layout = array( 'the question with the hours of the calls' => card( 21 ), 'the question with the site\'s list of areas' => card( 22 ) );
save( 21, '2026-12', '200.5', array( 'Core', 'Community Team', 'Contributor Experience and Mentorship', 'Polyglots' ) );
$layout['a refused save'] = card( 21 );
foreach ( Hours::ended( now() ) as $i => $month ) { if ( 3 !== $i % 4 ) { save( 21, $month, (string) ( 3 + $i / 2 ), array( 'Core', 'Community Team', 'Contributor Experience and Mentorship' ) ); } }
$layout['after a save, twelve months with three missed'] = card( 21 );
$layout['a missed month open in the form']               = card( 21, 0, array( 'wpcpm_hours_month' => '2026-05' ) );
$layout['read by an Administrator']                      = card( 21, 22 );
ck( 'six cases, each drawn from the real card', array( count( $layout ), min( array_map( 'strlen', $layout ) ) > 200 ), array( 6, true ) );
ck( 'every id once in each', array_map( static function ( $html ) { preg_match_all( '# id="([^"]*)"#', $html, $m ); return array_values( array_diff_assoc( $m[1], array_unique( $m[1] ) ) ); }, array_values( $layout ) ), array_fill( 0, 6, array() ) );
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( $layout as $name => $html ) {
		// The months, folded on the page, are drawn open here too: that is how they are measured.
		wpcpm_layout_keep( 'Hours you gave: ' . $name, str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', $html ), 'mentor' );
	}
}

foreach ( array( 'includes/modules/class-wpcpm-mentor-hours.php', 'includes/modules/class-wpcpm-mentor-hours-card.php', 'bin/test-mentor-hours.php', 'bin/stubs/mentor-hours-world.php' ) as $file ) {
	ck( 'no em or en dash in ' . $file, preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) ), 0 );
}

finish();
