<?php
/**
 * A student given a new mentor on the site is taken off the former mentor's calls.
 *
 * The students sync did that, and it no longer runs once the site keeps the record. The hourly reminders event
 * does it instead (`WPCPM_Group_Sessions::leave_former_calls()`). What is done with one student's calls is
 * `leave_former()`, tested in test-handlers.php; here, when the event acts, on whom, and that a fault with one
 * student leaves the others.
 *
 * Run: php bin/test-former-mentor-calls.php
 *
 * @package WPCredits_Program_Manager
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['hooks'] = array();
$GLOBALS['query'] = array();
$fail             = 0;

function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][] = array( $hook, $callback[1], $priority ); }
function get_posts( $args ) {
	$GLOBALS['query'][] = $args;

	return array_keys( $GLOBALS['calls'] );
}
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['calls'][ $id ]['mentor']; }
function get_users( $args ) {
	$found = array_search( $args['meta_value'], $GLOBALS['mentors'], true );

	return false === $found ? array() : array( $found );
}

class WPCPM_People {
	public static $on = false;
	public static function on_site() { return self::$on; }
}
class WPCPM_People_Freeze {
	public static $frozen = false;
	/** The number of looks that find no freeze before one begins; null for a freeze that does not begin. */
	public static $begins = null;
	public static function holds_fresh() {
		if ( null !== self::$begins && 0 > --self::$begins ) {
			return true;
		}

		return self::$frozen;
	}
}
class WPCPM_Roles {
	public static function id_of( $user ) { return (int) $user; }
}
class WPCPM_Mentors_Sync {
	const META_RECORD_ID = 'wpcpm_airtable_mentor_id';
}
class WPCPM_Students_Sync {
	public static function get_mentor( $student_id ) { return array( 'record_id' => $GLOBALS['mentor_of'][ $student_id ] ); }
}
class WPCPM_Mentor_Calls {
	const POST_TYPE      = 'wpcpm_mentor_call';
	const META_START     = '_wpcpm_call_start';
	const META_MENTOR    = '_wpcpm_call_mentor';
	const CRON_REMINDERS = 'wpcpm_mentor_call_reminders';
	public static function attendees( $id ) { return $GLOBALS['calls'][ $id ]['students']; }
	public static function student_record( $id ) {
		$GLOBALS['asked'][] = $id;

		if ( 32 === $id && $GLOBALS['faulty'] ) {
			throw new RuntimeException( 'a record that cannot be read' );
		}

		return 'enr' . $id;
	}
	public static function for_student( $id, $upcoming ) {
		$on = array();

		foreach ( $GLOBALS['calls'] as $call_id => $call ) {
			if ( in_array( $id, $call['students'], true ) ) {
				$on[] = (object) array( 'ID' => $call_id );
			}
		}

		return $on;
	}
	public static function mentee_row( $mentor_id, $record ) {
		return $GLOBALS['mentors'][ $mentor_id ] === $GLOBALS['mentor_of'][ (int) substr( $record, 3 ) ] ? array( 'record_id' => $record ) : null;
	}
	public static function capacity( $id ) { return 1; }
	public static function cancel_moved( $id ) {
		$GLOBALS['canceled'][] = $id;

		return '';
	}
}

/**
 * Report one check.
 *
 * @param string $what What is checked.
 * @param mixed  $got  What came.
 * @param mixed  $want What was wanted.
 */
function check( $what, $got, $want ) {
	global $fail;

	if ( $got === $want ) {
		echo "ok   $what\n";

		return;
	}

	++$fail;
	echo "FAIL $what\n     got:  ", json_encode( $got ), "\n     want: ", json_encode( $want ), "\n";
}

/**
 * One turn of the event's step.
 *
 * @return int[] The calls it canceled.
 */
function hourly() {
	$GLOBALS['canceled'] = array();
	$GLOBALS['asked']    = array();
	$GLOBALS['query']    = array();

	WPCPM_Group_Sessions::leave_former_calls();

	return $GLOBALS['canceled'];
}

require dirname( __DIR__ ) . '/includes/modules/class-wpcpm-group-sessions.php';

// Two mentors. Students 31 and 32 were 20's and are 21's now; 33 is still 20's; 34 has no mentor for now.
$GLOBALS['mentors']   = array( 20 => 'recMENTOR20', 21 => 'recMENTOR21' );
$GLOBALS['mentor_of'] = array( 31 => 'recMENTOR21', 32 => 'recMENTOR21', 33 => 'recMENTOR20', 34 => '' );
$GLOBALS['faulty']    = false;
$GLOBALS['calls']     = array(
	701 => array( 'mentor' => 20, 'students' => array( 31 ) ),
	702 => array( 'mentor' => 20, 'students' => array( 32 ) ),
	703 => array( 'mentor' => 20, 'students' => array( 33 ) ),
	704 => array( 'mentor' => 21, 'students' => array( 31 ) ),
	705 => array( 'mentor' => 20, 'students' => array( 34 ) ),
	706 => array( 'mentor' => 20, 'students' => array() ),
);

WPCPM_Group_Sessions::init();
check( 'it runs on the reminders\' own event, ahead of them, so nobody is reminded of a call that is then canceled',
	in_array( array( 'wpcpm_mentor_call_reminders', 'leave_former_calls', 5 ), $GLOBALS['hooks'], true ), true );

check( 'while Airtable keeps the record it leaves the calls to the students sync, and reads none', array( hourly(), $GLOBALS['query'] ), array( array(), array() ) );

WPCPM_People::$on              = true;
WPCPM_People_Freeze::$frozen = true;
check( 'while the record is frozen it touches nothing', array( hourly(), $GLOBALS['query'] ), array( array(), array() ) );

WPCPM_People_Freeze::$frozen = false;
check( 'once the site keeps the record, the calls with a former mentor go, and only those', hourly(), array( 701, 702 ) );
check( 'each student is looked at once, however many calls they are on', $GLOBALS['asked'], array( 31, 32, 33, 34 ) );

WPCPM_People_Freeze::$begins = 2;
check( 'a freeze that begins while it runs stops it there: the first student\'s call goes and no other', array( hourly(), $GLOBALS['asked'] ), array( array( 701 ), array( 31 ) ) );
WPCPM_People_Freeze::$begins = null;
hourly();

$clause = $GLOBALS['query'][0]['meta_query'][0];
check( 'it reads the calls still to come and not one under way',
	array( $GLOBALS['query'][0]['post_status'], $clause['key'], $clause['compare'], abs( $clause['value'] - time() ) < 5 ),
	array( 'private', '_wpcpm_call_start', '>', true ) );

$GLOBALS['faulty']    = true;
$GLOBALS['mentor_of'][33] = 'recMENTOR21';
check( 'a fault with one student leaves the others: they are still taken off', hourly(), array( 701, 703 ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
