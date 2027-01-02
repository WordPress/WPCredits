<?php
/**
 * When a community event is, in the words of a student's Events page (`WPCPM_Community_Events_When`).
 *
 * What is pinned here and why:
 *
 * - **Every date has its weekday** (finding 8 of the review), and an event of several days says both ends.
 * - **The time left is counted in days of the student's calendar**, not in hours: an event in 20 hours can be tomorrow here
 *   and today there.
 * - **The days of a WordCamp are those of its place**: no time zone moves them.
 * - **An event that is on now says so on each of its days**, as a ticket and on top alike: it stands under today, with until
 *   when it runs. Only one of weeks is told by its last day from its second day on, as it is sorted by it.
 *
 * Run from the plugin root:  php bin/test-community-events-when.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );

function __( $text, $domain = '' ) { return $text; }
function _n( $one, $many, $n, $domain = '' ) { return 1 === (int) $n ? $one : $many; }
function _x( $text, $context, $domain = '' ) { return $text; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function get_option( $name, $default = false ) { return 'time_format' === $name ? 'g:i a' : $default; }
function wp_date( $format, $at, $zone = null ) { return ( new DateTime( '@' . $at ) )->setTimezone( $zone ?? new DateTimeZone( 'UTC' ) )->format( $format ); }

$fail = 0;
$pass = 0;
function ck( $label, $actual, $expected = true ) {
	global $fail, $pass;
	if ( $actual === $expected ) { ++$pass; echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

$file = dirname( __DIR__ ) . '/includes/modules/class-wpcpm-community-events-when.php';
if ( ! is_file( $file ) ) {
	echo "FAIL the class WPCPM_Community_Events_When is not there\n1 FAILURE(S)\n";
	exit( 1 );
}
require_once $file;

$warsaw  = new DateTimeZone( 'Europe/Warsaw' );
$kolkata = new DateTimeZone( 'Asia/Kolkata' );
/** A moment on the clock of Warsaw. */
$at = static function ( string $when ) use ( $warsaw ): int { return ( new DateTimeImmutable( $when, $warsaw ) )->getTimestamp(); };
/** An event with hours, and one of whole days. */
$hours = static function ( string $from, string $to ) use ( $at ): array { return array( 'start' => $at( $from ), 'end' => $at( $to ), 'days' => array() ); };
$days  = static function ( string $from, string $to ): array { return array( 'start' => strtotime( $from . ' 00:00 UTC' ), 'end' => strtotime( $to . ' 00:00 UTC' ) + DAY_IN_SECONDS, 'days' => array( $from, $to ) ); };
$now   = $at( '2026-09-21 09:30' );
$left  = static function ( array $event, $zone = null, $then = null ) use ( $warsaw, $now ) { return WPCPM_Community_Events_When::left( $event, $zone ?? $warsaw, $then ?? $now ); };
$line  = static function ( array $event, $zone = null, $then = null ) use ( $warsaw, $now ) { return WPCPM_Community_Events_When::line( $event, $zone ?? $warsaw, $then ?? $now ); };
$short = static function ( array $event, $then = null ) use ( $warsaw, $now ) { return WPCPM_Community_Events_When::short( $event, $warsaw, $then ?? $now ); };
$stub  = static function ( array $event, $then = null ) use ( $warsaw, $now ) { return WPCPM_Community_Events_When::stub( $event, $warsaw, $then ?? $now ); };

echo "=== The time left ===\n";

ck( 'today, tomorrow, in so many days up to fourteen, then the date',
	array( $left( $hours( '2026-09-21 20:00', '2026-09-21 22:00' ) ), $left( $hours( '2026-09-22 00:15', '2026-09-22 01:00' ) ), $left( $hours( '2026-09-23 08:00', '2026-09-23 09:00' ) ), $left( $hours( '2026-10-05 20:00', '2026-10-05 22:00' ) ), $left( $hours( '2026-10-06 20:00', '2026-10-06 22:00' ) ) ),
	array( 'Today.', 'Tomorrow.', 'In 2 days.', 'In 14 days.', 'October 6.' ) );
ck( 'an event that began yesterday evening and still runs is today\'s', $left( $hours( '2026-09-20 23:00', '2026-09-21 10:00' ) ), 'Today.' );
ck( 'the days are those of the reader\'s calendar: late this evening here is tomorrow in Kolkata', array( $left( $hours( '2026-09-21 21:00', '2026-09-21 22:00' ) ), $left( $hours( '2026-09-21 21:00', '2026-09-21 22:00' ), $kolkata ) ), array( 'Today.', 'Tomorrow.' ) );
ck( 'a day on which the clocks change is one day', $left( $hours( '2026-10-25 20:00', '2026-10-25 22:00' ), null, $at( '2026-10-24 23:30' ) ), 'Tomorrow.' );
ck( 'several days say both ends, in one month, over two, and before it begins as well as while it runs',
	array( $left( $days( '2027-04-09', '2027-04-11' ) ), $left( $days( '2026-09-30', '2026-10-01' ) ), $left( $days( '2026-09-25', '2026-09-26' ) ), $left( $days( '2026-09-01', '2026-12-20' ) ) ),
	array( 'April 9 to 11.', 'September 30 to October 1.', 'September 25 to 26.', 'September 1 to December 20.' ) );
ck( 'a WordCamp of one day counts down like an evening', $left( $days( '2026-09-26', '2026-09-26' ) ), 'In 5 days.' );
ck( 'about a year ahead the year is there', array( $left( $days( '2027-09-10', '2027-09-10' ) ), $left( $days( '2027-09-10', '2027-09-12' ) ), $left( $days( '2027-12-30', '2028-01-02' ) ) ), array( 'September 10, 2027.', 'September 10 to 12, 2027.', 'December 30, 2027 to January 2, 2028.' ) );

echo "=== The line under it ===\n";

ck( 'the weekday, the date and the hours', $line( $hours( '2026-09-24 20:00', '2026-09-24 22:00' ) ), 'Thursday, September 24, 8:00 pm to 10:00 pm' );
ck( 'past midnight the second moment has its day too', $line( $hours( '2026-09-24 23:00', '2026-09-25 01:00' ) ), 'Thursday, September 24, 11:00 pm to Friday, September 25, 1:00 am' );
ck( 'an event without an end names its beginning', $line( $hours( '2026-09-24 20:00', '2026-09-24 20:00' ) ), 'Thursday, September 24, 8:00 pm' );
ck( 'on the reader\'s clock', $line( $hours( '2026-09-24 20:00', '2026-09-24 22:00' ), $kolkata ), 'Thursday, September 24, 11:30 pm to Friday, September 25, 1:30 am' );
ck( 'one whole day, up to a week, and longer', array( $line( $days( '2026-09-26', '2026-09-26' ) ), $line( $days( '2027-04-09', '2027-04-11' ) ), $line( $days( '2026-09-01', '2026-12-20' ) ) ), array( 'Saturday, September 26', 'Friday to Sunday', 'Tuesday, September 1 to Sunday, December 20' ) );
ck( 'no time zone moves the days of a WordCamp', $line( $days( '2027-04-09', '2027-04-11' ), new DateTimeZone( 'America/Los_Angeles' ) ), 'Friday to Sunday' );

echo "=== A day by itself ===\n";

ck( 'a day that is over, in the last year too, has no year', array( WPCPM_Community_Events_When::date( '2026-09-10', $now, false ), WPCPM_Community_Events_When::date( '2026-12-10', $at( '2027-01-02 09:30' ), false ) ), array( 'September 10', 'December 10' ) );

echo "=== A ticket ===\n";

ck( 'the stub: weekday, day and month', $stub( $hours( '2026-09-30 20:00', '2026-09-30 22:00' ) ), array( 'at' => '2026-09-30', 'weekday' => 'Wed', 'day' => '30', 'month' => 'Sep' ) );
ck( 'the hour it begins, or how many days it takes', array( $short( $hours( '2026-09-30 20:00', '2026-09-30 22:00' ) ), $short( $days( '2027-02-13', '2027-02-13' ) ), $short( $days( '2027-01-29', '2027-01-30' ) ), $short( $days( '2027-05-27', '2027-05-29' ) ), $short( $days( '2027-05-25', '2027-05-29' ) ) ), array( '8:00 pm', 'One day', 'Two days', 'Three days', '5 days' ) );
ck( 'of weeks it says the last day instead', $short( $days( '2026-10-01', '2026-12-20' ) ), 'Until December 20' );
$runs = $days( '2026-09-01', '2026-12-20' );
ck( 'one of weeks that has begun stands under its last day, and says so', array( $stub( $runs )['at'], $short( $runs ) ), array( '2026-12-20', 'Last day' ) );

echo "=== An event that is on now ===\n";

/** What a ticket says of an event at a moment, and how many days ahead it is; then what it says on top. */
$says = static function ( array $event, string $then, $zone = null ) use ( $warsaw ) {
	$zone = $zone ?? $warsaw;
	$now  = ( new DateTimeImmutable( $then, $zone ) )->getTimestamp();
	$stub = WPCPM_Community_Events_When::stub( $event, $zone, $now );
	return array( $stub['weekday'] . ' ' . $stub['day'] . ', ' . WPCPM_Community_Events_When::short( $event, $zone, $now ), WPCPM_Community_Events_When::ahead( $event, $zone, $now ), WPCPM_Community_Events_When::left( $event, $zone, $now ) . ' ' . WPCPM_Community_Events_When::line( $event, $zone, $now ) );
};
$camp = $days( '2026-09-21', '2026-09-23' );
ck( 'a WordCamp the day before it begins', $says( $camp, '2026-09-20 12:00' ), array( 'Mon 21, Three days', 1, 'September 21 to 23. Monday to Wednesday' ) );
ck( 'on its first day it stands under today, with its last day', $says( $camp, '2026-09-21 12:00' ), array( 'Mon 21, Until September 23', 0, 'Today. Until Wednesday, September 23' ) );
ck( 'on its second day too', $says( $camp, '2026-09-22 12:00' ), array( 'Tue 22, Until September 23', 0, 'Today. Until Wednesday, September 23' ) );
ck( 'on its last day it says that', $says( $camp, '2026-09-23 12:00' ), array( 'Wed 23, Last day', 0, 'Today. Last day' ) );
ck( 'on a clock far behind it is on once it has begun, and on one far ahead until it is over, never under a day it does not have', array( $says( $camp, '2026-09-20 18:00', new DateTimeZone( 'America/Los_Angeles' ) ), $says( $camp, '2026-09-21 08:00', new DateTimeZone( 'Pacific/Kiritimati' ) ), $says( $camp, '2026-09-24 08:00', new DateTimeZone( 'Pacific/Kiritimati' ) ) ), array( array( 'Mon 21, Until September 23', 0, 'Today. Until Wednesday, September 23' ), array( 'Mon 21, Until September 23', 0, 'Today. Until Wednesday, September 23' ), array( 'Wed 23, Last day', 0, 'Today. Last day' ) ) );
ck( 'one of a single day is on all that day', $says( $days( '2026-09-21', '2026-09-21' ), '2026-09-21 12:00' ), array( 'Mon 21, One day', 0, 'Today. Monday, September 21' ) );
$night = $hours( '2026-09-20 23:00', '2026-09-21 01:00' );
ck( 'an evening that goes on past midnight: before it the hour it begins, after it today and the hour it ends', array( $says( $night, '2026-09-20 23:30' ), $says( $night, '2026-09-21 00:30' ) ), array( array( 'Sun 20, 11:00 pm', 0, 'Today. Sunday, September 20, 11:00 pm to Monday, September 21, 1:00 am' ), array( 'Mon 21, Until 1:00 am', 0, 'Today. Sunday, September 20, 11:00 pm to Monday, September 21, 1:00 am' ) ) );
$two = $hours( '2026-09-20 09:00', '2026-09-21 18:00' );
ck( 'one with hours over two days: before it begins its hour, then as a WordCamp', array( $says( $two, '2026-09-20 08:00' )[0], $says( $two, '2026-09-20 10:00' )[0], $says( $two, '2026-09-21 10:00' ) ), array( 'Sun 20, 9:00 am', 'Sun 20, Until September 21', array( 'Mon 21, Last day', 0, 'Today. Sunday, September 20, 9:00 am to Monday, September 21, 6:00 pm' ) ) );
ck( 'one of weeks is today\'s on its first day and on its last, and counts from its last in between', array( $says( $runs, '2026-09-01 12:00' ), $says( $runs, '2026-09-21 12:00' ), $says( $runs, '2026-12-20 10:00' ), $says( $runs, '2026-12-21 08:00', new DateTimeZone( 'Pacific/Kiritimati' ) ) ), array( array( 'Tue 1, Until December 20', 0, 'Today. Until Sunday, December 20' ), array( 'Sun 20, Last day', 90, 'September 1 to December 20. Tuesday, September 1 to Sunday, December 20' ), array( 'Sun 20, Last day', 0, 'Today. Last day' ) , array( 'Sun 20, Last day', 0, 'Today. Last day' ) ) );
ck( 'the longest that is on every day has seven days', array( $says( $days( '2026-09-15', '2026-09-21' ), '2026-09-18 12:00' )[0], $says( $days( '2026-09-15', '2026-09-22' ), '2026-09-18 12:00' )[0] ), array( 'Fri 18, Until September 21', 'Tue 22, Last day' ) );

echo "=== Today and tomorrow, for a tag ===\n";

$ahead = static function ( array $event, $then = null ) use ( $warsaw, $now ) { return WPCPM_Community_Events_When::ahead( $event, $warsaw, $then ?? $now ); };
ck( 'in days: today, tomorrow, later, and of one of weeks that has begun the days to its last', array( $ahead( $hours( '2026-09-21 20:00', '2026-09-21 22:00' ) ), $ahead( $hours( '2026-09-22 20:00', '2026-09-22 22:00' ) ), $ahead( $hours( '2026-10-22 20:00', '2026-10-22 22:00' ) ), $ahead( $runs ) ), array( 0, 1, 31, 90 ) );

echo 0 === $fail ? "\nALL PASS ($pass checks)\n" : "\n$fail FAILURE(S)\n";
exit( 0 === $fail ? 0 : 1 );
