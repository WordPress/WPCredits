<?php
/**
 * Mentors module - booked mentor calls.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One booked call between a mentor and one of their students.
 *
 * Stored as a private post type for the reasons notes are: the syncs rewrite the
 * `wpcpm_mentees` meta wholesale on every run, so anything kept in there is destroyed
 * the next time anything syncs, and a diary is a set of rows to be ordered and
 * queried rather than one array two browser tabs can clobber.
 *
 * The start time lives in post meta as a UTC timestamp rather than in `post_date`.
 * `post_date` is when the booking was *made* - worth keeping distinct, because "you
 * booked this three weeks ago" and "this call is on Thursday" are different facts, and
 * conflating them would make `get_post_time()` lie about one of them.
 *
 * Canceling trashes the post rather than deleting it. A trashed booking drops out of
 * every query for live rows (they ask for `private`), so it frees its slot immediately,
 * but it is still there if anyone has to work out what happened to a call somebody
 * swears they booked.
 */
class WPCPM_Mentor_Calls {

	const POST_TYPE = 'wpcpm_mentor_call';

	/** Post meta: UTC timestamp the call starts. */
	const META_START = '_wpcpm_call_start';

	/** Post meta: UTC timestamp the call ends. */
	const META_END = '_wpcpm_call_end';

	/** Post meta: the mentor's WP user ID. */
	const META_MENTOR = '_wpcpm_call_mentor';

	/** Post meta: the student's WP user ID. */
	const META_STUDENT = '_wpcpm_call_student';

	/** Post meta: the student's Airtable record ID - the durable identity. */
	const META_RECORD = '_wpcpm_call_student_record';

	/** Post meta: the student's name when they booked, for listings. */
	const META_NAME = '_wpcpm_call_student_name';

	/** Post meta: the timezone the student was looking at when they booked. */
	const META_ZONE = '_wpcpm_call_zone';

	/** Post meta: who canceled, if anyone. */
	const META_CANCELLED_BY = '_wpcpm_call_cancelled_by';

	/** Marks that the reminder for a call has already gone out. */
	const META_REMINDED = '_wpcpm_call_reminded';

	/**
	 * How many students a call has room for.
	 *
	 * Absent or 1 means a one-to-one call, which is every call that existed before group
	 * sessions - so nothing has to be migrated and an unmarked call keeps behaving exactly
	 * as it did.
	 */
	const META_CAPACITY = '_wpcpm_call_capacity';

	/** Cron hook that sweeps for calls needing a reminder. */
	const CRON_REMINDERS = 'wpcpm_send_call_reminders';

	/** How long before a call the reminder goes out, in hours. */
	const REMINDER_LEAD = 24;

	const ACTION_BOOK   = 'wpcpm_book_call';
	const ACTION_CANCEL = 'wpcpm_cancel_call';
	const ACTION_ZONE   = 'wpcpm_set_timezone';

	/** Longest "what would you like to discuss" accepted. */
	const MAX_TOPIC = 1000;

	/** Seconds before a held booking lock is treated as abandoned. */
	const LOCK_TIMEOUT = 30;

	/**
	 * Hooks.
	 *
	 * Book and the timezone save are also registered for signed-out requests, on
	 * `admin_post_nopriv_`: without that arm, a request from somebody whose login lapsed while
	 * the page sat open never reaches this class at all - core answers it with its own blank
	 * wp_die( '', 400 ) first (1.116.1).
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'admin_post_' . self::ACTION_BOOK, array( __CLASS__, 'handle_book' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_BOOK, array( __CLASS__, 'handle_book' ) );
		add_action( 'admin_post_' . self::ACTION_CANCEL, array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_' . self::ACTION_ZONE, array( __CLASS__, 'handle_timezone' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_ZONE, array( __CLASS__, 'handle_timezone' ) );
		add_action( self::CRON_REMINDERS, array( __CLASS__, 'send_reminders' ) );
	}

	/**
	 * Start the reminder sweep. Called on activation.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_REMINDERS ) ) {
			// Hourly, not daily: the sweep only has to run often enough that a call is caught
			// while it is still inside the reminder window, and a daily run would miss any
			// call whose window opened and closed between two of them.
			wp_schedule_event( time() + MINUTE_IN_SECONDS * 5, 'hourly', self::CRON_REMINDERS );
		}
	}

	/**
	 * Stop the reminder sweep. Called on deactivation.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_REMINDERS );
	}

	/**
	 * Register the call post type.
	 *
	 * Invisible everywhere, like notes: these are private appointments between named
	 * people, and the only routes to them are the two dashboards, each of which checks
	 * the reader against the assignment first.
	 *
	 * Rows are inserted and read as `private`, never `publish`, and every read names the
	 * status because `get_posts()` defaults to `publish`. WordPress treats a published row
	 * of any post type as published work by its author: `redirect_canonical()` answers
	 * `?author=N` with a 301 to `/author/<login>/` for every account with one, and the
	 * users REST route and sitemap count them too. The author here is the student who
	 * booked, so a `publish` call handed out their login. `WPCPM_Privacy_Guard` flips the
	 * rows written before this on upgrade.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Mentor calls', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Mentor call', 'wpcredits-program-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'editor', 'author' ),
				'capability_type'     => array( 'wpcpm_mentor_call', 'wpcpm_mentor_calls' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/*
	 * Who is whose
	 * --------------------------------------------------------------------
	 */

	/**
	 * The enrollment key a WP account belongs to: a Students record ID, or the site's own key.
	 *
	 * The account's stored link first. While the site keeps the record, when the link is empty or names no enrollment
	 * the site keeps, the account's own enrollment, as its mentor card finds it (`account_record()`), so a call's
	 * writers lock that record and meet an erasure's refusals. An account that holds no enrollment at all answers its
	 * stored link as before, and so does every account before the switch.
	 *
	 * @param int $user_id User ID.
	 * @return string The key, or an empty string.
	 */
	public static function student_record( $user_id ) {
		$record = get_user_meta( (int) $user_id, WPCPM_Students_Sync::META_RECORD_ID, true );
		$record = is_string( $record ) ? trim( $record ) : '';

		return self::account_record( $user_id, WPCPM_People_Keys::is_enrollment_key( trim( (string) $record ) ) ? $record : '' );
	}

	/**
	 * The record a call's writes about an account go under, in site mode: the record given, while the site keeps an
	 * enrollment for it, removed ones included; else, when it is empty or names no enrollment, the key of the account's
	 * own enrollment from the same source its mentor card is read from in site mode
	 * (`WPCPM_People_Views::account_keys_for()`). An account that holds no enrollment, a site that does not keep the
	 * record yet (its copies are what a mentor card reads then, and the enrollments' store is not asked), keeps
	 * the record given.
	 *
	 * @param int    $user_id User ID.
	 * @param string $record  The record given, trimmed.
	 * @return string
	 */
	private static function account_record( $user_id, $record ) {
		$record = trim( (string) $record );

		if ( (int) $user_id <= 0 || ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() ) {
			return $record;
		}

		// A live enrollment first: a page that read the list of them knows it already, and a removed one takes a search of its
		// own (1.123.186).
		if ( '' !== $record && ( 0 !== WPCPM_Enrollments::find_by_key( $record ) || 0 !== WPCPM_Enrollments::find_by_key( $record, true ) ) ) {
			return $record;
		}

		$keys = WPCPM_People_Views::account_keys_for( (int) $user_id, false );
		$own  = isset( $keys[ WPCPM_Students_Sync::META_RECORD_ID ] ) && is_string( $keys[ WPCPM_Students_Sync::META_RECORD_ID ] ) ? trim( $keys[ WPCPM_Students_Sync::META_RECORD_ID ] ) : '';

		return '' !== $own ? $own : $record;
	}

	/**
	 * The mentor a student books with.
	 *
	 * Two routes, because the two sides of the link are written by two different syncs
	 * and either can be the stale one. The student's own mentor card is authoritative
	 * when it resolves - it is what the student is shown as "your mentor" - and the
	 * mentor's mentee list is the fallback, which covers a student whose card has not
	 * been rebuilt since their mentor's account was created.
	 *
	 * @param int $student_id Student user ID.
	 * @return WP_User|null
	 */
	public static function mentor_for_student( $student_id ) {
		$student_id = (int) $student_id;

		// Resolved more than once per request - the calendar asks, and so does every
		// check that takes a mentor argument it might not have been given.
		static $resolved = array();

		if ( isset( $resolved[ $student_id ] ) ) {
			return $resolved[ $student_id ] ? get_user_by( 'id', $resolved[ $student_id ] ) : null;
		}

		$card   = WPCPM_Students_Sync::get_mentor( $student_id );
		$record = isset( $card['record_id'] ) ? trim( (string) $card['record_id'] ) : '';

		if ( '' !== $record ) {
			// `'ID'` as a string, not `array( 'ID' )` and not `'all'`. Both of those make
			// `WP_User_Query` hand core's `cache_users()` whole rows, and on this site something
			// in the stack leaves them as raw `stdClass` - so `update_meta_cache()` tries to
			// `intval()` an object and raises a warning on every student card render. Asking for
			// a flat list of IDs and hydrating one of them here avoids the path entirely.
			$found = get_users(
				array(
					'meta_key'   => WPCPM_Mentors_Sync::META_RECORD_ID,
					'meta_value' => $record,
					'number'     => 1,
					'fields'     => 'ID',
				)
			);

			$found = ! empty( $found[0] ) ? array( get_user_by( 'id', WPCPM_Roles::id_of( $found[0] ) ) ) : array();

			if ( ! empty( $found[0] ) && $found[0] instanceof WP_User ) {
				$resolved[ $student_id ] = (int) $found[0]->ID;

				return $found[0];
			}
		}

		$mentor = self::scan_for_mentor( $student_id );

		$resolved[ $student_id ] = $mentor instanceof WP_User ? (int) $mentor->ID : 0;

		return $mentor;
	}

	/**
	 * Find a student's mentor by reading every mentor's mentee list.
	 *
	 * The fallback, and an expensive one: mentee lists are serialized user meta, so
	 * there is no way to query into them and the only route is to read all of them. That
	 * is fine as a rescue for a stale student card and unacceptable on every page load,
	 * which is what it would be otherwise - a student whose mentor genuinely cannot be
	 * resolved would pay for the full scan every time they opened their dashboard. So
	 * the answer is cached, *including* the answer "nobody", which is the case that
	 * would otherwise never stop scanning.
	 *
	 * @param int $student_id Student user ID.
	 * @return WP_User|null
	 */
	private static function scan_for_mentor( $student_id ) {
		$record = self::student_record( $student_id );

		if ( '' === $record ) {
			return null;
		}

		$key    = 'wpcpm_call_mentor_' . $record;
		$cached = get_transient( $key );

		if ( false !== $cached ) {
			// Zero is a real answer here, cached so the scan does not repeat.
			$user = (int) $cached ? get_user_by( 'id', (int) $cached ) : null;

			return $user instanceof WP_User ? $user : null;
		}

		$found = null;

		foreach ( WPCPM_Mentors_Dashboard::all_mentors() as $mentor ) {
			foreach ( WPCPM_Mentors_Dashboard::get_mentees( $mentor->ID ) as $mentee ) {
				if ( isset( $mentee['record_id'] ) && (string) $mentee['record_id'] === $record ) {
					$found = $mentor;
					break 2;
				}
			}
		}

		set_transient( $key, $found instanceof WP_User ? (int) $found->ID : 0, HOUR_IN_SECONDS );

		return $found;
	}

	/**
	 * The mentor's stored row for a student, if they have one.
	 *
	 * @param int    $mentor_id Mentor user ID.
	 * @param string $record    Student's Airtable record ID.
	 * @return array|null
	 */
	public static function mentee_row( $mentor_id, $record ) {
		foreach ( WPCPM_Mentors_Dashboard::get_mentees( (int) $mentor_id ) as $mentee ) {
			if ( isset( $mentee['record_id'] ) && (string) $mentee['record_id'] === (string) $record ) {
				return $mentee;
			}
		}

		return null;
	}

	/**
	 * Why a student cannot book, or an empty string if they can.
	 *
	 * Returns the reason rather than a boolean because every one of these is worth
	 * telling the student - "no slots" and "you already have a call" and "mentoring has
	 * finished" all look like a broken calendar otherwise.
	 *
	 * @param int          $student_id Student user ID.
	 * @param WP_User|null $mentor     Their mentor, if already resolved.
	 * @param bool         $private    Whether it is a private call. Joining a group session passes
	 *                                 false: a session has its own time and its own places, so
	 *                                 neither the mentor's published hours (1.123.160) nor their
	 *                                 per-student limit (1.107.1) is asked.
	 * @return string Empty string when booking is allowed.
	 */
	public static function why_not_bookable( $student_id, $mentor = null, $private = true ) {
		$mentor = $mentor instanceof WP_User ? $mentor : self::mentor_for_student( $student_id );

		if ( ! $mentor instanceof WP_User ) {
			return __( 'You do not have a mentor account linked yet, so there is nobody to book a call with.', 'wpcredits-program-manager' );
		}

		$record = self::student_record( $student_id );
		$row    = '' !== $record ? self::mentee_row( $mentor->ID, $record ) : null;

		if ( null !== $row && ! empty( $row['is_past'] ) ) {
			return __( 'Your time on the program has finished, so calls can no longer be booked.', 'wpcredits-program-manager' );
		}

		if ( ! $private ) {
			return '';
		}

		if ( ! WPCPM_Mentor_Availability::is_published( $mentor->ID ) ) {
			return __( 'Your mentor has not set their availability yet. This calendar fills in as soon as they do.', 'wpcredits-program-manager' );
		}

		// The limit is how many one-to-one calls a student may hold at once. A group session the
		// student joined is an upcoming call too, but it is not counted: a session's places are
		// its own limit, and a mentor who runs one a week wants every student on all of them
		// (1.107.1, a mentor's request relayed by the product owner).
		$schedule = WPCPM_Mentor_Availability::get( $mentor->ID );
		$held     = 0;

		foreach ( self::for_student( $student_id, true ) as $call ) {
			if ( self::capacity( $call->ID ) <= 1 ) {
				++$held;
			}
		}

		if ( $held >= $schedule['per_student'] ) {
			return _n(
				'You already have a call booked. Cancel it if you need a different time.',
				'You have booked as many calls as your mentor takes at once. Cancel one if you need a different time.',
				(int) $schedule['per_student'],
				'wpcredits-program-manager'
			);
		}

		return '';
	}

	/**
	 * Whether a user may cancel a booking.
	 *
	 * The student who booked it, the mentor it is with, and program managers. A mentor
	 * cannot cancel another mentor's call.
	 *
	 * @param WP_Post          $call Call post.
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function user_can_cancel( WP_Post $call, $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		if ( user_can( $user->ID, WPCPM_Roles::CAP_MANAGE ) ) {
			return true;
		}

		if ( (int) get_post_meta( $call->ID, self::META_MENTOR, true ) === (int) $user->ID ) {
			return true;
		}

		// A group session is the mentor's and a manager's to cancel, never a student's: a student
		// leaves it instead. Its first attendee row is whoever joined first, not a booking, and
		// reading it as one let that student cancel the session for everybody (the deep check of
		// 1.109.1, SESSIONS-1; 1.109.2).
		if ( self::capacity( $call->ID ) > 1 ) {
			return false;
		}

		return (int) get_post_meta( $call->ID, self::META_STUDENT, true ) === (int) $user->ID;
	}

	/*
	 * Queries
	 * --------------------------------------------------------------------
	 */

	/**
	 * Start timestamps already booked with a mentor in a window.
	 *
	 * Keyed by timestamp so the caller can test membership rather than search. What
	 * `handle_book()`'s after-write check asks: whether two bookings landed on one instant. What
	 * blocks time is a call's whole length, which `taken_spans()` answers (SESSIONS-4).
	 *
	 * Unbounded, as the edit path's own clash read is: this used to stop at 500, and a monthly
	 * repeat rule makes that reachable, since a series of sixteen spans fifteen months of diary.
	 * A read cut short would answer "nothing there" for a date the mentor is already busy on. The
	 * query asks for IDs only, so reading the window out is cheap (the final review of 1.109.0).
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @param int $from      UTC timestamp, inclusive.
	 * @param int $to        UTC timestamp, inclusive.
	 * @return array<int, true>
	 */
	public static function taken_starts( $mentor_id, $from, $to ) {
		$calls = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'   => self::META_MENTOR,
						'value' => (int) $mentor_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'     => self::META_START,
						'value'   => array( (int) $from, (int) $to ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$taken = array();

		foreach ( $calls as $call_id ) {
			$taken[ (int) get_post_meta( $call_id, self::META_START, true ) ] = true;
		}

		return $taken;
	}

	/**
	 * The calls a mentor holds that run into a window, as spans: when each starts and when it ends.
	 *
	 * What blocks time is a call's whole length, not its start (the deep check of 1.109.1,
	 * SESSIONS-4): read as instants, a sixty-minute session at 10:00 over thirty-minute slots left
	 * 10:30 bookable, a session at 10:15 blocked no slot at all, and a session planned over a call
	 * that started at another minute was accepted. A slot, a planned session and a moved one are
	 * each tested against these for overlap (`overlaps()`).
	 *
	 * Read from a day before the window, since a call that started before it may still be running
	 * into it and nothing is booked for as long as a day (a session runs eight hours at most).
	 * Unbounded, as `taken_starts()` is and for its reason.
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @param int $from      UTC timestamp, the window's start.
	 * @param int $to        UTC timestamp, the window's end.
	 * @param int $except    A call to leave out, the one being moved, since every call overlaps
	 *                       itself; 0 for none.
	 * @return array[] Each `start` and `end`, UTC timestamps.
	 */
	public static function taken_spans( $mentor_id, $from, $to, $except = 0 ) {
		$calls = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'exclude'          => $except ? array( (int) $except ) : array(),
				'suppress_filters' => false,
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'   => self::META_MENTOR,
						'value' => (int) $mentor_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'     => self::META_START,
						'value'   => array( (int) $from - DAY_IN_SECONDS, (int) $to ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$spans = array();

		foreach ( $calls as $call_id ) {
			$start = (int) get_post_meta( $call_id, self::META_START, true );

			// A call with no end on record still blocks its own start.
			$end = max( (int) get_post_meta( $call_id, self::META_END, true ), $start + 1 );

			if ( $end > (int) $from ) {
				$spans[] = array(
					'start' => $start,
					'end'   => $end,
				);
			}
		}

		return $spans;
	}

	/**
	 * Whether a stretch of time overlaps any of a set of spans.
	 *
	 * Two stretches overlap when each starts before the other ends. One that starts as another
	 * ends does not, so a session may follow a call with no gap between them.
	 *
	 * @param int     $start UTC timestamp.
	 * @param int     $end   UTC timestamp.
	 * @param array[] $spans From `taken_spans()`.
	 * @return bool
	 */
	public static function overlaps( $start, $end, array $spans ) {
		foreach ( $spans as $span ) {
			if ( (int) $start < (int) $span['end'] && (int) $span['start'] < (int) $end ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A mentor's calls, soonest first.
	 *
	 * @param int  $mentor_id Mentor user ID.
	 * @param bool $upcoming  Only calls that have not started.
	 * @return WP_Post[]
	 */
	public static function for_mentor( $mentor_id, $upcoming = true ) {
		return self::query(
			array(
				array(
					'key'   => self::META_MENTOR,
					'value' => (int) $mentor_id,
					'type'  => 'NUMERIC',
				),
			),
			$upcoming
		);
	}

	/**
	 * A student's calls, soonest first.
	 *
	 * @param int  $student_id Student user ID.
	 * @param bool $upcoming   Only calls that have not started.
	 * @return WP_Post[]
	 */
	public static function for_student( $student_id, $upcoming = true ) {
		return self::query(
			array(
				array(
					'key'   => self::META_STUDENT,
					'value' => (int) $student_id,
					'type'  => 'NUMERIC',
				),
			),
			$upcoming
		);
	}

	/**
	 * The calls carrying one meta value, soonest first: how a session series is read (1.108.0).
	 *
	 * @param string $key      Meta key.
	 * @param int    $value    The value, a post ID.
	 * @param bool   $upcoming Only calls that have not started.
	 * @return WP_Post[]
	 */
	public static function having( $key, $value, $upcoming = true ) {
		return self::query(
			array(
				array(
					'key'   => (string) $key,
					'value' => (int) $value,
					'type'  => 'NUMERIC',
				),
			),
			$upcoming
		);
	}

	/**
	 * Calls about one student's enrollment key, whatever account booked them.
	 *
	 * @param string $record   The enrollment key: a Students record ID, or the site's own.
	 * @param bool   $upcoming Only calls that have not started.
	 * @return WP_Post[]
	 */
	public static function for_record( $record, $upcoming = true ) {
		if ( ! WPCPM_People_Keys::is_enrollment_key( trim( (string) $record ) ) ) {
			return array();
		}

		return self::query(
			array(
				array(
					'key'   => self::META_RECORD,
					'value' => (string) $record,
				),
			),
			$upcoming
		);
	}

	/**
	 * Run a call query ordered by start time.
	 *
	 * @param array $clauses  Meta query clauses.
	 * @param bool  $upcoming Only calls that have not started.
	 * @return WP_Post[]
	 */
	private static function query( array $clauses, $upcoming ) {
		if ( $upcoming ) {
			$clauses[] = array(
				'key'     => self::META_START,
				// The call is still "upcoming" while it is happening; a mentor looking at
				// the page during a call should see it, not an empty diary.
				'value'   => time() - HOUR_IN_SECONDS,
				'compare' => '>=',
				'type'    => 'NUMERIC',
			);
		}

		$clauses['relation'] = 'AND';

		return get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => 200,
				'orderby'          => 'meta_value_num',
				'meta_key'         => self::META_START,
				'order'            => $upcoming ? 'ASC' : 'DESC',
				'suppress_filters' => false,
				'meta_query'       => $clauses,
			)
		);
	}

	/**
	 * The facts about a call, resolved for display.
	 *
	 * @param WP_Post $call Call post.
	 * @return array
	 */
	public static function details( WP_Post $call ) {
		$attendees = self::attendees( $call->ID );

		return array(
			'id'         => (int) $call->ID,
			'start'      => (int) get_post_meta( $call->ID, self::META_START, true ),
			'end'        => (int) get_post_meta( $call->ID, self::META_END, true ),
			'mentor_id'  => (int) get_post_meta( $call->ID, self::META_MENTOR, true ),
			// The first attendee, which for a one-to-one call is the only one. Kept so every
			// caller written before group sessions reads what it always read.
			'student_id' => (int) get_post_meta( $call->ID, self::META_STUDENT, true ),
			'record'     => (string) get_post_meta( $call->ID, self::META_RECORD, true ),
			'name'       => (string) get_post_meta( $call->ID, self::META_NAME, true ),
			'zone'       => (string) get_post_meta( $call->ID, self::META_ZONE, true ),
			'topic'      => (string) $call->post_content,
			'booked'     => get_post_time( 'U', true, $call ),
			'capacity'   => self::capacity( $call->ID ),
			'attendees'  => $attendees,
			'is_group'   => self::capacity( $call->ID ) > 1,
			'places'     => max( 0, self::capacity( $call->ID ) - count( $attendees ) ),
		);
	}

	/*
	 * Attendees
	 * --------------------------------------------------------------------
	 *
	 * **A call's attendees are repeated `META_STUDENT` rows, not one serialized list.** That is
	 * the whole reason group sessions needed no new queries: `for_student()` and `for_record()`
	 * match a meta *value*, so a student finds a session they joined with the same query that
	 * finds their own one-to-one calls, and `taken_spans()` - which is what stops a private call
	 * being booked over a group session - reads a session exactly as it reads a call.
	 *
	 * `get_post_meta( …, true )` returns the first row, so a one-to-one call still reads as it
	 * always did.
	 */

	/**
	 * How many students this call has room for.
	 *
	 * @param int $call_id Call post ID.
	 * @return int One or more.
	 */
	public static function capacity( $call_id ) {
		$capacity = (int) get_post_meta( (int) $call_id, self::META_CAPACITY, true );

		return $capacity > 1 ? $capacity : 1;
	}

	/**
	 * The users attending, in the order they joined.
	 *
	 * @param int $call_id Call post ID.
	 * @return int[] User IDs.
	 */
	public static function attendees( $call_id ) {
		$ids = get_post_meta( (int) $call_id, self::META_STUDENT, false );
		$out = array();

		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$id = (int) $id;

			if ( $id > 0 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}

		return $out;
	}

	/**
	 * The Airtable records of the users attending.
	 *
	 * Read separately rather than paired with the user IDs: a note written after a group session
	 * is keyed to records, and this is the list it needs.
	 *
	 * @param int $call_id Call post ID.
	 * @return string[] Record IDs.
	 */
	public static function attendee_records( $call_id ) {
		$records = get_post_meta( (int) $call_id, self::META_RECORD, false );
		$out     = array();

		foreach ( is_array( $records ) ? $records : array() as $record ) {
			$record = trim( (string) $record );

			if ( '' !== $record && ! in_array( $record, $out, true ) ) {
				$out[] = $record;
			}
		}

		return $out;
	}

	/**
	 * Whether a call still has room.
	 *
	 * @param int $call_id Call post ID.
	 * @return bool
	 */
	public static function has_room( $call_id ) {
		return count( self::attendees( $call_id ) ) < self::capacity( $call_id );
	}

	/**
	 * Add somebody to a call.
	 *
	 * `add_post_meta()`, not `update_post_meta()`: the second would replace the row and the
	 * session would hold one attendee however many joined.
	 *
	 * The rows are written under the lock of the enrollment the record names, the enrollment read
	 * again there (`under_record()`): a record an erasure has marked, or that reads erased, is not
	 * added, and nor is one whose lock is held elsewhere. Why comes back in `$why` as the flag the
	 * page says it with: `erasing` (the store's words for a record being erased), `blocked` (an
	 * erased record, refused as a student who cannot book), `busy`, or `error`; empty when added or
	 * refused for being already on, or for no student.
	 *
	 * A record given empty, or one that names no enrollment, is the account's own enrollment's key, as
	 * `student_record()` answers it, so the rows go under that record's lock.
	 *
	 * @param int    $call_id    Call post ID.
	 * @param int    $student_id Student user ID.
	 * @param string $record     Their Airtable record.
	 * @param string $why        Set to the refusal's flag, or empty.
	 * @return bool Whether they were added.
	 */
	public static function add_attendee( $call_id, $student_id, $record, &$why = null ) {
		$call_id    = (int) $call_id;
		$student_id = (int) $student_id;
		$why        = '';

		if ( $student_id <= 0 || in_array( $student_id, self::attendees( $call_id ), true ) ) {
			return false;
		}

		$record = self::account_record( $student_id, $record );

		$added = self::under_record(
			$record,
			static function () use ( $call_id, $student_id, $record ) {
				add_post_meta( $call_id, self::META_STUDENT, $student_id );

				if ( '' !== $record ) {
					add_post_meta( $call_id, self::META_RECORD, $record );
				}

				return true;
			}
		);

		if ( is_wp_error( $added ) ) {
			$why = self::refusal_flag( $added );

			return false;
		}

		return true;
	}

	/**
	 * Run a call's writes about a student under the lock of the enrollment the record names, the
	 * enrollment read again there (`WPCPM_Enrollments::with_key()`): refused before the first write
	 * while an erasure has marked it (`wpcpm_enr_erasing`) or once it reads erased
	 * (`wpcpm_enr_erased`), and while the lock is held elsewhere (`wpcpm_person_locked`). The lock is
	 * let go after the writes, on every path; the booking lock, when the caller holds it, is taken
	 * before it. A record no enrollment holds, or a site without the store, writes as before.
	 *
	 * @param string   $record The student's enrollment key, or an old Airtable ID.
	 * @param callable $work   The writes.
	 * @return mixed What `$work` returns, or the refusal.
	 */
	private static function under_record( $record, callable $work ) {
		return class_exists( 'WPCPM_Enrollments' ) ? WPCPM_Enrollments::with_key( trim( (string) $record ), $work ) : $work( null );
	}

	/**
	 * A booking's post whose student's record, account or words were refused: deleted, so nothing half written is
	 * left, and the failure `handle_book()` answers, told as a call that could not be saved (`refusal_flag()`).
	 *
	 * @param int $post_id The call's post ID.
	 * @return WP_Error
	 */
	private static function unsaved( $post_id ): WP_Error {
		wp_delete_post( (int) $post_id, true );

		return new WP_Error( 'wpcpm_call_unsaved' );
	}

	/**
	 * The page's flag for a refusal of `under_record()`: the store's words for a record being
	 * erased; an erased record refused as a student who cannot book, the words a student whose
	 * record is erased meets on the next press; a lock held elsewhere as a booking going through at
	 * the same moment; anything else as a call that could not be saved.
	 *
	 * @param WP_Error $refusal The refusal.
	 * @return string
	 */
	private static function refusal_flag( WP_Error $refusal ): string {
		$flags = array(
			'wpcpm_enr_erasing'   => 'erasing',
			'wpcpm_enr_erased'    => 'blocked',
			'wpcpm_person_locked' => 'busy',
		);

		return isset( $flags[ $refusal->get_error_code() ] ) ? $flags[ $refusal->get_error_code() ] : 'error';
	}

	/**
	 * Take somebody off a call.
	 *
	 * @param int    $call_id    Call post ID.
	 * @param int    $student_id Student user ID.
	 * @param string $record     Their Airtable record.
	 */
	public static function remove_attendee( $call_id, $student_id, $record ) {
		delete_post_meta( (int) $call_id, self::META_STUDENT, (int) $student_id );

		if ( '' !== trim( (string) $record ) ) {
			delete_post_meta( (int) $call_id, self::META_RECORD, trim( (string) $record ) );
		}
	}

	/*
	 * Booking
	 * --------------------------------------------------------------------
	 */

	/**
	 * Take the booking lock for a mentor.
	 *
	 * `add_option()` is the test-and-set: it returns false when the row already exists. It is the
	 * project's accepted primitive for this, the one the syncs take their run locks with, and it
	 * is not a strict mutex (the deep check of 1.109.1, SESSIONS-8). WordPress writes the row with
	 * `INSERT ... ON DUPLICATE KEY UPDATE` and reports a win by the rows that write affected, and
	 * skips its own existence check once `get_option()` has cached the key as absent. So two claims
	 * made in different seconds while no row exists can both be told they won, each writing a
	 * different time; and two requests that both find a lock older than `LOCK_TIMEOUT` each delete
	 * it and claim it, the second deleting the first's fresh row.
	 *
	 * Both windows are a few milliseconds wide, and what is lost when one is hit is bounded: a
	 * session one student over its places, or a call and a session at one moment. A booking alone
	 * checks again after it writes, and the older of two bookings on one start keeps it
	 * (`handle_book()`).
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @return bool Whether the lock was taken.
	 */
	private static function lock( $mentor_id ) {
		$key  = 'wpcpm_call_lock_' . (int) $mentor_id;
		$held = get_option( $key );

		// A request that died between taking the lock and releasing it would otherwise
		// close the mentor's calendar permanently.
		if ( false !== $held && ( time() - (int) $held ) > self::LOCK_TIMEOUT ) {
			delete_option( $key );
		}

		return (bool) add_option( $key, time(), '', false );
	}

	/**
	 * Release the booking lock.
	 *
	 * @param int $mentor_id Mentor user ID.
	 */
	private static function unlock( $mentor_id ) {
		delete_option( 'wpcpm_call_lock_' . (int) $mentor_id );
	}

	/**
	 * Book a slot.
	 */
	public static function handle_book() {
		// Before the nonce: a nonce is bound to the user and the session it was made in, so a
		// login that lapsed after the page was drawn fails the nonce first and meets core's
		// "link has expired" page, never this sentence (1.116.1, mirroring SURFACES-4).
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Log in to book a call.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_BOOK );

		$student_id = get_current_user_id();

		// A program manager booking on a student's behalf is a real need - a student
		// who cannot get into their account still has to be seen.
		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) && isset( $_POST['student'] ) ) {
			$requested = absint( wp_unslash( $_POST['student'] ) );

			if ( $requested ) {
				$student_id = $requested;
			}
		}

		$start  = isset( $_POST['start'] ) ? absint( wp_unslash( $_POST['start'] ) ) : 0;
		$mentor = self::mentor_for_student( $student_id );

		// The topic as typed, kept when the slot is lost to somebody else or to a booking going
		// through at the same moment, so the next slot is booked without typing it again
		// (1.123.58, CARD-04). What an earlier refusal kept is dropped first.
		$form  = self::booking_form( $start, $student_id );
		$typed = isset( $_POST['topic'] ) && is_scalar( $_POST['topic'] ) ? wp_unslash( (string) $_POST['topic'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept as typed for the box's redraw, and escaped where it is drawn; sanitized below before it is saved.

		WPCPM_Flash::forget( $form );

		if ( ! $mentor instanceof WP_User ) {
			self::bounce( 'no-mentor' );
		}

		$reason = self::why_not_bookable( $student_id, $mentor );

		if ( '' !== $reason ) {
			self::bounce( 'blocked' );
		}

		if ( ! self::lock( $mentor->ID ) ) {
			// Somebody else is mid-booking with this mentor. Sending them back to try
			// again is honest; queueing behind a lock in a page request is not.
			self::keep_topic( $form, $start, $typed );
			self::bounce( 'busy' );
		}

		$slot = WPCPM_Mentor_Availability::find_slot( $mentor->ID, $start );

		if ( null === $slot ) {
			self::unlock( $mentor->ID );
			self::keep_topic( $form, $start, $typed );
			// The mentor may have added the day to their days away since the calendar was drawn: nobody booked it first.
			self::bounce( WPCPM_Mentor_Days_Away::falls_on( (int) $mentor->ID, $start ) ? 'away' : 'taken' );
		}

		// The per-student limit again, now that nothing else can be booking with this
		// mentor. Checked above too, but that read happened before the lock: two requests
		// from the same student could both see zero upcoming calls, and each would then
		// take the lock in turn and book a different slot, leaving them holding two
		// against a limit of one. The slot re-check above does not catch it, because the
		// two are not competing for the same slot.
		if ( '' !== self::why_not_bookable( $student_id, $mentor ) ) {
			self::unlock( $mentor->ID );
			self::bounce( 'blocked' );
		}

		$topic = isset( $_POST['topic'] ) ? sanitize_textarea_field( wp_unslash( $_POST['topic'] ) ) : '';
		$topic = trim( mb_substr( $topic, 0, self::MAX_TOPIC ) );

		$student = get_user_by( 'id', $student_id );
		$record  = self::student_record( $student_id );
		$row     = '' !== $record ? self::mentee_row( $mentor->ID, $record ) : null;
		$name    = ( null !== $row && ! empty( $row['name'] ) )
			? (string) $row['name']
			: ( $student instanceof WP_User ? $student->display_name : '' );

		// Written under the student's record's lock, taken inside the booking lock and let go
		// before the page is left (a redirect ends the request), the record read again there: a
		// record being erased, or erased, takes no call (`under_record()`).
		$post_id = self::under_record(
			$record,
			static function () use ( $topic, $name, $record, $slot, $mentor, $student_id ) {
				// The call is made with no topic and a title that names nobody, and the rows an erasure finds it by,
				// the student's record and account, are written next, each checked: a request stopped in between
				// leaves an empty post with nothing of a person, and a row refused is a call not saved, the post
				// deleted. Only then are the topic and the title written, then the rest.
				$post_id = wp_insert_post(
					array(
						'post_type'    => self::POST_TYPE,
						'post_status'  => 'private',
						'post_author'  => get_current_user_id(),
						'post_content' => '',
						'post_title'   => '',
					),
					true
				);

				if ( is_wp_error( $post_id ) ) {
					return $post_id;
				}

				if ( false === update_post_meta( $post_id, self::META_RECORD, $record ) ) {
					return self::unsaved( $post_id );
				}

				if ( false === update_post_meta( $post_id, self::META_STUDENT, (int) $student_id ) ) {
					return self::unsaved( $post_id );
				}

				// The topic and the name are written as slashed copies (`wp_slash()`): core unslashes
				// what it is handed and both were read unslashed, so a backslash would otherwise go.
				$words = wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $topic,
							'post_title'   => sprintf(
								/* translators: 1: student name, 2: call date and time. */
								__( 'Call with %1$s - %2$s', 'wpcredits-program-manager' ),
								'' !== $name ? $name : $record,
								wp_date( 'Y-m-d H:i', $slot['start'] )
							),
						)
					),
					true
				);

				if ( is_wp_error( $words ) || ! $words ) {
					return self::unsaved( $post_id );
				}

				update_post_meta( $post_id, self::META_START, (int) $slot['start'] );
				update_post_meta( $post_id, self::META_END, (int) $slot['end'] );
				update_post_meta( $post_id, self::META_MENTOR, (int) $mentor->ID );
				update_post_meta( $post_id, self::META_NAME, wp_slash( $name ) );
				update_post_meta( $post_id, self::META_ZONE, WPCPM_Mentor_Availability::viewer_timezone( $student_id )->getName() );

				return (int) $post_id;
			}
		);

		if ( is_wp_error( $post_id ) ) {
			$flag = self::refusal_flag( $post_id );

			self::unlock( $mentor->ID );

			if ( 'busy' === $flag ) {
				self::keep_topic( $form, $start, $typed );
			}

			self::bounce( $flag );
		}

		// Belt and braces over the lock. The lock reads through the object cache, which
		// on a persistent-cache site is not guaranteed to show another request's write
		// the instant it lands; this reads the table for real. If two bookings did land
		// on one slot, the later one loses and its owner is told to pick again.
		$clash = self::taken_starts( $mentor->ID, (int) $slot['start'], (int) $slot['start'] );

		if ( count( $clash ) > 1 ) {
			$winner = self::first_booking_at( $mentor->ID, (int) $slot['start'] );

			if ( $winner && (int) $winner !== (int) $post_id ) {
				wp_delete_post( $post_id, true );
				self::unlock( $mentor->ID );
				self::bounce( 'taken' );
			}
		}

		self::unlock( $mentor->ID );

		self::notify_booked( $post_id, $mentor, $student );

		self::bounce( 'booked' );
	}

	/**
	 * The oldest booking on an exact slot, which is the one that keeps it.
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @param int $start     UTC timestamp.
	 * @return int Post ID, or 0.
	 */
	private static function first_booking_at( $mentor_id, $start ) {
		$calls = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => 5,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => false,
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'   => self::META_MENTOR,
						'value' => (int) $mentor_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'   => self::META_START,
						'value' => (int) $start,
						'type'  => 'NUMERIC',
					),
				),
			)
		);

		return ! empty( $calls[0] ) ? (int) $calls[0] : 0;
	}

	/**
	 * Cancel a booking.
	 */
	public static function handle_cancel() {
		$call_id = isset( $_POST['call'] ) ? absint( wp_unslash( $_POST['call'] ) ) : 0;
		$call    = $call_id ? get_post( $call_id ) : null;

		if ( ! $call instanceof WP_Post || self::POST_TYPE !== $call->post_type ) {
			wp_die( esc_html__( 'That call does not exist.', 'wpcredits-program-manager' ), 404 );
		}

		// Who may cancel is asked before the nonce, as the tools' `verify()` does, so somebody
		// without the right is told so rather than shown the expired-link screen (the deep check of
		// 1.109.1, SESSIONS-14).
		if ( ! self::user_can_cancel( $call ) ) {
			wp_die( esc_html__( 'You cannot cancel that call.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_CANCEL . '_' . $call_id );

		$mentor_id = (int) get_post_meta( $call->ID, self::META_MENTOR, true );

		// On a day the mentor is away the slot is not offered again, and the answer does not say it is. Read before the
		// trash, which takes the call's meta with it where it is switched off.
		$cancelled = WPCPM_Mentor_Days_Away::falls_on( $mentor_id, (int) get_post_meta( $call->ID, self::META_START, true ) ) ? 'cancelled-away' : 'cancelled';

		// Under the mentor's booking lock, as a join and a leave are: who is on a session is read
		// here to decide who is told, and a join landing between that read and the trash put a
		// student on a canceled session with an invitation and no cancellation (the deep check of
		// 1.109.1, SESSIONS-5).
		if ( ! self::lock( $mentor_id ) ) {
			self::bounce( 'busy' );
		}

		// The call as the lock guards it, not the copy read before the lock was taken.
		self::forget_cached( $call->ID );

		$call = get_post( $call->ID );

		if ( ! $call instanceof WP_Post ) {
			self::unlock( $mentor_id );
			wp_die( esc_html__( 'That call does not exist.', 'wpcredits-program-manager' ), 404 );
		}

		// Already in the trash: a second press of Cancel, or another request's cancellation that
		// landed first. Nobody is written to again and no version is raised; it wrote to everybody a
		// second time before (the fix round of SESSIONS-5). A session is gone; a call is canceled.
		if ( 'trash' === $call->post_status ) {
			self::unlock( $mentor_id );
			self::bounce( self::capacity( $call->ID ) > 1 ? 'session-gone' : $cancelled );
		}

		update_post_meta( $call->ID, self::META_CANCELLED_BY, get_current_user_id() );

		// Trashed, not deleted: it leaves every query for live (`private`) rows at once, so
		// the slot is free again immediately, but the record of it survives.
		wp_trash_post( $call->ID );

		$facts = self::details( $call );

		// A session's cancellation raises its calendar version, so the file outranks every
		// invitation and move sent before it (SESSIONS-3). A one-to-one call is never moved or
		// joined, and keeps the default, a cancellation one above the booking.
		$revision = $facts['is_group'] ? WPCPM_Group_Sessions::next_revision( $call->ID ) : null;

		// Released before anybody is written to: every path from here redirects and ends the
		// request, and a lock left behind would close the mentor's calendar until it timed out.
		self::unlock( $mentor_id );

		self::notify_cancelled( $call, $facts, $revision );

		// A session is told in its own words, by the same test the trash guard above uses.
		self::bounce( self::capacity( $call->ID ) > 1 ? 'session-cancelled' : $cancelled );
	}

	/**
	 * Cancel a one-to-one call for a student who has moved to another mentor.
	 *
	 * The students sync calls this once the student's new pairing has settled, for each upcoming call
	 * with a mentor whose list no longer holds them (the owner's decisions of 13 November 2026). It
	 * follows `handle_cancel()` step for step, but nobody pressed anything: nothing is redirected and
	 * nothing is read from the request, and both people are written to, told the site canceled it
	 * and why. The call is in the trash (or, where the trash is switched off, deleted) before anybody
	 * is written to, so a run that is retried mails nobody twice.
	 *
	 * @param int $call_id Call post ID.
	 * @return string '' once it is canceled and both were written to; `gone` when it is not a live
	 *                one-to-one call, or the trash refused it; `started` when it is under way; `busy` when the mentor's
	 *                booking lock is held, for the next run to try again.
	 */
	public static function cancel_moved( $call_id ) {
		$call_id = (int) $call_id;
		$call    = $call_id ? get_post( $call_id ) : null;

		if ( ! $call instanceof WP_Post || self::POST_TYPE !== $call->post_type ) {
			return 'gone';
		}

		$mentor_id = (int) get_post_meta( $call->ID, self::META_MENTOR, true );

		if ( ! self::lock( $mentor_id ) ) {
			return 'busy';
		}

		// The call as the lock guards it, not the copy read before the lock was taken.
		self::forget_cached( $call->ID );

		$call = get_post( $call->ID );

		// In the trash already (another request's cancellation, or a run that was retried), or a
		// group session, which the sync takes the student off instead.
		if ( ! $call instanceof WP_Post || 'private' !== $call->post_status || self::capacity( $call->ID ) > 1 ) {
			self::unlock( $mentor_id );

			return 'gone';
		}

		// Under way: left alone, as a session under way is.
		if ( (int) get_post_meta( $call->ID, self::META_START, true ) <= time() ) {
			self::unlock( $mentor_id );

			return 'started';
		}

		// What the notice needs, read before the trash: where the trash is switched off
		// (`EMPTY_TRASH_DAYS` 0) `wp_trash_post()` deletes the call and its meta outright.
		$facts = self::details( $call );

		// Nobody canceled it: the site did.
		update_post_meta( $call->ID, self::META_CANCELLED_BY, 0 );

		wp_trash_post( $call->ID );

		// In the trash, or no longer there at all (deleted with the trash switched off): canceled
		// either way, so both people are told. Only a call still there and not in the trash was
		// refused (a `pre_trash_post` filter, a failed write): nobody is told it is canceled, its
		// mark is taken off again, and the next run tries again. Mailing anyway would mail both
		// people at every run.
		$status = get_post_status( $call->ID );

		if ( false !== $status && 'trash' !== $status ) {
			delete_post_meta( $call->ID, self::META_CANCELLED_BY );
			self::unlock( $mentor_id );

			return 'gone';
		}

		self::unlock( $mentor_id );

		self::notify_cancelled( $call, $facts, null, true );

		return '';
	}

	/**
	 * Store the viewer's display timezone.
	 */
	public static function handle_timezone() {
		// Before the nonce, as booking asks it (1.116.1, mirroring SURFACES-4).
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Log in first.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_ZONE );

		$zone = isset( $_POST['timezone'] ) ? sanitize_text_field( wp_unslash( $_POST['timezone'] ) ) : '';

		WPCPM_Mentor_Availability::set_timezone( get_current_user_id(), $zone );

		self::bounce( 'zone' );
	}

	/**
	 * What a refused booking keeps its topic under: the slot and the student's record, or their
	 * account where the site knows no record (1.123.58).
	 *
	 * @param int $start      The slot's start.
	 * @param int $student_id The student the booking is for.
	 * @return string
	 */
	private static function booking_form( $start, $student_id ) {
		$record = self::student_record( (int) $student_id );

		return 'booking:' . (int) $start . ':' . ( '' !== $record ? $record : 'user-' . (int) $student_id );
	}

	/**
	 * Keep a refused booking's topic, and which slot it was for, for the calendar's next draw.
	 *
	 * @param string $form  The booking's kept form.
	 * @param int    $start The slot's start.
	 * @param string $typed The topic as typed.
	 */
	private static function keep_topic( $form, $start, $typed ) {
		// Nothing to keep, or more than the store keeps, which is not kept cut.
		if ( '' === trim( (string) $typed ) || mb_strlen( (string) $typed ) > WPCPM_Flash::KEPT_MAX ) {
			return;
		}

		WPCPM_Flash::keep( $form, array( 'topic' => (string) $typed ) );
		WPCPM_Flash::set( 'booking-slot', (int) $start );
	}

	/**
	 * The topic a refused booking kept for this student, read once, or '' (1.123.58, CARD-04).
	 *
	 * For the calendar's topic box, which the next press sends with whichever slot it is.
	 *
	 * @param int $student_id The student the calendar books for.
	 * @return string
	 */
	public static function kept_topic( $student_id ) {
		$start = (int) WPCPM_Flash::take( 'booking-slot' );

		if ( $start <= 0 ) {
			return '';
		}

		$kept = WPCPM_Flash::kept( self::booking_form( $start, $student_id ) );

		return isset( $kept['values']['topic'] ) && is_scalar( $kept['values']['topic'] ) ? (string) $kept['values']['topic'] : '';
	}

	/**
	 * Back to whichever dashboard the viewer belongs on.
	 *
	 * Rebuilt here rather than taken from the request, so a form cannot be used to
	 * bounce anyone somewhere else.
	 *
	 * @param string $status Outcome flag.
	 * @param array  $args   The arguments its sentence takes, if any (1.108.0).
	 */
	private static function bounce( $status, array $args = array() ) {
		$student_page = WPCPM_Students_Dashboard::page_url();
		$mentor_page  = WPCPM_Mentors_Dashboard::page_url();

		// Where they came from is the only reliable answer to where they want to be. One
		// person can be a student, a mentor and a manager at once, so any rule based on
		// who they are gets somebody wrong - a manager booking on a student's behalf was
		// being returned to the mentor dashboard.
		//
		// The referer is only ever *matched against* the two pages already known here,
		// never redirected to, so a forged one can choose between two of our own pages
		// and nothing else.
		$referer = wp_get_referer();
		$page    = '';

		if ( $referer ) {
			$path = wp_parse_url( $referer, PHP_URL_PATH );

			foreach ( array( $student_page, $mentor_page ) as $candidate ) {
				if ( '' !== $candidate && $path && wp_parse_url( $candidate, PHP_URL_PATH ) === $path ) {
					$page = $candidate;
					break;
				}
			}
		}

		if ( '' === $page ) {
			$page = ( WPCPM_Students_Dashboard::card_gate( 'S10' ) && ! current_user_can( WPCPM_Roles::CAP_MANAGE ) )
				? $student_page
				: $mentor_page;
		}

		if ( '' === $page ) {
			$page = '' !== $student_page ? $student_page : home_url( '/' );
		}

		// The outcome goes in a flash, not the URL. In the URL it survived every reload -
		// "That call is canceled and the slot is free again" stayed on the page for good.
		WPCPM_Flash::set( 'call', array() === $args ? $status : array_merge( array( $status ), array_values( $args ) ) );

		// The arguments the redirect carries, which are not the message's: `$args` above is what
		// the sentence takes, and one name for both made this method read as if the flash's
		// arguments ended up in the URL (the final review of 1.108.0).
		$query  = array();
		$anchor = WPCPM_Call_Calendar::ANCHOR;
		$parts  = array();

		if ( $referer ) {
			wp_parse_str( (string) wp_parse_url( $referer, PHP_URL_QUERY ), $parts );
		}

		if ( '' !== $mentor_page && $page === $mentor_page ) {
			$query['wpcpm_view'] = WPCPM_Mentors_Dashboard::VIEW_CALLS;

			// A call canceled from the list under the mentor's days away: back to that list.
			if ( WPCPM_Mentors_Dashboard::VIEW_AVAILABILITY === ( $parts['wpcpm_view'] ?? '' ) ) {
				$query['wpcpm_view'] = WPCPM_Mentors_Dashboard::VIEW_AVAILABILITY;
				$anchor              = WPCPM_Mentor_Days_Away::ANCHOR;
			}
		} elseif ( '' !== $student_page && $page === $student_page ) {
			$query['wpcpm_view'] = WPCPM_Students_Dashboard::VIEW_MENTOR;
		}

		// Keep a manager on whichever person they were inspecting, rather than bouncing
		// them to their own page after every action. Taken from the referer so all three
		// forms get it without each carrying hidden fields.
		//
		// Safe to echo back even though a referer is forgeable: both arguments are
		// re-validated against `WPCPM_Roles::CAP_MANAGE` by the page that reads them, so
		// this cannot grant a view the viewer does not already have - and it is only read
		// for somebody who has that capability in the first place.
		if ( $referer && current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {

			foreach ( array( 'wpcpm_mentor', 'wpcpm_student_view' ) as $keep ) {
				if ( ! empty( $parts[ $keep ] ) ) {
					$query[ $keep ] = absint( $parts[ $keep ] );
				}
			}
		}

		// `WPCPM_Call_Calendar::ANCHOR` above, not `self::` - the anchor belongs to the section the
		// calendar renders, and this class has no constant of that name. `self::` here was a
		// fatal on every booking, cancellation and timezone change from 1.13.1 until 1.17.1.
		wp_safe_redirect( add_query_arg( $query, $page ) . '#' . $anchor );
		exit;
	}

	/**
	 * Take the booking lock, for another module.
	 *
	 * Group sessions compete for the same lock as one-to-one bookings, deliberately: two students
	 * racing for the last place in a session is the same race as two racing for one slot.
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @return bool Whether the lock was taken.
	 */
	public static function lock_for( $mentor_id ) {
		return self::lock( $mentor_id );
	}

	/**
	 * Release the booking lock, for another module.
	 *
	 * @param int $mentor_id Mentor user ID.
	 */
	public static function unlock_for( $mentor_id ) {
		self::unlock( $mentor_id );
	}

	/**
	 * Drop this request's copy of a call, so the next read of it comes from the table.
	 *
	 * WordPress keeps every post and every meta row it has read for the rest of the request, so a
	 * read made after the booking lock is taken is answered from the copy made before it: a status
	 * or an attendee list checked under the lock would be the one from before it, and a cancellation
	 * or a join another request made in between would not be seen. Called right after the lock is
	 * taken, before anything under it is read (the deep check of 1.109.1, SESSIONS-5 and SESSIONS-9).
	 *
	 * @param int $call_id Call post ID.
	 */
	public static function forget_cached( $call_id ) {
		wp_cache_delete( (int) $call_id, 'posts' );
		wp_cache_delete( (int) $call_id, 'post_meta' );
	}

	/**
	 * Redirect with an outcome message, for another module.
	 *
	 * @param string $status Outcome flag.
	 * @param array  $args   The arguments its sentence takes, if any (1.108.0).
	 */
	public static function bounce_to( $status, array $args = array() ) {
		self::bounce( $status, $args );
	}

	/**
	 * Tell both sides somebody joined a group session.
	 *
	 * The same mail a one-to-one booking sends, and that is right rather than lazy: joining a
	 * session *is* booking a call, the student needs the same calendar invite, and the mentor needs
	 * to know somebody is coming. Each student's invite names only them and the mentor, which also
	 * keeps one student's address off another's calendar entry.
	 *
	 * @param int          $call_id  Session post ID.
	 * @param WP_User      $mentor   The mentor.
	 * @param WP_User|null $student  Who joined.
	 * @param int|null     $revision The session's calendar version, raised by the join
	 *                               (SESSIONS-3); null sends the first version.
	 */
	public static function notify_joined( $call_id, WP_User $mentor, $student, $revision = null ) {
		self::notify_booked( $call_id, $mentor, $student, $revision );
	}

	/**
	 * Tell everybody on a session that it has moved, and move it in their calendars.
	 *
	 * Sent only when the time changed, and to the students; to the mentor as well when somebody
	 * else moved it. An Administrator may move a mentor's session, and the mentor, who holds the
	 * session in their calendar from the joins, kept the old time and could turn up at it (the deep
	 * check of 1.109.1, SESSIONS-11). The invitation carries the session's revision as its
	 * `SEQUENCE`, which is what makes a calendar treat it as a move of the entry it already holds
	 * rather than as a second entry: without it a student ends up with the old time and the new one
	 * side by side and no way to tell which is real.
	 *
	 * The old time is named in the message, because "your session has moved" on its own leaves
	 * somebody who has three of them wondering which. The words are the template registry's
	 * (`session-moved-student`, `session-moved-mentor`); the invitation stays here.
	 *
	 * @param int $call_id   Session post ID.
	 * @param int $was_start The start it had before, as a timestamp.
	 * @param int $revision  How many times it has been changed.
	 */
	public static function notify_session_moved( $call_id, $was_start, $revision ) {
		$call = get_post( (int) $call_id );

		if ( ! $call instanceof WP_Post || ! self::mail_enabled( $call ) ) {
			return;
		}

		$facts    = self::details( $call );
		$mentor   = get_user_by( 'id', $facts['mentor_id'] );
		$actor    = get_current_user_id();
		$was_end  = (int) $was_start + ( (int) $facts['end'] - (int) $facts['start'] );
		$revision = (int) $revision;

		foreach ( self::attendees( $call->ID ) as $student_id ) {
			$student = get_user_by( 'id', (int) $student_id );

			// The person who moved it already knows. Everybody else is finding out.
			if ( ! $student instanceof WP_User || (int) $student->ID === (int) $actor ) {
				continue;
			}

			WPCPM_Mail::send(
				$student,
				'session-moved-student',
				function ( $recipient ) use ( $facts, $mentor, $student, $was_start, $was_end, $revision ) {
					$invite = self::calendar( $facts, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, $recipient, $revision );

					return self::mail_of(
						'session-moved-student',
						self::moved_values( $facts, $recipient, false, $mentor, $was_start, $was_end ),
						array(
							'headers'     => WPCPM_Mail::reply_to( $mentor ),
							'attachments' => $invite,
							'cleanup'     => $invite,
						)
					);
				}
			);
		}

		if ( ! $mentor instanceof WP_User || (int) $mentor->ID === (int) $actor ) {
			return;
		}

		// The mentor's copy names the first student, as the mentor's copy of a cancellation does:
		// somebody the mentor already knows, and each student's own file names that student alone.
		$first = get_user_by( 'id', (int) $facts['student_id'] );

		WPCPM_Mail::send(
			$mentor,
			'session-moved-mentor',
			function ( $recipient ) use ( $facts, $mentor, $first, $was_start, $was_end, $revision ) {
				$invite = self::calendar( $facts, WPCPM_ICS::METHOD_REQUEST, $mentor, $first instanceof WP_User ? $first : null, $recipient, $revision );

				return self::mail_of(
					'session-moved-mentor',
					self::moved_values( $facts, $recipient, true, $mentor, $was_start, $was_end ),
					array(
						'attachments' => $invite,
						'cleanup'     => $invite,
					)
				);
			}
		);
	}

	/**
	 * Who gets an email when a student leaves a session or is taken off it, for the line above the button: `notify_left()`
	 * writes to that student and to nobody else, so the line says that the mentor is not told.
	 *
	 * @param WP_Post $call    Session post.
	 * @param bool    $by_them Whether the student reads it, over their own button; else the Administrator who takes them off.
	 * @return string One sentence.
	 */
	public static function leave_line( WP_Post $call, bool $by_them = true ): string {
		if ( ! $by_them ) {
			return self::mail_enabled( $call )
				? __( 'Only the student gets an email when you take them off.', 'wpcredits-program-manager' )
				: __( 'Nobody gets an email when you take them off.', 'wpcredits-program-manager' );
		}

		return self::mail_enabled( $call )
			? __( 'Only you get an email when you leave.', 'wpcredits-program-manager' )
			: __( 'Nobody gets an email when you leave.', 'wpcredits-program-manager' );
	}

	/**
	 * Tell one student their place on a session is released.
	 *
	 * Only them: the session goes ahead for everybody else, so telling the rest that somebody left
	 * would be noise - and telling them *who* left would be worse. A student the students sync took
	 * off, their pairing having settled on a new mentor, is told that rather than that they left
	 * (SESSIONS-7): two templates, `session-released` and `session-left`.
	 *
	 * @param int      $call_id    Session post ID.
	 * @param int      $student_id Who left.
	 * @param int|null $revision   The session's calendar version, raised by the leave (SESSIONS-3);
	 *                             null keeps a cancellation's default.
	 * @param bool     $repaired   Whether the students sync took them off for a new mentor.
	 */
	public static function notify_left( $call_id, $student_id, $revision = null, $repaired = false ) {
		$call = get_post( (int) $call_id );

		if ( ! $call instanceof WP_Post || ! self::mail_enabled( $call ) ) {
			return;
		}

		$student = get_user_by( 'id', (int) $student_id );

		if ( ! $student instanceof WP_User ) {
			return;
		}

		$facts  = self::details( $call );
		$mentor = get_user_by( 'id', $facts['mentor_id'] );
		$id     = $repaired ? 'session-released' : 'session-left';

		WPCPM_Mail::send(
			$student,
			$id,
			function ( $recipient ) use ( $id, $facts, $mentor, $student, $revision ) {
				// `METHOD:CANCEL` with the same UID as the invitation, so the entry disappears
				// from their calendar rather than sitting there for a session they left.
				$invite = self::calendar( $facts, WPCPM_ICS::METHOD_CANCEL, $mentor, $student, $recipient, $revision );

				return self::mail_of(
					$id,
					array( 'mentor_name' => $mentor instanceof WP_User ? $mentor->display_name : '' ) + self::call_values( $facts, $recipient, false ),
					array(
						// A reply goes to the mentor, as every other message about the session does
						// (SESSIONS-12: this one had nobody to reply to).
						'headers'     => WPCPM_Mail::reply_to( $mentor ),
						'attachments' => $invite,
						'cleanup'     => $invite,
					)
				);
			}
		);
	}

	/**
	 * The message for an outcome flag, or an empty array.
	 *
	 * A flag whose sentence has a placeholder takes its arguments from the flash, so a refusal
	 * can name the date it refused and a series join can say how many it took (1.108.0).
	 *
	 * @param string $status Outcome flag.
	 * @param array  $args   The arguments the sentence's placeholders take, if any.
	 * @return array{0:string,1:string}|array
	 */
	public static function message( $status, array $args = array() ) {
		$messages = array(
			'booked'              => array( 'success', __( 'Your call is booked. It is in the list above, and your mentor can see it too.', 'wpcredits-program-manager' ) ),
			'cancelled'           => array( 'success', __( 'That call is canceled and the slot is free again.', 'wpcredits-program-manager' ) ),
			'cancelled-away'      => array( 'success', __( 'That call is canceled.', 'wpcredits-program-manager' ) ),
			'zone'                => array( 'success', __( 'Times are now shown in your timezone.', 'wpcredits-program-manager' ) ),
			'taken'               => array( 'error', __( 'Somebody booked that slot first. Pick another one.', 'wpcredits-program-manager' ) ),
			'away'                => array( 'error', __( 'The mentor is away at that time. Pick another one.', 'wpcredits-program-manager' ) ),
			'busy'                => array( 'error', __( 'Another booking was going through at the same moment. Try again.', 'wpcredits-program-manager' ) ),
			// A record an erasure has marked: the store's own words for it.
			'erasing'             => array( 'error', __( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'wpcredits-program-manager' ) ),
			'blocked'             => array( 'error', __( 'That call could not be booked. The calendar below says why.', 'wpcredits-program-manager' ) ),
			'no-mentor'           => array( 'error', __( 'No mentor is linked to your account yet, so there is nobody to book with.', 'wpcredits-program-manager' ) ),
			'error'               => array( 'error', __( 'That call could not be saved.', 'wpcredits-program-manager' ) ),

			// Group sessions.
			'session-created'     => array( 'success', __( 'Your group session is created. Your students can see it and join. The site does not email your students. Tell them.', 'wpcredits-program-manager' ) ),
			'session-joined'      => array( 'success', __( 'You are on the session. It is in your list above, and there is an invitation in your email.', 'wpcredits-program-manager' ) ),
			'session-left'        => array( 'success', __( 'You have left that session, and your place is free for somebody else.', 'wpcredits-program-manager' ) ),
			// A session's Cancel in the session's words: "the slot is free again" is a one-to-one
			// call's, and the session's mail no longer says it either (the fix round 2 of SESSIONS-5).
			'session-cancelled'   => array( 'success', __( 'That session is canceled, and everybody who was on it has been emailed.', 'wpcredits-program-manager' ) ),
			'session-full'        => array( 'error', __( 'That session filled up while you were reading it.', 'wpcredits-program-manager' ) ),
			'session-gone'        => array( 'error', __( 'That session is no longer open.', 'wpcredits-program-manager' ) ),
			'session-not-yours'   => array( 'error', __( 'That session belongs to a different mentor.', 'wpcredits-program-manager' ) ),
			'session-already'     => array( 'error', __( 'You are already on that session.', 'wpcredits-program-manager' ) ),
			'session-when'        => array( 'error', __( 'A session needs a date and a start time.', 'wpcredits-program-manager' ) ),
			'session-length'      => array( 'error', __( 'That session length is not a number of minutes this can use.', 'wpcredits-program-manager' ) ),
			'session-capacity'    => array( 'error', __( 'A group session holds between 2 and 50 students.', 'wpcredits-program-manager' ) ),
			'session-past'        => array( 'error', __( 'That start time has already passed.', 'wpcredits-program-manager' ) ),
			'session-clash'       => array( 'error', __( 'Something else of yours overlaps that time.', 'wpcredits-program-manager' ) ),
			'session-updated'     => array( 'success', __( 'Your group session is updated. If the time changed, everybody on it has been emailed a new invitation.', 'wpcredits-program-manager' ) ),
			'session-shrink'      => array( 'error', __( 'That is fewer places than there are students already on the session. Remove somebody first, or keep the places.', 'wpcredits-program-manager' ) ),
			'session-noted'       => array( 'success', __( 'Your note is saved, and it is on every card of everybody who was there.', 'wpcredits-program-manager' ) ),
			'session-note-failed' => array( 'error', __( 'That note could not be saved.', 'wpcredits-program-manager' ) ),
			// The refusal's own words, which the one flash above used to hide (SESSIONS-7).
			'session-note-denied' => array( 'error', __( 'You cannot add notes for everybody on that session.', 'wpcredits-program-manager' ) ),

			// A series of sessions (1.108.0).
			/* translators: %d: how many sessions were planned. */
			'series-planned'      => array( 'success', __( 'Your %d sessions are planned. Your students can see the series and join it. The site does not email your students. Tell them.', 'wpcredits-program-manager' ) ),
			/* translators: %s: a date. */
			'series-past'         => array( 'error', __( 'One of the dates has passed: %s.', 'wpcredits-program-manager' ) ),
			/* translators: %s: a date. */
			'series-twice'        => array( 'error', __( 'One of the dates is given twice: %s.', 'wpcredits-program-manager' ) ),
			/* translators: %s: a date. */
			'series-clash'        => array( 'error', __( 'Something else of yours overlaps that time on %s.', 'wpcredits-program-manager' ) ),
			/* translators: %d: how many sessions a series holds at most. */
			'series-many'         => array( 'error', __( 'A series holds %d sessions at most; plan the rest in a second go.', 'wpcredits-program-manager' ) ),
			/* translators: %s: what the box held. */
			'series-date'         => array( 'error', __( 'One of the boxes holds something that is not a date: %s.', 'wpcredits-program-manager' ) ),
			/* translators: %d: how many sessions a series holds at most. */
			'series-count'        => array( 'error', __( 'Say how many sessions the repeat should make, from 2 to %d.', 'wpcredits-program-manager' ) ),
			/* translators: %d: how many sessions the student is on. */
			'series-joined'       => array( 'success', __( 'You are on all %d sessions. They are in your list above, and one email holds the ones you joined just now for your calendar.', 'wpcredits-program-manager' ) ),
			/* translators: 1: sessions the student is on, 2: sessions in the series, 3: sessions that were full. */
			'series-joined-some'  => array( 'success', __( 'You are on %1$d of the %2$d sessions; %3$d had no place left.', 'wpcredits-program-manager' ) ),
			'series-nothing'      => array( 'error', __( 'There was nothing to join: you are on every session of the series that has a place.', 'wpcredits-program-manager' ) ),

			// An hour the clocks jump over, alone and in a series. Kept beside the series flags
			// because they are the pair a repeat rule can walk into (the final review of 1.109.0).
			'session-gap'         => array( 'error', __( 'That start time does not exist on that date: the clocks jump over it.', 'wpcredits-program-manager' ) ),
			/* translators: %s: a date. */
			'series-when'         => array( 'error', __( 'One of the dates has no such time on it, since the clocks jump over it: %s.', 'wpcredits-program-manager' ) ),
		);

		if ( ! isset( $messages[ $status ] ) ) {
			return array();
		}

		$message = $messages[ $status ];

		if ( array() !== $args && false !== strpos( $message[1], '%' ) ) {
			// The arguments the sentence takes: a numbered placeholder its number, any other the
			// next in turn, `%%` none. Fewer are never handed to `vsprintf()`, which on PHP 7.4
			// writes a warning before it answers false.
			preg_match_all( '/%(?:%|(?:(\d+)\$)?(?:[-+ 0]|\'.)*\d*(?:\.\d+)?[bcdeEfFgGhHosuxX])/', $message[1], $places );
			$takes = 0;
			$turn  = 0;

			foreach ( $places[0] as $i => $place ) {
				if ( '%%' !== $place ) {
					$takes = max( $takes, '' !== $places[1][ $i ] ? (int) $places[1][ $i ] : ++$turn );
				}
			}

			try {
				$filled = count( $args ) < $takes ? false : vsprintf( $message[1], array_values( $args ) );
			} catch ( Error $e ) {
				// A flash is user meta, so one holding fewer arguments than its sentence takes is
				// malformed rather than impossible - and on PHP 8 that is fatal where 7.4 only
				// warned and answered false: `vsprintf()` throws `ValueError`, its `sprintf()`
				// cousin `ArgumentCountError`, and both are `Error`. A dashboard render must not
				// die on one (the final review of 1.108.0); the sentence goes out unfilled.
				$filled = false;
			}

			$message[1] = false === $filled ? $message[1] : $filled;
		}

		// A session planned or moved onto a day the mentor is away: how many of them, and who pressed, come after the
		// arguments of the sentence itself (`WPCPM_Mentor_Days_Away::planned_args()`).
		if ( in_array( $status, array( 'session-created', 'session-updated', 'series-planned' ), true ) ) {
			$series = 'series-planned' === $status;
			$away   = array_slice( array_values( $args ), $series ? 1 : 0 );

			if ( isset( $away[0] ) && (int) $away[0] > 0 ) {
				$message[1] .= ' ' . WPCPM_Mentor_Days_Away::planned_words( (int) $away[0], isset( $away[1] ) && 'own' === $away[1], $series );
			}
		}

		return $message;
	}

	/**
	 * The arguments the outcome flag on the current request carries, if any (1.108.0).
	 *
	 * The flash holds either the flag alone or the flag followed by its arguments; `take()`
	 * memoizes per request, so reading it here after `status()` read it is the same read.
	 *
	 * @return string[]
	 */
	public static function args() {
		$taken = WPCPM_Flash::take( 'call' );

		if ( ! is_array( $taken ) ) {
			return array();
		}

		return array_map( 'sanitize_text_field', array_map( 'strval', array_slice( array_values( $taken ), 1 ) ) );
	}

	/**
	 * The outcome flag on the current request, if any.
	 *
	 * @return string
	 */
	public static function status() {
		$taken = WPCPM_Flash::take( 'call' );

		if ( is_array( $taken ) ) {
			$taken = reset( $taken );
		}

		return sanitize_key( (string) $taken );
	}

	/*
	 * Mail
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether mail about this call should go out at all.
	 *
	 * @param WP_Post $call Call post.
	 * @return bool
	 */
	private static function mail_enabled( WP_Post $call ) {
		/**
		 * Filter whether call mail is sent.
		 *
		 * Covers bookings, cancellations and reminders alike.
		 *
		 * @param bool    $send Whether to send.
		 * @param WP_Post $call Call post.
		 */
		return (bool) apply_filters( 'wpcpm_send_call_mail', true, $call );
	}

	/**
	 * Tell both people a call was booked.
	 *
	 * Plain mail, deliberately: a call nobody is told about is a call nobody attends, and
	 * neither party is necessarily going to revisit the dashboard.
	 *
	 * Each copy is a template of its own (`WPCPM_Mail_Templates`, the Mentor calls area): a call's
	 * and a session's say different words, and the mentor's copy says where to meet while the
	 * mentor has a meeting link and that they have none otherwise, so the mentor's is chosen by the
	 * link as well.
	 *
	 * @param int          $call_id  Call post ID.
	 * @param WP_User      $mentor   Mentor.
	 * @param WP_User|null $student  Student.
	 * @param int|null     $revision A session's calendar version (SESSIONS-3); null for a
	 *                               one-to-one booking, which is sent once.
	 */
	private static function notify_booked( $call_id, WP_User $mentor, $student, $revision = null ) {
		$call = get_post( $call_id );

		if ( ! $call instanceof WP_Post || ! self::mail_enabled( $call ) ) {
			return;
		}

		$facts   = self::details( $call );
		$session = ! empty( $facts['is_group'] );
		$linked  = '' !== WPCPM_Mentor_Availability::meeting_place( (int) $facts['mentor_id'] );

		if ( $session ) {
			$to_mentor  = $linked ? 'session-joined-mentor' : 'session-joined-mentor-no-link';
			$to_student = 'session-joined-student';
		} else {
			$to_mentor  = $linked ? 'call-booked-mentor' : 'call-booked-mentor-no-link';
			$to_student = 'call-booked-student';
		}

		WPCPM_Mail::send(
			$mentor,
			$to_mentor,
			function ( $recipient ) use ( $to_mentor, $facts, $mentor, $student, $revision, $session ) {
				$invite = self::calendar( $facts, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, $recipient, $revision );
				$name   = '' !== $facts['name'] ? $facts['name'] : __( 'your student', 'wpcredits-program-manager' );

				// A session carries no student's name of its own, so its joiner is named from their
				// account: "your student booked a call" told the mentor nothing about who was coming
				// (the deep check of 1.109.1, SESSIONS-12).
				if ( $session && $student instanceof WP_User ) {
					$name = $student->display_name;
				}

				return self::mail_of(
					$to_mentor,
					array( 'student_name' => $name ) + self::with_their_name( self::call_values( $facts, $recipient, true ), $name ),
					array(
						'headers'     => WPCPM_Mail::reply_to( $student ),
						'attachments' => $invite,
						'cleanup'     => $invite,
					)
				);
			}
		);

		if ( ! $student instanceof WP_User ) {
			return;
		}

		WPCPM_Mail::send(
			$student,
			$to_student,
			function ( $recipient ) use ( $to_student, $facts, $mentor, $student, $revision ) {
				$invite = self::calendar( $facts, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, $recipient, $revision );

				return self::mail_of(
					$to_student,
					array( 'mentor_name' => $mentor->display_name ) + self::with_their_name( self::call_values( $facts, $recipient, false ), $mentor->display_name ),
					array(
						'headers'     => WPCPM_Mail::reply_to( $mentor ),
						'attachments' => $invite,
						'cleanup'     => $invite,
					)
				);
			}
		);
	}

	/**
	 * Tell both people a student joined a series: one message each, with one calendar file holding
	 * every session the student was put on (the design's section 6, 1.108.0). The mentor's copy is
	 * chosen by the mentor's meeting link, as a single booking's is.
	 *
	 * @param int[]        $call_ids  The sessions the student was put on, soonest first.
	 * @param WP_User      $mentor    Mentor.
	 * @param WP_User|null $student   Student.
	 * @param int[]        $revisions Each session's calendar version, raised by the join, keyed by
	 *                                its post ID (SESSIONS-3); a session missing here is sent its
	 *                                first version.
	 */
	public static function notify_joined_series( array $call_ids, WP_User $mentor, $student, array $revisions = array() ) {
		$facts_list = array();

		foreach ( $call_ids as $call_id ) {
			$call = get_post( (int) $call_id );

			if ( $call instanceof WP_Post && self::mail_enabled( $call ) ) {
				$facts = self::details( $call );

				// Carried per event: each session of the file has a version of its own.
				$facts['sequence'] = isset( $revisions[ (int) $call_id ] ) ? (int) $revisions[ (int) $call_id ] : null;
				$facts_list[]      = $facts;
			}
		}

		if ( array() === $facts_list || ! $student instanceof WP_User ) {
			return;
		}

		$first     = reset( $facts_list );
		$to_mentor = '' !== WPCPM_Mentor_Availability::meeting_place( (int) $first['mentor_id'] ) ? 'series-joined-mentor' : 'series-joined-mentor-no-link';

		WPCPM_Mail::send(
			$mentor,
			$to_mentor,
			function ( $recipient ) use ( $to_mentor, $facts_list, $mentor, $student ) {
				$invite = self::calendar_many( $facts_list, $mentor, $student, $recipient );

				return self::mail_of(
					$to_mentor,
					array( 'student_name' => $student->display_name ) + self::series_values( $facts_list, $recipient, true ),
					array(
						'headers'     => WPCPM_Mail::reply_to( $student ),
						'attachments' => $invite,
						'cleanup'     => $invite,
					)
				);
			}
		);

		WPCPM_Mail::send(
			$student,
			'series-joined-student',
			function ( $recipient ) use ( $facts_list, $mentor, $student ) {
				$invite = self::calendar_many( $facts_list, $mentor, $student, $recipient );

				return self::mail_of(
					'series-joined-student',
					array( 'mentor_name' => $mentor->display_name ) + self::series_values( $facts_list, $recipient, false ),
					array(
						'headers'     => WPCPM_Mail::reply_to( $mentor ),
						'attachments' => $invite,
						'cleanup'     => $invite,
					)
				);
			}
		);
	}

	/**
	 * Everybody a message about this call should go to: the mentor, then every attendee.
	 *
	 * One list, so a cancellation and a reminder can never disagree about who is on a session -
	 * exactly the kind of split that leaves one student turning up to a call the others were told
	 * was off.
	 *
	 * @param array $facts From `details()`.
	 * @return WP_User[]
	 */
	private static function recipients( array $facts ) {
		$people = array();
		$mentor = get_user_by( 'id', $facts['mentor_id'] );

		if ( $mentor instanceof WP_User ) {
			$people[] = $mentor;
		}

		foreach ( $facts['attendees'] as $student_id ) {
			$student = get_user_by( 'id', $student_id );

			if ( $student instanceof WP_User ) {
				$people[] = $student;
			}
		}

		return $people;
	}

	/**
	 * Who gets an email when the reader cancels a call, for the line above its button: the people
	 * `notify_cancelled()` writes to, read from the same list. A session nobody joined yet says
	 * the same as one with students on it, since somebody may join while the page is open.
	 *
	 * @param WP_Post $call  Call post.
	 * @param array   $facts From `details()`.
	 * @return string One sentence.
	 */
	public static function cancel_line( WP_Post $call, array $facts ): string {
		$mailed  = self::mail_enabled( $call );
		$mentor  = false;
		$student = $mailed && ! empty( $facts['is_group'] );

		foreach ( $mailed ? self::recipients( $facts ) : array() as $person ) {
			if ( get_current_user_id() === (int) $person->ID ) {
				continue;
			}

			if ( (int) $person->ID === (int) $facts['mentor_id'] ) {
				$mentor = true;
			} else {
				$student = true;
			}
		}

		if ( $student && ! empty( $facts['is_group'] ) ) {
			return $mentor
				? __( 'The mentor and everybody who joined get an email when you cancel.', 'wpcredits-program-manager' )
				: __( 'Everybody who joined gets an email when you cancel.', 'wpcredits-program-manager' );
		}

		if ( $student ) {
			return $mentor
				? __( 'The mentor and the student get an email when you cancel.', 'wpcredits-program-manager' )
				: __( 'The student gets an email when you cancel.', 'wpcredits-program-manager' );
		}

		return $mentor
			? __( 'The mentor gets an email when you cancel.', 'wpcredits-program-manager' )
			: __( 'Nobody gets an email when you cancel.', 'wpcredits-program-manager' );
	}

	/**
	 * Tell everybody else a call was canceled.
	 *
	 * A session's cancellation says the same words to its mentor and to every student on it
	 * (`session-cancelled`); a one-to-one call's tells the mentor that the slot is free again and open
	 * for booking, and the student that they can book another time on their Student Report Card
	 * (`call-cancelled-mentor`, `call-cancelled-student`). Nobody can book a slot on a day the mentor is
	 * away, so for a call on such a day the mentor's says nothing about it (`call-cancelled-mentor-away`).
	 *
	 * @param WP_Post  $call     Call post.
	 * @param array    $facts    Its facts, read under the booking lock as it was trashed, so the
	 *                           people told are the people who were on it (SESSIONS-5).
	 * @param int|null $revision A session's calendar version, raised by the cancellation
	 *                           (SESSIONS-3); null keeps a cancellation's default.
	 * @param bool     $moved    Whether the students sync canceled it, the student having moved to
	 *                           another mentor: both people are written to, whoever is signed in,
	 *                           and told the site did it and why.
	 */
	private static function notify_cancelled( WP_Post $call, array $facts, $revision = null, $moved = false ) {
		if ( ! self::mail_enabled( $call ) ) {
			return;
		}

		$actor   = $moved ? 0 : get_current_user_id();
		$mentor  = get_user_by( 'id', $facts['mentor_id'] );
		$student = get_user_by( 'id', $facts['student_id'] );

		// Who to name as having canceled: the mentor or the student by name. An Administrator acting
		// on somebody's behalf is named by their role rather than personally (null here, worded in
		// each recipient's language below): to a student, an Administrator they have never heard of
		// reads as a stranger calling their call off.
		$by = null;

		if ( $actor && ( $actor === (int) $facts['mentor_id'] || $actor === (int) $facts['student_id'] ) ) {
			$by = (string) wp_get_current_user()->display_name;
		}

		foreach ( self::recipients( $facts ) as $person ) {
			// The person who pressed cancel knows; everybody else needs telling.
			if ( (int) $person->ID === $actor ) {
				continue;
			}

			$to_mentor = (int) $person->ID === (int) $facts['mentor_id'];
			$session   = ! empty( $facts['is_group'] );
			// The mentor's copy of a session's cancellation has no one student to reply to: the first
			// to join is one of several (the fix round of SESSIONS-12, as for the reminder).
			$other = $to_mentor ? ( $session ? null : $student ) : $mentor;
			// On a group session each student's file names that student alone, as the move notice
			// does: the first attendee's name and address went to every other student otherwise
			// (the deep check of 1.109.1, SESSIONS-2; 1.109.2). The mentor's copy keeps the first
			// attendee, whom the mentor already knows.
			$named = ( ! $to_mentor && $session ) ? $person : $student;

			if ( $session ) {
				$id = 'session-cancelled';
			} elseif ( $to_mentor ) {
				$id = WPCPM_Mentor_Days_Away::falls_on( (int) $facts['mentor_id'], (int) $facts['start'] ) ? 'call-cancelled-mentor-away' : 'call-cancelled-mentor';
			} else {
				$id = 'call-cancelled-student';
			}

			WPCPM_Mail::send(
				$person,
				$id,
				function ( $recipient ) use ( $id, $facts, $by, $to_mentor, $mentor, $named, $other, $revision, $moved ) {
					$invite = self::calendar( $facts, WPCPM_ICS::METHOD_CANCEL, $mentor, $named, $recipient, $revision );

					if ( $moved ) {
						$canceled_by = $to_mentor
							/* translators: Completes the sentence "The call on %1$s was canceled by %2$s." in the mentor's email. */
							? __( 'the site, because this student now has another mentor', 'wpcredits-program-manager' )
							/* translators: Completes the sentence "The call on %1$s was canceled by %2$s." in the student's email. */
							: __( 'the site, because you now have another mentor', 'wpcredits-program-manager' );
					} else {
						$canceled_by = null === $by ? __( 'an Administrator', 'wpcredits-program-manager' ) : $by;
					}

					return self::mail_of(
						$id,
						array( 'canceled_by' => $canceled_by ) + self::call_values( $facts, $recipient, $to_mentor ),
						array(
							'headers'     => WPCPM_Mail::reply_to( $other ),
							'attachments' => $invite,
							'cleanup'     => $invite,
						)
					);
				},
				$to_mentor ? WPCPM_Mail_Catalog::TYPE_MENTOR : WPCPM_Mail_Catalog::TYPE_STUDENT
			);
		}
	}

	/**
	 * Remind both people about calls that are nearly here.
	 *
	 * Runs hourly. A call booked four weeks out is a call somebody forgets, and the booking
	 * confirmation was read a month ago.
	 */
	public static function send_reminders() {
		/**
		 * Filter how many hours before a call the reminder goes out.
		 *
		 * Zero or less turns reminders off.
		 *
		 * @param int $hours Lead time in hours.
		 */
		$lead = (int) apply_filters( 'wpcpm_call_reminder_lead', self::REMINDER_LEAD );

		if ( $lead <= 0 ) {
			return;
		}

		$now   = time();
		$until = $now + ( $lead * HOUR_IN_SECONDS );

		$calls = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => 100,
				'orderby'          => 'meta_value_num',
				'meta_key'         => self::META_START,
				'order'            => 'ASC',
				'suppress_filters' => false,
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'     => self::META_START,
						'value'   => array( $now, $until ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => self::META_REMINDED,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $calls as $call ) {
			// The list is read once and the sends after it run for as long as the mail host takes,
			// so a call canceled in the meantime is still in it: each one is read again, from the
			// table rather than from this request's copy, and passed over once it is no longer live
			// (the deep check of 1.109.1, SESSIONS-5).
			self::forget_cached( $call->ID );

			$live = get_post( $call->ID );

			if ( ! $live instanceof WP_Post || 'private' !== $live->post_status ) {
				continue;
			}

			// The start is read again too: a call moved out of the window since the list was read
			// is reminded before its new time, and reminded now and marked it lost that reminder
			// (the fix round of SESSIONS-10).
			$starts = (int) get_post_meta( $live->ID, self::META_START, true );

			if ( $starts < $now || $starts > $until ) {
				continue;
			}

			// Stamped before sending, not after. A send that dies halfway leaves the call
			// unmarked otherwise, and the next hourly run mails whoever already got one.
			update_post_meta( $live->ID, self::META_REMINDED, time() );

			self::notify_reminder( $live, $lead );
		}
	}

	/**
	 * Send one call's reminder to both parties.
	 *
	 * A one-to-one call's reminder is the mentor's and the student's own template; a group session's
	 * says the same words to everybody on it, the mentor told how many are coming where a student is
	 * told the mentor's name (`session-reminder`).
	 *
	 * @param WP_Post $call Call post.
	 * @param int     $lead Reminder lead time in hours.
	 */
	private static function notify_reminder( WP_Post $call, $lead ) {
		if ( ! self::mail_enabled( $call ) ) {
			return;
		}

		$facts = self::details( $call );

		// Booked inside the reminder window: the confirmation *is* the reminder, and a second
		// message minutes after the first says nothing new.
		if ( (int) $facts['booked'] > (int) $facts['start'] - ( $lead * HOUR_IN_SECONDS ) ) {
			return;
		}

		$mentor  = get_user_by( 'id', $facts['mentor_id'] );
		$student = get_user_by( 'id', $facts['student_id'] );

		foreach ( self::recipients( $facts ) as $person ) {
			$to_mentor = (int) $person->ID === (int) $facts['mentor_id'];
			// The mentor's copy of a session's reminder has nobody to reply to: the first student to
			// join is one of several, and replying to them alone was wrong (SESSIONS-12).
			$other = $to_mentor ? ( $facts['is_group'] ? null : $student ) : $mentor;

			if ( $facts['is_group'] ) {
				$id = 'session-reminder';
			} else {
				$id = $to_mentor ? 'call-reminder-mentor' : 'call-reminder-student';
			}

			WPCPM_Mail::send(
				$person,
				$id,
				function ( $recipient ) use ( $id, $facts, $to_mentor, $mentor, $other ) {
					$mentor_name = $mentor instanceof WP_User ? $mentor->display_name : '';
					$coming      = count( $facts['attendees'] );

					return self::mail_of(
						$id,
						array(
							'student_name' => '' !== $facts['name'] ? $facts['name'] : __( 'your student', 'wpcredits-program-manager' ),
							'mentor_name'  => $mentor_name,
							// A group session has no single other person to name, so the mentor is told how
							// many are coming instead. Naming one of several attendees would be worse than
							// naming none.
							'with_whom'    => $to_mentor
								? sprintf(
									/* translators: %s: number of students attending. */
									_n( '%s student', '%s students', $coming, 'wpcredits-program-manager' ),
									number_format_i18n( $coming )
								)
								: $mentor_name,
							'in_how_long'  => self::relative( $facts['start'] ),
						) + self::call_values( $facts, $recipient, $to_mentor ),
						array( 'headers' => WPCPM_Mail::reply_to( $other ) )
					);
				},
				$to_mentor ? WPCPM_Mail_Catalog::TYPE_MENTOR : WPCPM_Mail_Catalog::TYPE_STUDENT
			);
		}
	}

	/**
	 * The calendar invitation for a call, as a one-element attachment list.
	 *
	 * Returned as a list so a caller can pass it straight to both `attachments` and
	 * `cleanup`, and so a temp directory that could not be written simply means no
	 * attachment rather than a failed send.
	 *
	 * @param array        $facts     Call facts.
	 * @param string       $method    `REQUEST` or `CANCEL`.
	 * @param WP_User|null $mentor    Mentor.
	 * @param WP_User|null $student   Student.
	 * @param WP_User      $recipient Who the mail is for.
	 * @param int|null     $sequence  Revision, for an event sent more than once: a session's
	 *                                calendar version, on every file about it (SESSIONS-3). Null
	 *                                is the default: 0 for a booking, 1 for a cancellation.
	 * @return string[]
	 */
	private static function calendar( array $facts, $method, $mentor, $student, WP_User $recipient, $sequence = null ) {
		static $built = array();

		// Written once per recipient, per session, per revision: asked for the same file again in
		// one request, this hands back the one it already wrote, because a second build would leave
		// the first file on disk with nothing holding its path to remove it. (`WPCPM_Mail::send()`
		// calls the builder once, and the builder hands the same path to `attachments` and to
		// `cleanup` - this comment used to say it asks twice. The final review of 1.108.0.) The
		// revision is part of the key too: a session moved twice in one request would otherwise
		// hand back the first file.
		$memo = $facts['id'] . '|' . $method . '|' . $recipient->ID . '|' . (string) $sequence;

		// Only while the file is still there: the send's cleanup removes it, and a second message
		// for the same session in one request would otherwise go out with a path to nothing and
		// so with nothing attached (the re-review of 1.108.0's fix wave; 1.109.1).
		if ( isset( $built[ $memo ][0] ) && file_exists( $built[ $memo ][0] ) ) {
			return $built[ $memo ];
		}

		$mentor_name  = $mentor instanceof WP_User ? $mentor->display_name : '';
		$student_name = '' !== $facts['name']
			? $facts['name']
			: ( $student instanceof WP_User ? $student->display_name : '' );

		// A session's entry is the session, under the same title on every file sent about it: named
		// for a student, each join retitled the mentor's entry with whoever joined last (the deep
		// check of 1.109.1, SESSIONS-12).
		$summary = ! empty( $facts['is_group'] )
			? sprintf(
				/* translators: %s: mentor name. */
				__( 'Group session with %s', 'wpcredits-program-manager' ),
				$mentor_name
			)
			: sprintf(
				/* translators: 1: mentor name, 2: student name. */
				__( 'Mentor call: %1$s and %2$s', 'wpcredits-program-manager' ),
				$mentor_name,
				$student_name
			);

		$where = $mentor instanceof WP_User
			? WPCPM_Mentor_Availability::meeting_place( $mentor->ID )
			: '';

		$description = self::calendar_text( $facts, $mentor_name );

		$ics  = WPCPM_ICS::build( $facts, $method, $mentor, $student, $summary, $description, $where, $sequence );
		$path = WPCPM_ICS::tempfile( $ics );

		$built[ $memo ] = '' === $path ? array() : array( $path );

		return $built[ $memo ];
	}

	/**
	 * The calendar file for a series, written for `wp_mail()` to attach (1.108.0).
	 *
	 * Memoized like `calendar()`: the same recipient's file for the same set of sessions is handed
	 * back while it is still on disk, so a second build cannot leave the first file behind with
	 * nothing holding its path to remove it; once a send's cleanup has removed it, the next ask
	 * writes afresh (1.109.1).
	 *
	 * @param array[] $facts_list Call facts, one per session.
	 * @param WP_User $mentor     Mentor.
	 * @param WP_User $student    Student.
	 * @param WP_User $recipient  Who the message is for.
	 * @return string[] The file's path in a list, or an empty list when it could not be written.
	 */
	private static function calendar_many( array $facts_list, WP_User $mentor, WP_User $student, WP_User $recipient ) {
		static $built = array();

		$ids  = array_map( 'intval', array_column( $facts_list, 'id' ) );
		$memo = implode( ',', $ids ) . '|' . $recipient->ID;

		// And the versions, as `calendar()`'s key holds its one: the same sessions joined again in
		// one request carry higher versions, and must not be handed the earlier file (SESSIONS-3).
		foreach ( $facts_list as $facts ) {
			$memo .= '|' . ( isset( $facts['sequence'] ) ? (int) $facts['sequence'] : '' );
		}

		// Only while the file is still there, as in `calendar()` (1.109.1).
		if ( isset( $built[ $memo ][0] ) && file_exists( $built[ $memo ][0] ) ) {
			return $built[ $memo ];
		}

		// The title every file about a session carries, whichever of them arrives last (SESSIONS-12).
		$summary = sprintf(
			/* translators: %s: mentor name. */
			__( 'Group session with %s', 'wpcredits-program-manager' ),
			$mentor->display_name
		);

		// Each event carries the single invitation's own description of that session, so an entry
		// reads the same whether it came from Join all or from one row's Join, and a later move
		// overwrites it with the same text (the design's section 6). Per session rather than the
		// first session's text for all: a mentor may have changed one session's topic apart from
		// the series' (the re-review of 1.108.0's fix wave; 1.109.1).
		$described = array();

		foreach ( $facts_list as $facts ) {
			$facts['description'] = self::calendar_text( $facts, $mentor->display_name );
			$described[]          = $facts;
		}

		$ics  = WPCPM_ICS::build_many( $described, WPCPM_ICS::METHOD_REQUEST, $mentor, $student, $summary, '', WPCPM_Mentor_Availability::meeting_place( $mentor->ID ) );
		$path = WPCPM_ICS::tempfile( $ics, 'mentor-sessions.ics' );

		$built[ $memo ] = '' === $path ? array() : array( $path );

		return $built[ $memo ];
	}

	/**
	 * One email of the Mentor calls area as the mail layer takes it: its subject and body, the
	 * template registry's (`WPCPM_Mail_Templates`) filled with the values given, and what stays
	 * here, its Reply-To and its calendar file: a template is a subject and a body.
	 *
	 * @param string $id     The template's id.
	 * @param array  $values Each placeholder's value, by name, worked out in the recipient's language
	 *                       and on their clock.
	 * @param array  $extra  The headers, and the attachments and their cleanup.
	 * @return array What a builder of `WPCPM_Mail::send()` returns; with no such template, no subject,
	 *               so nothing is sent.
	 */
	private static function mail_of( $id, array $values, array $extra ) {
		$mail = WPCPM_Mail_Templates::render( $id, $values );

		if ( null === $mail ) {
			$mail = array(
				'subject' => '',
				'body'    => '',
			);
		}

		return array_merge( $mail, $extra );
	}

	/**
	 * The values an email about one call or session fills its placeholders with, for one recipient:
	 * the site's name, the call's time on the recipient's own clock and that clock's name, its day,
	 * where to meet, what it is about, and the recipient's dashboard. A template uses the ones it has.
	 *
	 * Worked out here, inside the recipient's language, for the reason the class's mail always was:
	 * the facts are stated in the same order and on the same clock every time.
	 *
	 * @param array   $facts     Call facts.
	 * @param WP_User $recipient Who is reading it.
	 * @param bool    $to_mentor Whether the reader is the mentor, whose dashboard is the mentor's.
	 * @param bool    $trimmed   Whether a topic of spaces alone counts as none, as the moved and the
	 *                           series emails count it; a booking, a reminder and a leave print it.
	 * @return array<string,string>
	 */
	private static function call_values( array $facts, WP_User $recipient, $to_mentor, $trimmed = false ) {
		$zone  = WPCPM_Mentor_Availability::viewer_timezone( $recipient->ID );
		$topic = (string) $facts['topic'];
		$topic = $trimmed && '' === trim( $topic ) ? '' : $topic;

		return array(
			'site_name'      => WPCPM_Mail::site_name(),
			'when'           => self::format_range( $facts['start'], $facts['end'], $zone ),
			'call_date'      => wp_date( get_option( 'date_format' ), (int) $facts['start'], $zone ),
			'time_zone'      => WPCPM_Mentor_Availability::zone_label( $zone->getName() ),
			'their_when'     => self::their_when( $facts, $zone, $to_mentor ),
			'their_name'     => '',
			'meeting_place'  => WPCPM_Mentor_Availability::meeting_place( (int) $facts['mentor_id'] ),
			'topic'          => $topic,
			'session_topic'  => $topic,
			'dashboard_link' => $to_mentor ? WPCPM_Mentors_Dashboard::page_url() : WPCPM_Students_Dashboard::page_url(),
		);
	}

	/**
	 * A booking's values with the other person's name for the second time zone sentence (#311), only
	 * while that sentence has a time to say: a sentence keeps its place while any of its values
	 * prints, so the name and the time go together.
	 *
	 * @param array  $values `call_values()`'s.
	 * @param string $name   The other person's name, as the email names them.
	 * @return array
	 */
	private static function with_their_name( array $values, $name ) {
		$values['their_name'] = '' === (string) $values['their_when'] ? '' : (string) $name;

		return $values;
	}

	/**
	 * When a call is on the other person's clock, with that clock's name, for the booking emails'
	 * second time zone sentence (#311).
	 *
	 * Only a zone the other person saved counts: one that falls back to the site's would print a
	 * time they may not be on, which is the mix-up the sentence is there to prevent. Empty, which
	 * leaves the sentence out, for the same clock as the recipient's, for a zone nobody saved, and
	 * for a call with no other person on it.
	 *
	 * @param array        $facts     Call facts, with `mentor_id` and `student_id`.
	 * @param DateTimeZone $zone      The recipient's clock.
	 * @param bool         $to_mentor Whether the reader is the mentor, so the other person is the student.
	 * @return string
	 */
	public static function their_when( array $facts, DateTimeZone $zone, $to_mentor ) {
		$other = $to_mentor
			? ( isset( $facts['student_id'] ) ? (int) $facts['student_id'] : 0 )
			: ( isset( $facts['mentor_id'] ) ? (int) $facts['mentor_id'] : 0 );

		if ( $other <= 0 || ! WPCPM_Mentor_Availability::has_timezone( $other ) ) {
			return '';
		}

		$theirs = WPCPM_Mentor_Availability::viewer_timezone( $other );

		// The same clock by its offsets at the call's start, not by name: two names for one clock
		// (Europe/Madrid and Europe/Paris) would print the same time twice.
		$at = ( new DateTimeImmutable( '@' . (int) $facts['start'] ) );

		if ( $theirs->getOffset( $at ) === $zone->getOffset( $at ) ) {
			return '';
		}

		return self::format_range( $facts['start'], $facts['end'], $theirs ) . ' (' . WPCPM_Mentor_Availability::zone_label( $theirs->getName() ) . ')';
	}

	/**
	 * The values a moved session's email fills in: `call_values()`'s, the mentor's name, and the time
	 * the session had before, on the recipient's clock.
	 *
	 * @param array        $facts     Call facts, at the new time.
	 * @param WP_User      $recipient Who is reading it.
	 * @param bool         $to_mentor Whether the reader is the mentor.
	 * @param WP_User|null $mentor    The mentor.
	 * @param int          $was_start The start it had before, as a timestamp.
	 * @param int          $was_end   The end it had before.
	 * @return array<string,string>
	 */
	private static function moved_values( array $facts, WP_User $recipient, $to_mentor, $mentor, $was_start, $was_end ) {
		return array(
			'mentor_name' => $mentor instanceof WP_User ? $mentor->display_name : '',
			'was_when'    => self::format_range( $was_start, $was_end, WPCPM_Mentor_Availability::viewer_timezone( $recipient->ID ) ),
		) + self::call_values( $facts, $recipient, $to_mentor, true );
	}

	/**
	 * The values a series email fills in: the first session's, as `call_values()` gives them, every
	 * session's time on the recipient's clock, one to a line, and how many there are, counted in
	 * words, so the template never needs a plural rule (the design's section 6, 1.108.0).
	 *
	 * @param array[] $facts_list Call facts, one per session, soonest first.
	 * @param WP_User $recipient  Who is reading it.
	 * @param bool    $to_mentor  Whether the reader is the mentor.
	 * @return array<string,string>
	 */
	private static function series_values( array $facts_list, WP_User $recipient, $to_mentor ) {
		$zone  = WPCPM_Mentor_Availability::viewer_timezone( $recipient->ID );
		$count = count( $facts_list );
		$dates = array();

		foreach ( $facts_list as $facts ) {
			$dates[] = self::format_range( $facts['start'], $facts['end'], $zone );
		}

		return array(
			'session_dates'       => implode( "\n", $dates ),
			'session_count'       => sprintf(
				/* translators: %d: how many sessions. */
				_n( '%d session', '%d sessions', $count, 'wpcredits-program-manager' ),
				$count
			),
			'group_session_count' => sprintf(
				/* translators: %d: how many sessions. */
				_n( '%d group session', '%d group sessions', $count, 'wpcredits-program-manager' ),
				$count
			),
			'date_count'          => sprintf(
				/* translators: %d: how many dates. */
				_n( '%d date', '%d dates', $count, 'wpcredits-program-manager' ),
				$count
			),
		) + self::call_values( reset( $facts_list ), $recipient, $to_mentor, true );
	}

	/**
	 * What a call's calendar entry says under its title: what it is and with whom, where to meet,
	 * and what it is about. The calendar already shows when it is, so no time is repeated here. A
	 * calendar file is an attachment, so its words stay here, while the emails that carry it are the
	 * template registry's; it is built inside the recipient's language, as the email is.
	 *
	 * @param array  $facts  Call facts.
	 * @param string $mentor The mentor's name.
	 * @return string
	 */
	private static function calendar_text( array $facts, $mentor ) {
		// A group session is not a one-to-one call, and its calendar files are worded as the session
		// they are about (the deep check of 1.109.1, SESSIONS-12).
		$session = ! empty( $facts['is_group'] );
		$lines   = array(
			$session
				? sprintf(
					/* translators: %s: mentor name. */
					__( 'A group session on the WordPress Credits Program with %s.', 'wpcredits-program-manager' ),
					$mentor
				)
				: sprintf(
					/* translators: %s: mentor name. */
					__( 'A mentor call on the WordPress Credits Program with %s.', 'wpcredits-program-manager' ),
					$mentor
				),
		);

		$where = WPCPM_Mentor_Availability::meeting_place( (int) $facts['mentor_id'] );

		if ( '' !== $where ) {
			$lines[] = '';
			$lines[] = __( 'Where you will meet:', 'wpcredits-program-manager' );
			$lines[] = $where;
		}

		if ( '' !== $facts['topic'] ) {
			$lines[] = '';
			// A session's topic is the mentor's, written for everybody on it (SESSIONS-12); a call's
			// is what the student wrote, and the student is addressed as themselves.
			$lines[] = $session
				? __( 'What the session is about:', 'wpcredits-program-manager' )
				: __( 'What you said you would like to discuss:', 'wpcredits-program-manager' );
			$lines[] = $facts['topic'];
		}

		return implode( "\n", $lines );
	}

	/*
	 * Formatting
	 * --------------------------------------------------------------------
	 */

	/**
	 * A call's date and time range, on a given clock.
	 *
	 * Joined with the word "to" rather than a hyphen, because the dashboards render this
	 * string inside block content, where WordPress's texturizer turns a spaced hyphen into an
	 * en dash, and the plugin's style rule forbids that character in user-facing text.
	 *
	 * @param int          $start UTC timestamp.
	 * @param int          $end   UTC timestamp.
	 * @param DateTimeZone $zone  Timezone to render in.
	 * @return string
	 */
	public static function format_range( $start, $end, DateTimeZone $zone ) {
		$moments = self::range_moments( $start, $end, $zone );

		return sprintf(
			/* translators: 1: start date and time, 2: end time, with its date only when the call crosses midnight. Joined by the word "to", not a hyphen: WordPress would texturize a spaced hyphen into an en dash once this renders on the page. */
			__( '%1$s to %2$s', 'wpcredits-program-manager' ),
			$moments['from'],
			$moments['to']
		);
	}

	/**
	 * The two moments `format_range()` joins, each as it prints it: the start's date and time, and the end's time, with its
	 * date only when the call crosses midnight on the given clock. The one place a range's formats are read, so a caller
	 * that marks the moments in `format_range()`'s words (the Institution Dashboard's events, each moment whole) finds the
	 * same text.
	 *
	 * @param int          $start UTC timestamp.
	 * @param int          $end   UTC timestamp.
	 * @param DateTimeZone $zone  Timezone to render in.
	 * @return array{from: string, to: string}
	 */
	public static function range_moments( $start, $end, DateTimeZone $zone ) {
		$date_format = get_option( 'date_format' );
		$time_format = get_option( 'time_format' );

		$from = wp_date( $date_format . ' ' . $time_format, (int) $start, $zone );

		// The end usually needs no date - it is minutes after the start. But a call late in
		// the evening on one clock is a call after midnight on another, and "11:45 pm to
		// 12:15 am" then reads as ending fourteen hours before it starts. Compared in the
		// *viewer's* zone, because that is the only clock this string is read on.
		$crosses = wp_date( 'Y-m-d', (int) $start, $zone ) !== wp_date( 'Y-m-d', (int) $end, $zone );

		$to = $crosses
			? wp_date( $date_format . ' ' . $time_format, (int) $end, $zone )
			: wp_date( $time_format, (int) $end, $zone );

		return array(
			'from' => (string) $from,
			'to'   => (string) $to,
		);
	}

	/**
	 * How long until a call, or how long since it started.
	 *
	 * @param int $start UTC timestamp.
	 * @return string
	 */
	public static function relative( $start ) {
		$start = (int) $start;
		$now   = time();

		if ( $start >= $now ) {
			/* translators: %s: human-readable time difference, e.g. "2 hours". */
			return sprintf( __( 'in %s', 'wpcredits-program-manager' ), human_time_diff( $now, $start ) );
		}

		/* translators: %s: human-readable time difference. */
		return sprintf( __( '%s ago', 'wpcredits-program-manager' ), human_time_diff( $start, $now ) );
	}

	/**
	 * Drop the booking locks and the resolved-mentor cache.
	 *
	 * Neither is durable state, which is exactly why they need sweeping: a lock is
	 * normally released in the same request that took it, so the only ones on disk are
	 * from requests that died holding one, and the mentor cache is keyed per student
	 * record and can run to a row each. Both are named by prefix rather than enumerable,
	 * so this is the `flush_cache()` pattern the profile readers already use.
	 */
	public static function flush_cache() {
		global $wpdb;

		$locks    = $wpdb->esc_like( 'wpcpm_call_lock_' ) . '%';
		$resolved = $wpdb->esc_like( '_transient_wpcpm_call_mentor_' ) . '%';
		$timeout  = $wpdb->esc_like( '_transient_timeout_wpcpm_call_mentor_' ) . '%';

		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$locks,
				$resolved,
				$timeout
			)
		);
	}

	/**
	 * Delete every call. Called on uninstall.
	 *
	 * An explicit list and not `'any'`: `any` means every status not excluded from search, and
	 * `trash` is excluded from search, while canceling a call trashes it (`wp_trash_post()`), so
	 * every call somebody canceled stayed in the database after the plugin was gone, with the
	 * student's name and Airtable record on it. The list `WPCPM_Semester_Report::delete_all()`
	 * uses (the final fix wave of the deep check of 1.109.1).
	 */
	public static function delete_all() {
		$calls = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future', 'trash', 'auto-draft', 'inherit' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $calls as $call_id ) {
			wp_delete_post( $call_id, true );
		}
	}
}
