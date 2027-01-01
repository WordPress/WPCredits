<?php
/**
 * Group sessions: one call, several students.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A mentor announces a session; their students join it.
 *
 * **An office hour, not a slot.** A one-to-one call is something a student *finds* - they open the
 * calendar, see the hours their mentor published, and take one. A group session is something a
 * mentor *announces*: they pick the time, say what it is about, and say how many people it holds.
 * So this does not read the weekly availability at all, and a mentor can run a session at a time
 * they would never offer for private calls.
 *
 * **It does block that time from private booking**, though, and gets that for free: a session is a
 * `wpcpm_mentor_call` post like any other, so `WPCPM_Mentor_Calls::taken_spans()` - which the slot
 * generator tests every slot against - already counts it, for its whole length (SESSIONS-4).
 * Reusing the post type rather than inventing a second one is what keeps the diary, the reminder
 * sweep, the cancellation mail and the ICS builder working with no changes at all.
 *
 * **What is different is only the capacity and the attendee list.** `META_CAPACITY` above 1 marks a
 * session; attendees are repeated `META_STUDENT` rows. A call with neither reads exactly as it did
 * before any of this existed, which is why nothing needed migrating.
 *
 * Joining does not count against the mentor's per-student limit (since 1.107.1): that limit is how
 * many one-to-one calls a student may hold, and a session's places are its own limit, so a student
 * may join every session with a place. The earlier rule counted a joined session as a booked call,
 * which with the default limit of one kept a student off every session but the first.
 */
class WPCPM_Group_Sessions {

	const ACTION_CREATE = 'wpcpm_create_session';
	const ACTION_JOIN   = 'wpcpm_join_session';
	const ACTION_LEAVE  = 'wpcpm_leave_session';
	const ACTION_NOTE   = 'wpcpm_session_note';
	const ACTION_EDIT   = 'wpcpm_edit_session';

	/** Join every session of a series that has a place (the design's decision 2, 1.108.0). */
	const ACTION_JOIN_SERIES = 'wpcpm_join_series';

	/**
	 * The series a session was planned in: the post ID of the series' first session, on every one
	 * of them, the first included.
	 *
	 * A series is a tag on ordinary sessions (the design's decision 4 of 14 September 2026): nothing
	 * else about a session changes, so the diary, the reminders, the blocking and the calendar
	 * files keep working per session, and a session planned alone carries no tag at all.
	 */
	const META_SERIES = '_wpcpm_session_series';

	/**
	 * A session's calendar version: raised under the mentor's booking lock on every join, leave,
	 * move and cancellation, and carried by every calendar file sent about the session.
	 *
	 * The number rides on the file as its `SEQUENCE`. A calendar that already holds the event
	 * ignores anything that does not outrank what it has, so without this an edited session would
	 * reach a student's calendar as a duplicate of the original rather than as a move. It used to
	 * climb on a move alone, and a leave or a cancellation after two moves then went out below
	 * the version the calendars held, as did a join after a leave (the deep check of 1.109.1,
	 * SESSIONS-3): raised on every change of who is on the session and when, every file a student
	 * is sent outranks the one before it.
	 */
	const META_REVISION = '_wpcpm_session_revision';

	/**
	 * Most students one session may hold.
	 *
	 * A ceiling rather than a judgment about group size: the number goes into a form a mentor
	 * fills in by hand, and a typo of 200 should not become a session nobody can moderate.
	 */
	const MAX_CAPACITY = 50;

	/** Fewest, because a session for one is a one-to-one call and there is already one of those. */
	const MIN_CAPACITY = 2;

	/** The places the planner offers a mentor with no current students (`places_to_offer()`). */
	const DEFAULT_CAPACITY = 6;

	/** The most characters of a session's topic its name is cut to, on the student's Overview (`name_of()`). */
	const NAME_LENGTH = 80;

	/** The id of the student's list of sessions, which the Overview's row links to. */
	const LIST_ID = 'wpcpm-sessions';

	/**
	 * Most sessions one form plans (the design's decision 8): a semester of weekly sessions from
	 * one repeat rule, the boxes counted with it.
	 *
	 * A ceiling like `MAX_CAPACITY`: a longer series is planned in a second go rather than
	 * becoming a year of sessions nobody meant.
	 */
	const MAX_SERIES = 16;

	/** The "More dates" boxes on the planning form, for odd dates (the design's decision 1). */
	const MORE_BOXES = 8;

	/** Longest a session may run, in minutes. */
	const MAX_MINUTES = 480;

	/**
	 * Shortest a session may run, in minutes, and the grid the length field steps on.
	 *
	 * The two are the same number on purpose. A number field's `step` counts from its `min`, not
	 * from zero, so `min="1" step="5"` made the valid lengths 1, 6, 11 … 56, 61 - and rejected 60,
	 * which was the field's own default value. Reported by a mentor in prerelease testing
	 * (WordPress/WPCredits#166): "It does not allow for 60 minutes (but yes more or less than
	 * that)." Keeping the floor on the grid is what makes every multiple of it valid.
	 */
	const MIN_MINUTES = 5;

	/**
	 * Hooks.
	 *
	 * Join, Leave and Join all are also registered for signed-out requests, on
	 * `admin_post_nopriv_`: without that arm, a request from a student whose login lapsed while
	 * the page sat open never reaches this class at all - core answers it with its own blank
	 * wp_die( '', 400 ) first (1.116.1).
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_CREATE, array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_' . self::ACTION_JOIN, array( __CLASS__, 'handle_join' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_JOIN, array( __CLASS__, 'handle_join' ) );
		add_action( 'admin_post_' . self::ACTION_LEAVE, array( __CLASS__, 'handle_leave' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_LEAVE, array( __CLASS__, 'handle_leave' ) );
		add_action( 'admin_post_' . self::ACTION_NOTE, array( __CLASS__, 'handle_note' ) );
		add_action( 'admin_post_' . self::ACTION_EDIT, array( __CLASS__, 'handle_edit' ) );
		add_action( 'admin_post_' . self::ACTION_JOIN_SERIES, array( __CLASS__, 'handle_join_series' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION_JOIN_SERIES, array( __CLASS__, 'handle_join_series' ) );
		// Ahead of the reminders, so nobody is reminded of a call that is then canceled.
		add_action( WPCPM_Mentor_Calls::CRON_REMINDERS, array( __CLASS__, 'leave_former_calls' ), 5 );
	}

	/*
	 * Reading
	 * --------------------------------------------------------------------
	 */

	/**
	 * A mentor's upcoming group sessions, soonest first.
	 *
	 * @param int $mentor_id Mentor user ID.
	 * @return WP_Post[]
	 */
	public static function for_mentor( $mentor_id ) {
		$out = array();

		foreach ( WPCPM_Mentor_Calls::for_mentor( $mentor_id, true ) as $call ) {
			if ( WPCPM_Mentor_Calls::capacity( $call->ID ) > 1 ) {
				$out[] = $call;
			}
		}

		return $out;
	}

	/**
	 * The sessions one student's list holds: their own mentor's upcoming sessions, and any other
	 * upcoming session they are on.
	 *
	 * Their mentor's to join, and no other mentor's. A session is not public - it is an office hour
	 * for the students that mentor is responsible for, and listing somebody else's would tell a
	 * student who else is on the program. A session of another mentor's that the student is on is
	 * listed all the same, so they can leave it: a student re-paired with a new mentor stayed on the
	 * old mentor's sessions with no way off them (the deep check of 1.109.1, SESSIONS-7).
	 *
	 * @param int $student_id Student user ID.
	 * @return WP_Post[] Soonest first.
	 */
	public static function for_student( $student_id ) {
		$mentor = WPCPM_Mentor_Calls::mentor_for_student( $student_id );
		$out    = $mentor instanceof WP_User ? self::for_mentor( $mentor->ID ) : array();
		$listed = array();

		foreach ( $out as $session ) {
			$listed[ $session->ID ] = true;
		}

		foreach ( WPCPM_Mentor_Calls::for_student( $student_id, true ) as $call ) {
			if ( ! isset( $listed[ $call->ID ] ) && WPCPM_Mentor_Calls::capacity( $call->ID ) > 1 ) {
				$out[]               = $call;
				$listed[ $call->ID ] = true;
			}
		}

		usort(
			$out,
			function ( $a, $b ) {
				return (int) get_post_meta( $a->ID, WPCPM_Mentor_Calls::META_START, true ) - (int) get_post_meta( $b->ID, WPCPM_Mentor_Calls::META_START, true );
			}
		);

		return $out;
	}

	/**
	 * Take a re-paired student off the upcoming sessions of the mentor they no longer have, with the
	 * mail that takes each out of their calendar, once the re-pairing is settled.
	 *
	 * Nothing took a student off a session when their mentor changed, so a student moved mid-semester
	 * kept a weekly series' reminders and calendar entries for as long as it ran (the deep check of
	 * 1.109.1, SESSIONS-7). The students sync calls this for every student once it has written their
	 * mentor card; once the site keeps the record, `leave_former_calls()` does, every hour.
	 *
	 * **Settled only.** The two sides of a pairing are written by two syncs and either can be the
	 * stale one (`WPCPM_Mentor_Calls::mentor_for_student()`), so nothing is done until they agree:
	 * the student's card names a mentor whose list holds the student, and the list of the mentor
	 * whose session it is does not. A session under way is left alone, as a Leave is refused on one,
	 * and one whose mentor's booking lock is held is tried again by the next run.
	 *
	 * **One-to-one calls too.** The student's upcoming one-to-one calls with that mentor are canceled
	 * on the same terms, and the mentor and the student are both sent "Call canceled"
	 * (`WPCPM_Mentor_Calls::cancel_moved()`, the owner's decisions of 13 November 2026).
	 *
	 * @param int $student_id Student user ID.
	 * @return int How many sessions the student was taken off, plus how many calls were canceled.
	 */
	public static function leave_former( $student_id ) {
		$student_id = (int) $student_id;
		$record     = WPCPM_Mentor_Calls::student_record( $student_id );

		if ( '' === $record ) {
			return 0;
		}

		// The calls and sessions the student is booked on, if any: most students have none, and this
		// query is all they cost the sync.
		$upcoming = WPCPM_Mentor_Calls::for_student( $student_id, true );

		if ( array() === $upcoming ) {
			return 0;
		}

		$mentor_id = self::settled_mentor( $student_id, $record );

		if ( 0 === $mentor_id ) {
			return 0;
		}

		$left = 0;

		foreach ( $upcoming as $call ) {
			$former = (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true );

			// Their own mentor's, or one whose mentor's list still holds them: a student with two
			// mentors, or a list the mentors sync has not rewritten yet.
			if ( $former === $mentor_id || null !== WPCPM_Mentor_Calls::mentee_row( $former, $record ) ) {
				continue;
			}

			// A session they are taken off; a one-to-one call is canceled, and both people told
			// (the owner's decisions of 13 November 2026). Either is left alone once under way.
			if ( WPCPM_Mentor_Calls::capacity( $call->ID ) > 1 ) {
				$done = self::take_off( $call->ID, $student_id, true );
			} else {
				$done = WPCPM_Mentor_Calls::cancel_moved( $call->ID );
			}

			if ( '' === $done ) {
				++$left;
			}
		}

		return $left;
	}

	/**
	 * Every hour, once the site keeps the record: `leave_former()` for each student on a call still to come.
	 *
	 * The students sync did this and no longer runs then, so a student given a new mentor on the site kept their
	 * place on the former mentor's calls. Until the site keeps the record the sync still does it, and while the
	 * record is frozen nothing is touched; the next hour does it. A fault with one student leaves the others, and
	 * the reminders that follow on the same event, as they are.
	 *
	 * @return void
	 */
	public static function leave_former_calls(): void {
		if ( ! class_exists( 'WPCPM_People' ) || ! WPCPM_People::on_site() ) {
			return;
		}

		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds_fresh() ) {
			return;
		}

		$calls = get_posts(
			array(
				'post_type'        => WPCPM_Mentor_Calls::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => array(
					array(
						'key'     => WPCPM_Mentor_Calls::META_START,
						'value'   => time(),
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$students = array();

		foreach ( $calls as $call_id ) {
			foreach ( WPCPM_Mentor_Calls::attendees( $call_id ) as $student_id ) {
				$students[ $student_id ] = true;
			}
		}

		foreach ( array_keys( $students ) as $student_id ) {
			// A freeze may begin while this run is under way, and nothing is touched from then on.
			if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds_fresh() ) {
				return;
			}

			try {
				self::leave_former( $student_id );
			} catch ( Throwable $fault ) {
				unset( $fault );
			}
		}
	}

	/**
	 * The mentor a student's pairing has settled on, or 0 while the two sides disagree.
	 *
	 * The student's card names the mentor, and that mentor's list has to hold the student: the card
	 * alone may be ahead of the list, which the mentors sync writes, and is not yet a settled
	 * re-pairing (SESSIONS-7).
	 *
	 * @param int    $student_id Student user ID.
	 * @param string $record     Their Airtable record ID.
	 * @return int Mentor user ID, or 0.
	 */
	private static function settled_mentor( $student_id, $record ) {
		$card  = WPCPM_Students_Sync::get_mentor( $student_id );
		$named = isset( $card['record_id'] ) ? trim( (string) $card['record_id'] ) : '';

		if ( '' === $named ) {
			return 0;
		}

		// `'ID'` rows, read through `id_of()`: on this site they arrive as `stdClass`.
		$found     = get_users(
			array(
				'meta_key'   => WPCPM_Mentors_Sync::META_RECORD_ID,
				'meta_value' => $named,
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		$mentor_id = ! empty( $found[0] ) ? WPCPM_Roles::id_of( $found[0] ) : 0;

		return ( $mentor_id > 0 && null !== WPCPM_Mentor_Calls::mentee_row( $mentor_id, $record ) ) ? $mentor_id : 0;
	}

	/**
	 * Whether a student is on a session.
	 *
	 * @param int $call_id    Session post ID.
	 * @param int $student_id Student user ID.
	 * @return bool
	 */
	public static function has_joined( $call_id, $student_id ) {
		return in_array( (int) $student_id, WPCPM_Mentor_Calls::attendees( $call_id ), true );
	}

	/**
	 * The series a session belongs to, or 0 for one planned alone.
	 *
	 * @param int $call_id Session post ID.
	 * @return int The series' first session's post ID.
	 */
	public static function series_of( $call_id ) {
		return (int) get_post_meta( (int) $call_id, self::META_SERIES, true );
	}

	/**
	 * Raise a session's calendar version and answer it: called under the mentor's booking lock, so
	 * two presses at once cannot count the same version, which a calendar would then ignore.
	 *
	 * @param int $call_id Session post ID.
	 * @return int The version every file about this change carries (SESSIONS-3).
	 */
	public static function next_revision( $call_id ) {
		$revision = (int) get_post_meta( (int) $call_id, self::META_REVISION, true ) + 1;

		update_post_meta( (int) $call_id, self::META_REVISION, $revision );

		return $revision;
	}

	/**
	 * The sessions of a series, soonest first.
	 *
	 * Read as calls carrying the series tag rather than from a list kept anywhere, so a canceled
	 * session, which is no longer a call post, drops out by itself, and the first session being
	 * canceled does not lose the rest their series.
	 *
	 * @param int  $series_id The series: its first session's post ID.
	 * @param bool $upcoming  Only sessions still upcoming: the query keeps a session for an hour
	 *                        after it starts.
	 * @return WP_Post[]
	 */
	public static function series_members( $series_id, $upcoming = true ) {
		$series_id = (int) $series_id;

		if ( $series_id <= 0 ) {
			return array();
		}

		$out = array();

		foreach ( WPCPM_Mentor_Calls::having( self::META_SERIES, $series_id, $upcoming ) as $call ) {
			if ( WPCPM_Mentor_Calls::capacity( $call->ID ) > 1 ) {
				$out[] = $call;
			}
		}

		return $out;
	}

	/**
	 * Sessions in the order given, the members of one series together under its ID.
	 *
	 * The lists draw a series under one heading (the design's sections 5 and 7); a lone session is
	 * a group of one with no series. A series sits where its first session in the list sits, which
	 * in a date-ordered list is its next upcoming session.
	 *
	 * @param WP_Post[] $sessions Sessions, soonest first.
	 * @return array[] Each `series` (an int, 0 for none) and `sessions` (WP_Post[]).
	 */
	public static function grouped( array $sessions ) {
		$groups = array();
		$where  = array();

		foreach ( $sessions as $session ) {
			$series = self::series_of( $session->ID );

			if ( $series > 0 && isset( $where[ $series ] ) ) {
				$groups[ $where[ $series ] ]['sessions'][] = $session;
				continue;
			}

			$groups[] = array(
				'series'   => $series,
				'sessions' => array( $session ),
			);

			if ( $series > 0 ) {
				$where[ $series ] = count( $groups ) - 1;
			}
		}

		return $groups;
	}

	/*
	 * Creating
	 * --------------------------------------------------------------------
	 */

	/**
	 * Create a session.
	 */
	public static function handle_create() {
		$mentor_id = isset( $_POST['mentor'] ) ? absint( wp_unslash( $_POST['mentor'] ) ) : 0;

		// The same gate the availability form uses: the mentor themselves, or a program manager
		// acting for them. Anything else is somebody creating a session on another mentor's diary.
		// Asked before the nonce, as the tools' `verify()` does, so somebody without the right is
		// told so rather than shown WordPress's expired-link screen (the deep check of 1.109.1,
		// SESSIONS-14); the posted mentor decides nothing until both have passed.
		if ( ! WPCPM_Mentor_Availability::user_can_edit( $mentor_id ) ) {
			wp_die( esc_html__( 'You cannot create a session for that mentor.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_CREATE );

		// Every refusal below keeps what was typed, and the planner is drawn open from it with the
		// refused date marked at its own box (1.123.58, CARD-04). What an earlier refusal kept is
		// dropped first.
		$form  = self::planner_form( $mentor_id );
		$typed = self::typed_plan();

		WPCPM_Flash::forget( $form );

		// Sanitized *and* validated: `sanitize_text_field()` for the shape, then `date_string()` and
		// `time_string()`, which return an empty string for anything that is not a real date or a
		// real time. The sanitizer is not redundant - it is what makes the validator's input a
		// plain string rather than whatever was posted.
		$date     = isset( $_POST['date'] ) ? WPCPM_Mentor_Availability::date_string( sanitize_text_field( wp_unslash( $_POST['date'] ) ) ) : '';
		$time     = isset( $_POST['time'] ) ? WPCPM_Mentor_Availability::time_string( sanitize_text_field( wp_unslash( $_POST['time'] ) ) ) : '';
		$minutes  = isset( $_POST['minutes'] ) ? absint( wp_unslash( $_POST['minutes'] ) ) : 0;
		$capacity = isset( $_POST['capacity'] ) ? absint( wp_unslash( $_POST['capacity'] ) ) : 0;
		$topic    = isset( $_POST['topic'] ) ? sanitize_textarea_field( wp_unslash( $_POST['topic'] ) ) : '';
		$topic    = trim( mb_substr( $topic, 0, WPCPM_Mentor_Calls::MAX_TOPIC ) );

		if ( '' === $date || '' === $time ) {
			self::refuse_plan( $form, $typed, 'session-when' );
		}

		if ( $minutes < self::MIN_MINUTES || $minutes > self::MAX_MINUTES ) {
			self::refuse_plan( $form, $typed, 'session-length' );
		}

		if ( $capacity < self::MIN_CAPACITY || $capacity > self::MAX_CAPACITY ) {
			self::refuse_plan( $form, $typed, 'session-capacity' );
		}

		// Entered in the mentor's own clock - the one they mean when they say "Tuesday at two" -
		// and stored as UTC, exactly as the weekly hours are.
		$zone  = WPCPM_Mentor_Availability::timezone( WPCPM_Mentor_Availability::get( $mentor_id )['timezone'] );
		$dates = array( $date );

		// A repeat rule fills the dates after the first (the design's section 12): a rule needs a
		// count from 2 to `MAX_SERIES`, "Does not repeat" ignores whatever the count box holds,
		// and a rule the form does not offer can only be a tampered form.
		$rule = isset( $_POST['repeat'] ) ? sanitize_key( wp_unslash( $_POST['repeat'] ) ) : '';

		if ( '' !== $rule ) {
			if ( ! isset( self::repeat_rules()[ $rule ] ) ) {
				self::refuse_plan( $form, $typed, 'error' );
			}

			$count = isset( $_POST['repeat_count'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['repeat_count'] ) ) ) : '';

			if ( ! ctype_digit( $count ) || (int) $count < 2 || (int) $count > self::MAX_SERIES ) {
				self::refuse_plan( $form, $typed, 'series-count', array( self::MAX_SERIES ) );
			}

			$dates = array_merge( $dates, self::repeat_dates( $date, $rule, (int) $count, $zone ) );

			// A rule the dates could not be made for is a defect, not a plan: the rule list lives
			// both in `repeat_rules()` and in `repeat_dates()`, so one added to the first and not
			// the second would plan a single session under a success notice, which is worse than a
			// refusal (the final review of 1.109.0).
			if ( count( $dates ) !== (int) $count ) {
				self::refuse_plan( $form, $typed, 'error' );
			}
		}

		// The rest of a series, when the form carries more dates (the design's decision 1): each
		// read as the first is, an empty box passed over, a box holding no date refusing the form.
		// After the rule's dates, so a box repeating one of them reads as a date given twice.
		if ( isset( $_POST['more_dates'] ) && is_array( $_POST['more_dates'] ) ) {
			$box = 1;

			foreach ( array_values( wp_unslash( $_POST['more_dates'] ) ) as $more ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each entry is sanitized and validated below.
				// The boxes are numbered from 2, the first date being 1, as their labels say.
				++$box;

				// An entry that is not text at all can only come from a tampered form, and casting it
				// would warn and name "Array" in the notice.
				if ( ! is_scalar( $more ) ) {
					continue;
				}

				$held = trim( sanitize_text_field( (string) $more ) );

				if ( '' === $held ) {
					continue;
				}

				$more = WPCPM_Mentor_Availability::date_string( $held );

				if ( '' === $more ) {
					// A box is only filled for a series, so what it held is named as a series
					// refusal rather than met with the lone session's "needs a date and a start
					// time" (the re-review of 1.109.0's fix wave). Forty characters is enough to
					// find the box by and too few to carry a novel into the flash.
					self::refuse_plan(
						$form,
						$typed,
						'series-date',
						array( mb_substr( $held, 0, 40 ) ),
						array(
							self::more_box_id( $box ) => sprintf(
								/* translators: %s: what the box held, as typed. */
								__( '%s is not a date. Write it as YYYY-MM-DD.', 'wpcredits-program-manager' ),
								$held
							),
						)
					);
				}

				$dates[] = $more;
			}
		}

		$planned = self::plan_dates( $dates, $time, $zone, time() );

		if ( '' !== $planned['refused'] ) {
			self::refuse_dates( $planned['refused'], $planned['date'], count( $dates ), $form, $typed, $zone );
		}

		// The same lock a booking takes, and for the same reason: the diary is read here and up to
		// sixteen sessions are written from what it said, so a student booking a call on this mentor
		// could win one of those starts in between and the sessions would go in over it. One date
		// was a narrow window; sixteen is sixteen times the window (the final review of 1.108.0).
		if ( ! WPCPM_Mentor_Calls::lock_for( $mentor_id ) ) {
			self::refuse_plan( $form, $typed, 'busy' );
		}

		// Nothing else of this mentor's may run at any moment of a planned session, in either
		// direction: a session over a booked call would double-book the mentor, and two sessions
		// at once is a mistake rather than a plan. Tested as overlap of the whole length, not as a
		// shared start, which let a session over a call starting at another minute through (the
		// deep check of 1.109.1, SESSIONS-4). One read of the diary covers the whole list.
		$starts  = $planned['starts'];
		$seconds = $minutes * MINUTE_IN_SECONDS;
		$clash   = self::first_clash( $starts, $seconds, WPCPM_Mentor_Calls::taken_spans( $mentor_id, min( $starts ), max( $starts ) + $seconds ) );

		if ( $clash > 0 ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor_id );
			self::refuse_dates( 'clash', wp_date( 'Y-m-d', $clash, $zone ), count( $dates ), $form, $typed, $zone );
		}

		$created = self::create_sessions( $mentor_id, $starts, $minutes, $capacity, $topic, $zone );

		// Released before the outcome is decided: every path from here redirects and ends the
		// request, and a lock left behind would close the mentor's calendar until it timed out.
		WPCPM_Mentor_Calls::unlock_for( $mentor_id );

		if ( array() === $created ) {
			self::refuse_plan( $form, $typed, 'error' );
		}

		// A day the mentor is away is theirs to plan on: nothing is refused, and the answer says it.
		$away = WPCPM_Mentor_Days_Away::planned_args( $mentor_id, $starts );

		if ( count( $created ) > 1 ) {
			self::bounce( 'series-planned', array_merge( array( count( $created ) ), $away ) );
		}

		self::bounce( 'session-created', $away );
	}

	/**
	 * The starts of a list of dates at one time, or why the list is refused.
	 *
	 * All or nothing (the design's section 4): the first date that is not a date, has passed, is
	 * given twice or has no such time on it refuses the whole list, named, so the mentor fixes the
	 * list rather than ending up with half a series. More than `MAX_SERIES` dates are refused before
	 * any is read. Every date takes the one time on the mentor's clock, so a series keeps its clock
	 * time across a change to or from summer time rather than drifting by an hour.
	 *
	 * @param string[]     $dates The dates, `Y-m-d`, as `WPCPM_Mentor_Availability::date_string()` gives them.
	 * @param string       $time  The start time, `H:i`.
	 * @param DateTimeZone $zone  The mentor's clock.
	 * @param int          $now   The moment a date has to be after.
	 * @return array `starts` (timestamps, soonest first, empty when refused), `refused` (`when`,
	 *               `past`, `twice`, `many`, or '') and `date` (the date refused, or '').
	 */
	public static function plan_dates( array $dates, $time, DateTimeZone $zone, $now ) {
		if ( count( $dates ) > self::MAX_SERIES ) {
			return array(
				'starts'  => array(),
				'refused' => 'many',
				'date'    => '',
			);
		}

		$starts = array();
		$seen   = array();

		// The requested time as `format( 'H:i' )` prints it, so a time that arrives as `9:30` is
		// compared against `09:30` rather than refusing every date in the list.
		$parts  = explode( ':', (string) $time );
		$wanted = 2 === count( $parts ) ? sprintf( '%02d:%02d', (int) $parts[0], (int) $parts[1] ) : (string) $time;

		foreach ( $dates as $date ) {
			$date = (string) $date;

			if ( isset( $seen[ $date ] ) ) {
				return array(
					'starts'  => array(),
					'refused' => 'twice',
					'date'    => $date,
				);
			}

			$seen[ $date ] = true;
			$start         = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time, $zone );

			if ( false === $start ) {
				return array(
					'starts'  => array(),
					'refused' => 'when',
					'date'    => $date,
				);
			}

			// An hour the clocks jump over does not exist on that date in that zone, and
			// `createFromFormat()` rolls it forward rather than saying so: 02:30 on the day summer
			// time begins becomes 03:30, and the mentor would be told nothing (the final review of
			// 1.108.0). Refused as a date whose time this cannot use, named like the others.
			if ( $start->format( 'H:i' ) !== $wanted ) {
				return array(
					'starts'  => array(),
					'refused' => 'when',
					'date'    => $date,
				);
			}

			$start_ts = $start->getTimestamp();

			if ( $start_ts <= (int) $now ) {
				return array(
					'starts'  => array(),
					'refused' => 'past',
					'date'    => $date,
				);
			}

			$starts[] = $start_ts;
		}

		sort( $starts );

		return array(
			'starts'  => $starts,
			'refused' => '',
			'date'    => '',
		);
	}

	/**
	 * The repeat rules the planning form offers, the empty key for none (the design's section 12).
	 *
	 * @return array<string,string> Rule key to its label.
	 */
	public static function repeat_rules() {
		return array(
			''       => __( 'Does not repeat', 'wpcredits-program-manager' ),
			'week'   => __( 'Every week', 'wpcredits-program-manager' ),
			'2weeks' => __( 'Every two weeks', 'wpcredits-program-manager' ),
			'4weeks' => __( 'Every four weeks', 'wpcredits-program-manager' ),
			'month'  => __( 'Every month', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The dates a repeat rule makes after the first (the design's section 12, decisions 7 and 9).
	 *
	 * Dates only, on the mentor's calendar: the time goes on each of them in `plan_dates()`, which
	 * is what keeps a rule at its clock time across a change to or from summer time. `week`,
	 * `2weeks` and `4weeks` step by days; `month` keeps the weekday and its place in the month, so
	 * the second Tuesday stays the second Tuesday, and a first date in a fifth week takes the last
	 * such weekday of a month that has no fifth (decision 9).
	 *
	 * @param string       $first The first date, `Y-m-d`.
	 * @param string       $rule  `week`, `2weeks`, `4weeks` or `month`.
	 * @param int          $count Sessions in all, the first counted.
	 * @param DateTimeZone $zone  The mentor's calendar.
	 * @return string[] The `Y-m-d` dates after the first, `$count - 1` of them; empty for an unknown
	 *                  rule, a count below two or a first date that is not a date.
	 */
	public static function repeat_dates( $first, $rule, $count, DateTimeZone $zone ) {
		$days  = array(
			'week'   => 7,
			'2weeks' => 14,
			'4weeks' => 28,
			'month'  => 0,
		);
		$count = (int) $count;
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $first, $zone );

		if ( ! isset( $days[ $rule ] ) || $count < 2 || false === $start || $start->format( 'Y-m-d' ) !== (string) $first ) {
			return array();
		}

		$dates = array();

		if ( $days[ $rule ] > 0 ) {
			for ( $i = 1; $i < $count; ++$i ) {
				$dates[] = $start->modify( '+' . ( $i * $days[ $rule ] ) . ' days' )->format( 'Y-m-d' );
			}

			return $dates;
		}

		// Days 1 to 7 are a month's first such weekday, 8 to 14 its second, and so on; the fifth
		// exists in some months only, so it reads as the last, which is the fifth when there is one.
		$ordinals = array(
			1 => 'first',
			2 => 'second',
			3 => 'third',
			4 => 'fourth',
		);
		$place    = (int) ceil( (int) $start->format( 'j' ) / 7 );
		$which    = isset( $ordinals[ $place ] ) ? $ordinals[ $place ] : 'last';
		$weekday  = strtolower( $start->format( 'l' ) );

		for ( $i = 1; $i < $count; ++$i ) {
			$dates[] = $start->modify( 'first day of +' . $i . ' month' )->modify( $which . ' ' . $weekday . ' of this month' )->format( 'Y-m-d' );
		}

		return $dates;
	}

	/**
	 * The first of the starts whose session would overlap something the mentor already holds, or 0.
	 *
	 * @param int[]   $starts  Timestamps.
	 * @param int     $seconds How long each session runs.
	 * @param array[] $taken   What the mentor holds, as `WPCPM_Mentor_Calls::taken_spans()` answers it.
	 * @return int
	 */
	public static function first_clash( array $starts, $seconds, array $taken ) {
		foreach ( $starts as $start_ts ) {
			if ( WPCPM_Mentor_Calls::overlaps( (int) $start_ts, (int) $start_ts + (int) $seconds, $taken ) ) {
				return (int) $start_ts;
			}
		}

		return 0;
	}

	/**
	 * Create the sessions of a list of starts, and tag them as one series when there is more than one.
	 *
	 * Each is created exactly as a session planned alone is; the series tag is the first created
	 * ID, written to every one of them, the first included (the design's section 3). An insert
	 * that fails unmakes what was made before it, so all or nothing holds for the insert too.
	 *
	 * @param int          $mentor_id The mentor.
	 * @param int[]        $starts    Timestamps, soonest first.
	 * @param int          $minutes   The length of each.
	 * @param int          $capacity  The places of each.
	 * @param string       $topic     What it is about.
	 * @param DateTimeZone $zone      The mentor's clock, kept on each session.
	 * @return int[] The post IDs, in date order; empty when one could not be created.
	 */
	public static function create_sessions( $mentor_id, array $starts, $minutes, $capacity, $topic, DateTimeZone $zone ) {
		$created = array();

		foreach ( $starts as $start_ts ) {
			$start_ts = (int) $start_ts;

			// `private`, like every call: see `WPCPM_Mentor_Calls::register_post_type()`. A
			// `publish` row here handed out the mentor's login through `?author=N`. A slashed
			// copy, because core unslashes what it is handed and the topic was read unslashed.
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => WPCPM_Mentor_Calls::POST_TYPE,
						'post_status'  => 'private',
						'post_author'  => get_current_user_id(),
						'post_content' => $topic,
						'post_title'   => sprintf(
							/* translators: %s: session date and time. */
							__( 'Group session - %s', 'wpcredits-program-manager' ),
							wp_date( 'Y-m-d H:i', $start_ts )
						),
					)
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				foreach ( $created as $made ) {
					wp_delete_post( $made, true );
				}

				return array();
			}

			update_post_meta( $post_id, WPCPM_Mentor_Calls::META_START, $start_ts );
			update_post_meta( $post_id, WPCPM_Mentor_Calls::META_END, $start_ts + ( (int) $minutes * MINUTE_IN_SECONDS ) );
			update_post_meta( $post_id, WPCPM_Mentor_Calls::META_MENTOR, (int) $mentor_id );
			update_post_meta( $post_id, WPCPM_Mentor_Calls::META_CAPACITY, (int) $capacity );
			update_post_meta( $post_id, WPCPM_Mentor_Calls::META_ZONE, $zone->getName() );

			$created[] = (int) $post_id;
		}

		if ( count( $created ) > 1 ) {
			foreach ( $created as $post_id ) {
				update_post_meta( $post_id, self::META_SERIES, $created[0] );
			}
		}

		return $created;
	}

	/**
	 * Refuse a list of dates: with the words a lone session has always had for one date, and with
	 * the date named for a series, where the mentor has to find which of sixteen it was.
	 *
	 * `when` used to end here as "a session needs a date and a start time", which is not what had
	 * happened: every date has passed `date_string()` before `plan_dates()` reads it, so the only
	 * `when` left by then is a start time the clocks jump over on one of the dates. It gets words of
	 * its own, and the date named with them for a series (the final review of 1.109.0).
	 *
	 * A past or a clashing date is also the problem of the box that holds it, named in the site's
	 * date format, and what was typed is kept for the planner to be drawn from (1.123.58, CARD-04).
	 *
	 * @param string       $why   `when`, `past`, `twice`, `clash` or `many`.
	 * @param string       $date  The date refused, `Y-m-d`, or ''.
	 * @param int          $count How many dates the form carried.
	 * @param string       $form  The planner's kept form, `planner_form()`.
	 * @param array        $typed What was typed, `typed_plan()`.
	 * @param DateTimeZone $zone  The mentor's clock.
	 */
	private static function refuse_dates( $why, $date, $count, $form, array $typed, DateTimeZone $zone ) {
		$problems = array();

		if ( '' !== $date && in_array( $why, array( 'past', 'clash' ), true ) ) {
			$day   = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date, $zone );
			$named = false === $day ? (string) $date : wp_date( (string) get_option( 'date_format', 'Y-m-d' ), $day->getTimestamp() + 12 * HOUR_IN_SECONDS, $zone );

			$problems[ self::box_holding( $date, $typed ) ] = 'past' === $why
				? sprintf(
					/* translators: %s: the date, in the site's date format. */
					__( '%s is in the past. Choose a date from today on.', 'wpcredits-program-manager' ),
					$named
				)
				: sprintf(
					/* translators: %s: the date, in the site's date format. */
					__( '%s clashes with a session you already have. Choose another date or time.', 'wpcredits-program-manager' ),
					$named
				);
		}

		if ( $count < 2 ) {
			$alone = array(
				'when'  => 'session-gap',
				'past'  => 'session-past',
				'clash' => 'session-clash',
			);

			self::refuse_plan( $form, $typed, isset( $alone[ $why ] ) ? $alone[ $why ] : 'session-when', array(), $problems );
		}

		// The cap is named from its one constant, so the number cannot drift between the notice,
		// the count box's hint and the code (the final review of 1.109.0).
		if ( 'many' === $why ) {
			self::refuse_plan( $form, $typed, 'series-many', array( self::MAX_SERIES ), $problems );
		}

		self::refuse_plan( $form, $typed, 'series-' . $why, '' === $date ? array() : array( $date ), $problems );
	}

	/**
	 * The planner's kept form: what a refused plan keeps its typing under (1.123.58).
	 *
	 * @param int $mentor_id The mentor whose diary it plans.
	 * @return string
	 */
	private static function planner_form( $mentor_id ) {
		return 'planner:' . (int) $mentor_id;
	}

	/**
	 * What the planner posted, every field as typed, unslashed and not cleaned (1.123.58).
	 *
	 * @return array
	 */
	private static function typed_plan() {
		$typed = array();

		foreach ( array( 'date', 'repeat', 'repeat_count', 'time', 'minutes', 'capacity', 'topic' ) as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- `handle_create()` verifies the nonce first; kept as typed for the form's redraw, and escaped where it is drawn.
			if ( isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ) {
				$typed[ $field ] = wp_unslash( (string) $_POST[ $field ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above.
			}
		}

		$more = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		if ( isset( $_POST['more_dates'] ) && is_array( $_POST['more_dates'] ) ) {
			foreach ( array_values( wp_unslash( $_POST['more_dates'] ) ) as $box ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above.
				$more[] = is_scalar( $box ) ? (string) $box : '';
			}
		}

		$typed['more_dates'] = array_slice( $more, 0, self::MORE_BOXES );

		// A value longer than the store keeps is not kept at all, rather than kept cut.
		return array_filter(
			$typed,
			static function ( $value ) {
				return ! is_string( $value ) || mb_strlen( $value ) <= WPCPM_Flash::KEPT_MAX;
			}
		);
	}

	/**
	 * The id of one of the planner's extra date boxes.
	 *
	 * @param int $box Its place in the series, from 2.
	 * @return string
	 */
	private static function more_box_id( $box ) {
		return 'wpcpm-session-more-' . (int) $box;
	}

	/**
	 * The box a refused date was typed in: the first date's, an extra box, or, for a date the
	 * repeat rule made, the rule's.
	 *
	 * @param string $date  The date, `Y-m-d`.
	 * @param array  $typed What was typed.
	 * @return string The box's id.
	 */
	private static function box_holding( $date, array $typed ) {
		$date = (string) $date;

		if ( isset( $typed['date'] ) && WPCPM_Mentor_Availability::date_string( $typed['date'] ) === $date ) {
			return 'wpcpm-session-date';
		}

		foreach ( $typed['more_dates'] as $at => $box ) {
			if ( WPCPM_Mentor_Availability::date_string( $box ) === $date ) {
				return self::more_box_id( $at + 2 );
			}
		}

		return 'wpcpm-session-repeat';
	}

	/**
	 * Refuse a plan: keep what was typed and why each box was refused, then back with the message.
	 *
	 * @param string $form     The planner's kept form.
	 * @param array  $typed    What was typed.
	 * @param string $status   Message key.
	 * @param array  $args     The arguments its sentence takes, if any.
	 * @param array  $problems Box id => the sentence saying why it was refused.
	 */
	private static function refuse_plan( $form, array $typed, $status, array $args = array(), array $problems = array() ) {
		WPCPM_Flash::keep( $form, $typed, $problems );
		self::bounce( $status, $args );
	}

	/**
	 * Change a session that has already been announced.
	 *
	 * A mentor could cancel a session but not move it, so a room double-booked or a clash with a
	 * class meant canceling on everybody and asking them to join again. This is the same form
	 * as creating one, with the three rules an edit needs and a create does not.
	 *
	 * **Places may not fall below the people already on it.** Reducing capacity cannot be allowed
	 * to silently decide which student loses their place; the mentor removes somebody or keeps
	 * the places.
	 *
	 * **The clash test ignores this session.** Every session clashes with itself, so the check
	 * that stops two things starting at once has to be told which one is being moved.
	 *
	 * **Everybody on it is told, and their calendar is moved.** A session whose time changed
	 * without an invitation is worse than one that was canceled: the student has an entry that
	 * is now wrong and no reason to look again.
	 */
	public static function handle_edit() {
		$call_id   = isset( $_POST['session'] ) ? absint( wp_unslash( $_POST['session'] ) ) : 0;
		$call      = self::session( $call_id );
		$mentor_id = null === $call ? 0 : (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true );

		// The same gate as creating one: the mentor themselves, or a program manager acting for
		// them. Read from the session rather than from the form, so a posted mentor ID decides
		// nothing, and asked before the nonce (SESSIONS-14). A session that is gone has no mentor
		// to ask about, and is answered once the nonce has passed.
		if ( null !== $call && ! WPCPM_Mentor_Availability::user_can_edit( $mentor_id ) ) {
			wp_die( esc_html__( 'You cannot change that session.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_EDIT . '_' . $call_id );

		if ( null === $call ) {
			self::bounce( 'session-gone' );
		}

		$date     = isset( $_POST['date'] ) ? WPCPM_Mentor_Availability::date_string( sanitize_text_field( wp_unslash( $_POST['date'] ) ) ) : '';
		$time     = isset( $_POST['time'] ) ? WPCPM_Mentor_Availability::time_string( sanitize_text_field( wp_unslash( $_POST['time'] ) ) ) : '';
		$minutes  = isset( $_POST['minutes'] ) ? absint( wp_unslash( $_POST['minutes'] ) ) : 0;
		$capacity = isset( $_POST['capacity'] ) ? absint( wp_unslash( $_POST['capacity'] ) ) : 0;
		$topic    = isset( $_POST['topic'] ) ? sanitize_textarea_field( wp_unslash( $_POST['topic'] ) ) : '';
		$topic    = trim( mb_substr( $topic, 0, WPCPM_Mentor_Calls::MAX_TOPIC ) );

		if ( '' === $date || '' === $time ) {
			self::bounce( 'session-when' );
		}

		if ( $minutes < self::MIN_MINUTES || $minutes > self::MAX_MINUTES ) {
			self::bounce( 'session-length' );
		}

		if ( $capacity < self::MIN_CAPACITY || $capacity > self::MAX_CAPACITY ) {
			self::bounce( 'session-capacity' );
		}

		$zone  = WPCPM_Mentor_Availability::timezone( WPCPM_Mentor_Availability::get( $mentor_id )['timezone'] );
		$start = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time, $zone );

		if ( false === $start ) {
			self::bounce( 'session-when' );
		}

		// An hour the clocks jump over does not exist on that date in that zone, and
		// `createFromFormat()` rolls it forward rather than saying so: the session would be moved
		// an hour late with nobody told, the trap planning one refuses (the re-review of 1.109.0's
		// fix wave; 1.109.1). `time_string()` answers `H:i`, so the two compare as printed.
		if ( $start->format( 'H:i' ) !== $time ) {
			self::bounce( 'session-gap' );
		}

		$start_ts = $start->getTimestamp();

		if ( $start_ts <= time() ) {
			self::bounce( 'session-past' );
		}

		// The same lock a booking and a planning take: the diary is read for a clash and the
		// session is moved from what it said, and a booking on this mentor could win that instant
		// in between (the re-review of 1.109.0's fix wave; 1.109.1).
		if ( ! WPCPM_Mentor_Calls::lock_for( $mentor_id ) ) {
			self::bounce( 'busy' );
		}

		// The session and the students on it, read under the lock and from the table rather than
		// from the copy read above. A join landing between the page and the lock was not seen, and
		// left more students than places (the deep check of 1.109.1, SESSIONS-9); a cancellation
		// landing there was moved anyway, and its invitation put the canceled session back in every
		// student's calendar (the same race as SESSIONS-5's).
		WPCPM_Mentor_Calls::forget_cached( $call->ID );

		$call = self::session( $call->ID );

		if ( null === $call ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor_id );
			self::bounce( 'session-gone' );
		}

		$facts = WPCPM_Mentor_Calls::details( $call );
		$taken = count( $facts['attendees'] );

		if ( $capacity < $taken ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor_id );
			self::bounce( 'session-shrink' );
		}

		$end_ts    = $start_ts + ( $minutes * MINUTE_IN_SECONDS );
		$was_start = (int) $facts['start'];
		$was_end   = (int) $facts['end'];

		// Only when the time actually moved. Correcting a typo in the topic should not put an
		// email in front of everybody on the session, and a calendar that gets an update for an
		// event that did not change teaches people to ignore the next one.
		$moved = $start_ts !== $was_start || $end_ts !== $was_end;

		// Anything else of this mentor's running at any moment of the new time, tested as overlap
		// rather than as a shared start (SESSIONS-4). The session being moved is left out of the
		// read, since every session overlaps itself. Only a change of the time is tested: a session
		// that already overlaps something, as one planned before the span rule may, refused every
		// change of its topic or its places otherwise (the fix round of SESSIONS-4).
		if ( $moved && self::clashes_with_another( $mentor_id, $start_ts, $end_ts, $call->ID ) ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor_id );
			self::bounce( 'session-clash' );
		}

		// A slashed copy, as `create_sessions()` writes one: the topic was read unslashed.
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $call->ID,
					'post_content' => $topic,
					'post_title'   => sprintf(
						/* translators: %s: session date and time. */
						__( 'Group session - %s', 'wpcredits-program-manager' ),
						wp_date( 'Y-m-d H:i', $start_ts )
					),
				)
			)
		);

		update_post_meta( $call->ID, WPCPM_Mentor_Calls::META_START, $start_ts );
		update_post_meta( $call->ID, WPCPM_Mentor_Calls::META_END, $end_ts );
		update_post_meta( $call->ID, WPCPM_Mentor_Calls::META_CAPACITY, $capacity );
		update_post_meta( $call->ID, WPCPM_Mentor_Calls::META_ZONE, $zone->getName() );

		$revision = 0;

		if ( $moved ) {
			// Under the lock still, so two changes pressed at once cannot count the same revision,
			// which a calendar would then ignore.
			$revision = self::next_revision( $call->ID );

			// The reminder sweep marks a session it has reminded and never reads it again, so a
			// session moved after its reminder went out was never reminded before the new time
			// (the deep check of 1.109.1, SESSIONS-10). The mark goes with the old time.
			delete_post_meta( $call->ID, WPCPM_Mentor_Calls::META_REMINDED );
		}

		// Released once the session and its revision are written and before anybody is written
		// to: every path from here redirects and ends the request, and a lock left behind would
		// close the mentor's calendar until it timed out.
		WPCPM_Mentor_Calls::unlock_for( $mentor_id );

		if ( $moved ) {
			WPCPM_Mentor_Calls::notify_session_moved( $call->ID, $was_start, $revision );
		}

		self::bounce( 'session-updated', $moved ? WPCPM_Mentor_Days_Away::planned_args( $mentor_id, array( $start_ts ) ) : array() );
	}

	/**
	 * Whether anything else of this mentor's runs at any moment of a proposed time.
	 *
	 * For an edit the session being moved has to be discounted, or it would clash with itself, so
	 * the diary is read without it and the rest tested for overlap: a change onto a time another
	 * call runs through, starting at another minute, used to be accepted (SESSIONS-4).
	 *
	 * @param int $mentor_id The mentor.
	 * @param int $start_ts  The proposed start.
	 * @param int $end_ts    The proposed end.
	 * @param int $except    The session being moved.
	 * @return bool
	 */
	private static function clashes_with_another( $mentor_id, $start_ts, $end_ts, $except ) {
		return WPCPM_Mentor_Calls::overlaps( $start_ts, $end_ts, WPCPM_Mentor_Calls::taken_spans( $mentor_id, $start_ts, $end_ts, (int) $except ) );
	}

	/*
	 * Joining and leaving
	 * --------------------------------------------------------------------
	 */

	/**
	 * Join a session.
	 */
	public static function handle_join() {
		// Before the nonce: a student whose login lapsed while the page sat open is told to log in,
		// not that the link has expired (the deep check of 1.109.1, SURFACES-4).
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Log in to join a session.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_JOIN );

		$student_id = self::acting_student();
		$call       = self::session( isset( $_POST['session'] ) ? absint( wp_unslash( $_POST['session'] ) ) : 0 );

		if ( null === $call ) {
			self::bounce( 'session-gone' );
		}

		$mentor = get_user_by( 'id', (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) );

		// Their own mentor's session and nobody else's, checked on the server rather than trusted
		// from the form - the session ID is a number anybody could change.
		$theirs = WPCPM_Mentor_Calls::mentor_for_student( $student_id );

		if ( ! $mentor instanceof WP_User || ! $theirs instanceof WP_User || (int) $theirs->ID !== (int) $mentor->ID ) {
			self::bounce( 'session-not-yours' );
		}

		if ( self::has_joined( $call->ID, $student_id ) ) {
			self::bounce( 'session-already' );
		}

		// Joining is limited by the session's places, not by the mentor's per-student limit, which
		// counts one-to-one calls since 1.107.1 (a mentor asked to leave every session she runs open
		// to all her students), and it has a time of its own, so the mentor's published hours are not
		// asked either. The other reasons a student cannot book - no mentor, time on the program
		// finished - still hold, and neither can change between here and the lock, so they are read once.
		if ( '' !== WPCPM_Mentor_Calls::why_not_bookable( $student_id, $mentor, false ) ) {
			self::bounce( 'blocked' );
		}

		// The same lock the one-to-one booking takes, for the same reason: two students racing for
		// the last place would both read "one place left" and both take it.
		if ( ! WPCPM_Mentor_Calls::lock_for( $mentor->ID ) ) {
			self::bounce( 'busy' );
		}

		// Read again under the lock, from the table rather than from the copy read above: a
		// cancellation landing between the page and the lock left the student on a canceled
		// session with an invitation and no cancellation (the deep check of 1.109.1, SESSIONS-5).
		WPCPM_Mentor_Calls::forget_cached( $call->ID );

		if ( null === self::session( $call->ID ) ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor->ID );
			self::bounce( 'session-gone' );
		}

		// A second press of the same Join lands here after the first took the place: nothing is
		// added, so nothing is raised and nobody is sent a second invitation. Asked before the room,
		// since the first press may have taken the last place, and the student then on it was told
		// the session is full (the fix round of SESSIONS-3).
		if ( self::has_joined( $call->ID, $student_id ) ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor->ID );
			self::bounce( 'session-already' );
		}

		if ( ! WPCPM_Mentor_Calls::has_room( $call->ID ) ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor->ID );
			self::bounce( 'session-full' );
		}

		// The attendance is written under the student's record's lock (`add_attendee()`): a record
		// being erased, or erased, is not added, and the student is told why.
		$why = '';

		if ( ! WPCPM_Mentor_Calls::add_attendee( $call->ID, $student_id, WPCPM_Mentor_Calls::student_record( $student_id ), $why ) && '' !== $why ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor->ID );
			self::bounce( $why );
		}

		// Raised with the join, so the invitation outranks a cancellation the student was sent for
		// this session before, and the mentor's copy outranks the last join's (SESSIONS-3).
		$revision = self::next_revision( $call->ID );

		WPCPM_Mentor_Calls::unlock_for( $mentor->ID );

		WPCPM_Mentor_Calls::notify_joined( $call->ID, $mentor, get_user_by( 'id', $student_id ), $revision );

		self::bounce( 'session-joined' );
	}

	/**
	 * The sessions of a series a student may still take: the ones they are not on that have a place.
	 *
	 * Read again under the booking lock before anything is taken, since a place can go between
	 * the page and the press (the design's section 5).
	 *
	 * @param WP_Post[] $sessions   The series' upcoming sessions, soonest first.
	 * @param int       $student_id The student.
	 * @return array `take` (WP_Post[]), `full` (how many had no place, a session that has started
	 *               among them) and `on` (how many they are on). A session canceled since the list
	 *               was read is in none of the three.
	 */
	public static function joinable( array $sessions, $student_id ) {
		$take = array();
		$full = 0;
		$on   = 0;

		foreach ( $sessions as $session ) {
			// The list is read before the lock and this under it, so a session canceled in between
			// is still in the list; its status is read here, and a canceled session is neither a
			// place nor a full one (the deep check of 1.109.1, SESSIONS-5).
			if ( 'private' !== get_post_status( $session->ID ) ) {
				continue;
			}

			if ( self::has_joined( $session->ID, $student_id ) ) {
				++$on;
				continue;
			}

			// A session under way is a place nobody can take, as the single Join's `session()` guard
			// says (the final review of 1.108.0): the upcoming query keeps a session for an hour
			// after it starts so a late student still finds the link, and Join all must not put
			// anybody on it. The predicate is `session()`'s own, so the two rules cannot drift.
			if ( (int) get_post_meta( $session->ID, WPCPM_Mentor_Calls::META_START, true ) <= time() ) {
				++$full;
				continue;
			}

			if ( ! WPCPM_Mentor_Calls::has_room( $session->ID ) ) {
				++$full;
				continue;
			}

			$take[] = $session;
		}

		return array(
			'take' => $take,
			'full' => $full,
			'on'   => $on,
		);
	}

	/**
	 * What a student could still join, for the rows of their Overview (1.123.160): the sessions of their own mentor
	 * that are ahead, that they are not on and that still have a place. Nobody is emailed when a session is planned.
	 *
	 * A series is one entry, the next of its sessions they could join. A student whom Join would refuse
	 * (`handle_join()`) is offered nothing, so no row leads to a refusal.
	 *
	 * @param WP_Post[] $sessions   The sessions the student's card lists, `for_student()`, soonest first.
	 * @param int       $student_id The student.
	 * @return array[] Each `id`, `name` ('' for a session with nothing written about it), `start`, `end` and
	 *                 `series` (whether it is the next of a series).
	 */
	public static function to_join( array $sessions, int $student_id ): array {
		$mentor = WPCPM_Mentor_Calls::mentor_for_student( $student_id );

		if ( ! $mentor instanceof WP_User || '' !== WPCPM_Mentor_Calls::why_not_bookable( $student_id, $mentor, false ) ) {
			return array();
		}

		$theirs = array();

		foreach ( $sessions as $session ) {
			if ( (int) get_post_meta( $session->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) === (int) $mentor->ID ) {
				$theirs[] = $session;
			}
		}

		$open = array();

		foreach ( self::grouped( $theirs ) as $group ) {
			$take = self::joinable( $group['sessions'], $student_id )['take'];

			if ( array() === $take ) {
				continue;
			}

			$facts  = WPCPM_Mentor_Calls::details( $take[0] );
			$open[] = array(
				'id'     => (int) $take[0]->ID,
				'name'   => self::name_of( (string) $facts['topic'] ),
				'start'  => (int) $facts['start'],
				'end'    => (int) $facts['end'],
				'series' => $group['series'] > 0,
			);
		}

		return $open;
	}

	/**
	 * A session's name: the first line of what it is about, cut where a line of a list would run on.
	 *
	 * @param string $topic What the mentor wrote.
	 * @return string Plain text, or '' for a session with nothing written about it.
	 */
	private static function name_of( string $topic ): string {
		$name = trim( (string) strtok( trim( $topic ), "\r\n" ) );

		return mb_strlen( $name ) > self::NAME_LENGTH ? rtrim( mb_substr( $name, 0, self::NAME_LENGTH ) ) . "\u{2026}" : $name;
	}

	/**
	 * Join every session of a series that has a place (the design's decision 2, 1.108.0).
	 *
	 * The guards a single join has, then the lock the one-to-one booking takes, and under it the
	 * sessions are read again: a full one is skipped and counted, one the student is on is left
	 * alone, the rest are taken. One message each to the student and the mentor holds every
	 * session taken, in one calendar file.
	 */
	public static function handle_join_series() {
		// Before the nonce, as a single join asks it (SURFACES-4).
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Log in to join a session.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_JOIN_SERIES );

		$student_id = self::acting_student();
		$series_id  = isset( $_POST['series'] ) ? absint( wp_unslash( $_POST['series'] ) ) : 0;
		$sessions   = self::series_members( $series_id );

		if ( array() === $sessions ) {
			self::bounce( 'session-gone' );
		}

		$mentor = get_user_by( 'id', (int) get_post_meta( $sessions[0]->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) );
		$theirs = WPCPM_Mentor_Calls::mentor_for_student( $student_id );

		if ( ! $mentor instanceof WP_User || ! $theirs instanceof WP_User || (int) $theirs->ID !== (int) $mentor->ID ) {
			self::bounce( 'session-not-yours' );
		}

		// The reasons a student cannot book at all, the per-student limit left out: a session's
		// places are its own limit (1.107.1).
		if ( '' !== WPCPM_Mentor_Calls::why_not_bookable( $student_id, $mentor, false ) ) {
			self::bounce( 'blocked' );
		}

		if ( ! WPCPM_Mentor_Calls::lock_for( $mentor->ID ) ) {
			self::bounce( 'busy' );
		}

		// Every session is read again under the lock, from the table rather than from the copies
		// read above, so a place taken or a session canceled in between is seen (SESSIONS-5).
		foreach ( $sessions as $session ) {
			WPCPM_Mentor_Calls::forget_cached( $session->ID );
		}

		$plan = self::joinable( $sessions, $student_id );

		// How many of the series' sessions still stand: one canceled since the list was read is in
		// none of the plan's counts, and the message must not count it either.
		$standing = count( $plan['take'] ) + $plan['full'] + $plan['on'];

		if ( array() === $plan['take'] ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor->ID );
			self::bounce( 'series-nothing' );
		}

		$record    = WPCPM_Mentor_Calls::student_record( $student_id );
		$taken     = array();
		$revisions = array();

		// Counted from what `add_attendee()` says it did, not from what was planned (the final
		// review of 1.108.0): it refuses a student already on the session, and a message naming a
		// place that was not taken would send a calendar file that does not match the list. Each
		// session taken has its own version raised, which its event in the file carries (SESSIONS-3).
		// A session refused under the student's record's lock (a record being erased, or erased, or
		// a lock held elsewhere) ends the press there: the sessions taken before it stand and are
		// sent, and the student is told why.
		$why = '';

		foreach ( $plan['take'] as $session ) {
			if ( WPCPM_Mentor_Calls::add_attendee( $session->ID, $student_id, $record, $why ) ) {
				$taken[]                         = (int) $session->ID;
				$revisions[ (int) $session->ID ] = self::next_revision( $session->ID );
			}

			if ( '' !== $why ) {
				break;
			}
		}

		WPCPM_Mentor_Calls::unlock_for( $mentor->ID );

		if ( array() !== $taken || '' === $why ) {
			WPCPM_Mentor_Calls::notify_joined_series( $taken, $mentor, get_user_by( 'id', $student_id ), $revisions );
		}

		if ( '' !== $why ) {
			self::bounce( $why );
		}

		if ( $plan['full'] > 0 ) {
			self::bounce( 'series-joined-some', array( count( $taken ) + $plan['on'], $standing, $plan['full'] ) );
		}

		// "All N" is how many the student is on, which is what this press took plus what they were
		// already on, and not how many the series holds (the final review of 1.108.0).
		self::bounce( 'series-joined', array( count( $taken ) + $plan['on'] ) );
	}

	/**
	 * Leave a session.
	 *
	 * Leaving is not canceling. The session goes on for everybody else, so only the person
	 * leaving is told - and the place they free goes straight back.
	 */
	public static function handle_leave() {
		// Before the nonce, as joining asks it (SURFACES-4).
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Log in to leave a session.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_LEAVE );

		$student_id = self::acting_student();
		$call       = self::session( isset( $_POST['session'] ) ? absint( wp_unslash( $_POST['session'] ) ) : 0 );

		if ( null === $call || ! self::has_joined( $call->ID, $student_id ) ) {
			self::bounce( 'session-gone' );
		}

		$outcome = self::take_off( $call->ID, $student_id );

		self::bounce( '' === $outcome ? 'session-left' : $outcome );
	}

	/**
	 * Take a student off a session under its mentor's booking lock, and send them the file that
	 * takes it out of their calendar.
	 *
	 * Under the lock because a join, a change and a cancellation of the same session each read and
	 * write who is on it, and a leave landing between one of them and its write was not seen (the
	 * deep check of 1.109.1, SESSIONS-5). What is decided on is read again once the lock is held:
	 * the session still open, and the student still on it.
	 *
	 * @param int  $call_id    Session post ID.
	 * @param int  $student_id The student.
	 * @param bool $repaired   Whether the students sync is taking them off, their pairing having
	 *                         settled on a new mentor, so the mail says so (SESSIONS-7).
	 * @return string '' once they are off it; `busy` when the lock is held; `session-gone` when the
	 *                session is no longer open or they are not on it.
	 */
	private static function take_off( $call_id, $student_id, $repaired = false ) {
		$call_id    = (int) $call_id;
		$student_id = (int) $student_id;
		$mentor_id  = (int) get_post_meta( $call_id, WPCPM_Mentor_Calls::META_MENTOR, true );

		if ( ! WPCPM_Mentor_Calls::lock_for( $mentor_id ) ) {
			return 'busy';
		}

		WPCPM_Mentor_Calls::forget_cached( $call_id );

		if ( null === self::session( $call_id ) || ! self::has_joined( $call_id, $student_id ) ) {
			WPCPM_Mentor_Calls::unlock_for( $mentor_id );

			return 'session-gone';
		}

		WPCPM_Mentor_Calls::remove_attendee( $call_id, $student_id, WPCPM_Mentor_Calls::student_record( $student_id ) );

		// Raised with the leave, so the cancellation outranks every invitation and move the student
		// was sent for this session (SESSIONS-3).
		$revision = self::next_revision( $call_id );

		// Released before anybody is written to, as every other press does: a lock left behind
		// would close the mentor's calendar until it timed out.
		WPCPM_Mentor_Calls::unlock_for( $mentor_id );

		WPCPM_Mentor_Calls::notify_left( $call_id, $student_id, $revision, $repaired );

		return '';
	}


	/**
	 * Write one note against everybody who attended a session.
	 */
	public static function handle_note() {
		$call_id = isset( $_POST['session'] ) ? absint( wp_unslash( $_POST['session'] ) ) : 0;
		$call    = get_post( $call_id );

		if ( ! $call instanceof WP_Post || WPCPM_Mentor_Calls::POST_TYPE !== $call->post_type ) {
			wp_die( esc_html__( 'That session does not exist.', 'wpcredits-program-manager' ), 404 );
		}

		$mentor_id = (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_MENTOR, true );

		// The mentor whose session it is, or a program manager. `add_for_records()` checks access to
		// every attendee as well, so this is the outer of two gates rather than the only one. Asked
		// before the nonce (SESSIONS-14).
		if ( ! WPCPM_Mentor_Availability::user_can_edit( $mentor_id ) ) {
			wp_die( esc_html__( 'You cannot add notes for that session.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( self::ACTION_NOTE . '_' . $call_id );

		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';

		$saved = WPCPM_Mentor_Notes::add_for_records(
			$call->ID,
			trim( mb_substr( $note, 0, WPCPM_Mentor_Notes::MAX_LENGTH ) ),
			WPCPM_Mentor_Calls::attendee_records( $call->ID )
		);

		// A note refused for somebody on the session says so, in the words the refusal carries,
		// rather than as the one flash every failure shared (the deep check of 1.109.1, SESSIONS-7).
		if ( is_wp_error( $saved ) ) {
			self::bounce( 'wpcpm_note_denied' === $saved->get_error_code() ? 'session-note-denied' : 'session-note-failed' );
		}

		self::bounce( 'session-noted' );
	}

	/*
	 * Rendering
	 * --------------------------------------------------------------------
	 */

	/**
	 * The mentor's own panel: what is coming, and the form to announce another.
	 *
	 * @param WP_User $mentor The mentor.
	 */
	public static function render_mentor_panel( WP_User $mentor ) {
		if ( self::parts() ) {
			self::render_mentor_panel_parts( $mentor );

			return;
		}

		$sessions = self::for_mentor( $mentor->ID );
		$zone     = WPCPM_Mentor_Availability::viewer_timezone( $mentor->ID );

		echo '<div class="wpcpm-sessions">';

		printf(
			'<h3 class="wpcpm-calls__heading">%1$s <span class="wpcpm-calls__count">%2$s</span></h3>',
			esc_html__( 'Group sessions', 'wpcredits-program-manager' ),
			esc_html( number_format_i18n( count( $sessions ) ) )
		);

		if ( empty( $sessions ) ) {
			printf(
				'<p class="wpcpm-calls__empty">%s</p>',
				esc_html__( 'No sessions planned.', 'wpcredits-program-manager' )
			);
		} else {
			echo '<ul class="wpcpm-sessions__list">';

			foreach ( self::grouped( $sessions ) as $group ) {
				if ( $group['series'] > 0 ) {
					self::render_series( $group['sessions'], $zone, true );
				} else {
					self::render_session_row( $group['sessions'][0], $zone, true );
				}
			}

			echo '</ul>';
		}

		echo '</div>';
	}

	/**
	 * The mentor's controls on one session: who has joined, the note for them, the change and the cancel.
	 *
	 * What a row of the sessions list holds besides its time and places, for a row that draws those itself.
	 *
	 * @param WP_Post $session The session.
	 * @param array   $facts   From `WPCPM_Mentor_Calls::details()`.
	 */
	public static function render_mentor_controls( WP_Post $session, array $facts ): void {
		if ( self::parts() ) {
			self::render_mentor_controls_parts( $session, $facts );

			return;
		}

		self::render_attendees( $facts );
		self::render_note_form( $session, $facts );
		self::render_mentor_actions( $session, $facts );
	}

	/**
	 * The panel that plans one, for the column beside the diary.
	 *
	 * Split from the list on purpose: what is in the calendar reads down the left with the booked
	 * calls, and the two controls that change the calendar - the hours, and this - sit together on
	 * the right. The explanation travels with the control rather than with the list, because it
	 * describes what pressing it does.
	 *
	 * @param WP_User $mentor The mentor whose sessions these are.
	 */
	public static function render_mentor_planner( WP_User $mentor ) {
		if ( self::parts() ) {
			self::render_mentor_planner_parts( $mentor );

			return;
		}

		$settings = WPCPM_Mentor_Availability::get( $mentor->ID );

		echo '<div class="wpcpm-sessions wpcpm-sessions--planner">';

		self::render_create_form( $mentor, $settings );

		printf(
			'<p class="wpcpm-calls__intro">%s</p>',
			esc_html__( 'An open session your students can join, at a time you choose. It also blocks that time from one-to-one booking, so nobody books you privately over it.', 'wpcredits-program-manager' )
		);

		echo '</div>';
	}

	/**
	 * The form a mentor announces a session with.
	 *
	 * @param WP_User $mentor   The mentor.
	 * @param array   $settings Their availability settings, for the timezone the times mean.
	 */
	private static function render_create_form( WP_User $mentor, array $settings ) {
		$zone = WPCPM_Mentor_Availability::timezone( $settings['timezone'] );

		// A refused plan comes back open, every box as it was typed and the refused date marked at
		// its own box (1.123.58, CARD-04).
		$kept     = WPCPM_Flash::kept( self::planner_form( $mentor->ID ) );
		$typed    = $kept['values'];
		$problems = $kept['problems'];
		$value    = static function ( $field, $fallback = '' ) use ( $typed ) {
			return isset( $typed[ $field ] ) && is_scalar( $typed[ $field ] ) ? (string) $typed[ $field ] : (string) $fallback;
		};
		$marks    = static function ( $id, $hint = '' ) use ( $problems ) {
			$sentence = isset( $problems[ $id ] ) ? (string) $problems[ $id ] : '';

			if ( '' === $sentence ) {
				return '' === $hint ? '' : ' aria-describedby="' . esc_attr( $hint ) . '"';
			}

			return WPCPM_Form_Errors::attrs( $id, $sentence, $hint );
		};
		$problem  = static function ( $id ) use ( $problems ) {
			return isset( $problems[ $id ] ) ? WPCPM_Form_Errors::problem( $id, (string) $problems[ $id ] ) : '';
		};

		printf( '<details class="wpcpm-sessions__new"%s>', array() !== $typed || array() !== $problems ? ' open' : '' );
		printf(
			'<summary class="wpcpm-sessions__new-toggle">%s</summary>',
			esc_html__( 'Plan a group session', 'wpcredits-program-manager' )
		);

		printf(
			'<form class="wpcpm-sessions__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Creating…', 'wpcredits-program-manager' )
		);

		wp_nonce_field( self::ACTION_CREATE );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_CREATE ) );
		printf( '<input type="hidden" name="mentor" value="%d" />', (int) $mentor->ID );

		if ( array() !== $problems ) {
			$fields = array(
				'wpcpm-session-date'   => array(
					'id'    => 'wpcpm-session-date',
					'label' => __( 'Date', 'wpcredits-program-manager' ),
				),
				'wpcpm-session-repeat' => array(
					'id'    => 'wpcpm-session-repeat',
					'label' => __( 'Repeat', 'wpcredits-program-manager' ),
				),
			);

			for ( $box = 2; $box <= self::MORE_BOXES + 1; ++$box ) {
				$fields[ self::more_box_id( $box ) ] = array(
					'id'    => self::more_box_id( $box ),
					/* translators: %d: the date's place in the series, from 2. */
					'label' => sprintf( __( 'Date %d', 'wpcredits-program-manager' ), $box ),
				);
			}

			echo WPCPM_Form_Errors::summary( $problems, $fields, array( 'level' => 4 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.
		}

		// Where the call's link comes from (1.123.99, WordPress/WPCredits issue 309): a mentor looked in this form for the
		// place to add it. There is one link for all of a mentor's calls, set beside their hours; the line says so over
		// the first field, and says it differently to a mentor who has set none. The link itself is not printed here.
		printf(
			'<p class="wpcpm-field__hint wpcpm-sessions__link">%s</p>',
			'' !== ( isset( $settings['meeting_url'] ) ? (string) $settings['meeting_url'] : '' )
				? esc_html__( 'The link to the call is the one in Where we meet, under Your availability for calls. A session has no link of its own.', 'wpcredits-program-manager' )
				: esc_html__( 'You have not set a meeting link yet. Add one in Where we meet, under Your availability for calls, so the students who join get it. A session has no link of its own.', 'wpcredits-program-manager' )
		);

		printf(
			'<p class="wpcpm-field"><label for="wpcpm-session-date">%1$s</label>'
				. '<input type="date" id="wpcpm-session-date" name="date"%2$s required%3$s />%4$s</p>',
			esc_html__( 'Date', 'wpcredits-program-manager' ),
			'' === $value( 'date' ) ? '' : ' value="' . esc_attr( $value( 'date' ) ) . '"',
			$marks( 'wpcpm-session-date' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::attrs() or here.
			$problem( 'wpcpm-session-date' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::problem().
		);

		// A repeat rule (the design's section 12): the rule makes the dates after the first, the
		// boxes below stay for odd ones. The count box says what its bounds are, and the hint says
		// that the first date counts.
		echo '<p class="wpcpm-field wpcpm-sessions__repeat">';
		printf( '<label for="wpcpm-session-repeat">%s</label>', esc_html__( 'Repeat', 'wpcredits-program-manager' ) );
		printf(
			'<select id="wpcpm-session-repeat" name="repeat"%s>',
			$marks( 'wpcpm-session-repeat' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::attrs() or here.
		);

		foreach ( self::repeat_rules() as $rule => $label ) {
			printf(
				'<option value="%1$s"%3$s>%2$s</option>',
				esc_attr( $rule ),
				esc_html( $label ),
				'' !== $rule && (string) $rule === $value( 'repeat' ) ? ' selected="selected"' : ''
			);
		}

		echo '</select>';
		printf( '<label for="wpcpm-session-repeat-count">%s</label>', esc_html__( 'Sessions', 'wpcredits-program-manager' ) );
		// `data-wpcpm-needs`: the forms script requires the box, and opens it, only while a rule
		// is chosen, so a first press with a rule and no count is stopped in the browser rather
		// than bounced into an emptied form (the owner, 15 September 2026). With JavaScript off
		// the box is open and optional, and the handler refuses a rule without a count as before.
		printf(
			'<input type="number" id="wpcpm-session-repeat-count" name="repeat_count" min="2" max="%d" step="1" aria-describedby="wpcpm-sessions-repeat-hint" data-wpcpm-needs="repeat"%s />',
			(int) self::MAX_SERIES,
			'' === $value( 'repeat_count' ) ? '' : ' value="' . esc_attr( $value( 'repeat_count' ) ) . '"'
		);
		printf(
			'<span class="wpcpm-field__hint" id="wpcpm-sessions-repeat-hint">%s</span>',
			esc_html(
				sprintf(
					/* translators: %d: how many sessions a series holds at most. */
					__( 'Counting the first date. Up to %d. The box opens once a rule is picked.', 'wpcredits-program-manager' ),
					(int) self::MAX_SERIES
				)
			)
		);
		echo $problem( 'wpcpm-session-repeat' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::problem().
		echo '</p>';

		// More dates, for a series (the design's decision 1): the same time, length, places and
		// topic for every one, an empty box passed over. Eight boxes; a longer series comes from
		// the repeat rule (the design's section 12), and the whole list stops at `MAX_SERIES`.
		echo '<fieldset class="wpcpm-field wpcpm-sessions__more">';
		printf( '<legend>%s</legend>', esc_html__( 'More dates', 'wpcredits-program-manager' ) );

		// Each box says which date it is and nothing else, so the sentence below is named as their
		// description: a screen reader that reads "Date 5" alone would never reach the one place
		// that says an empty box is fine (the final review of 1.108.0).
		$more_typed = isset( $typed['more_dates'] ) && is_array( $typed['more_dates'] ) ? array_values( $typed['more_dates'] ) : array();
		$more_said  = '';

		for ( $more = 2; $more <= self::MORE_BOXES + 1; ++$more ) {
			$box_id   = self::more_box_id( $more );
			$box_held = isset( $more_typed[ $more - 2 ] ) && is_scalar( $more_typed[ $more - 2 ] ) ? (string) $more_typed[ $more - 2 ] : '';

			// Each box has an id of its own, for the summary to link to a refused one (1.123.58).
			printf(
				'<input type="date" id="%1$s" name="more_dates[]"%2$s aria-label="%3$s"%4$s />',
				esc_attr( $box_id ),
				'' === $box_held ? '' : ' value="' . esc_attr( $box_held ) . '"',
				/* translators: %d: the date's place in the series, from 2. */
				esc_attr( sprintf( __( 'Date %d', 'wpcredits-program-manager' ), $more ) ),
				$marks( $box_id, 'wpcpm-sessions-more-hint' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::attrs() or here.
			);

			$more_said .= $problem( $box_id );
		}

		echo $more_said; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::problem().

		printf(
			'<span class="wpcpm-field__hint" id="wpcpm-sessions-more-hint">%s</span>',
			esc_html__( 'Leave the ones you do not need empty. The same time, length, places and topic apply to every date.', 'wpcredits-program-manager' )
		);
		echo '</fieldset>';

		printf(
			'<p class="wpcpm-field"><label for="wpcpm-session-time">%1$s</label>'
				. '<input type="time" id="wpcpm-session-time" name="time"%3$s required />'
				. '<span class="wpcpm-field__hint">%2$s</span></p>',
			esc_html__( 'Start time', 'wpcredits-program-manager' ),
			esc_html(
				sprintf(
					/* translators: %s: timezone name, e.g. Europe/Riga. */
					__( 'In your own timezone, %s. Your students see it in theirs.', 'wpcredits-program-manager' ),
					WPCPM_Mentor_Availability::zone_label( $zone->getName() )
				)
			),
			'' === $value( 'time' ) ? '' : ' value="' . esc_attr( $value( 'time' ) ) . '"'
		);

		printf(
			'<p class="wpcpm-field"><label for="wpcpm-session-minutes">%1$s</label>'
				. '<input type="number" id="wpcpm-session-minutes" name="minutes" value="%4$s" min="%2$d" max="%3$d" step="%2$d" required /></p>',
			esc_html__( 'Length in minutes', 'wpcredits-program-manager' ),
			(int) self::MIN_MINUTES,
			(int) self::MAX_MINUTES,
			esc_attr( $value( 'minutes', '60' ) )
		);

		printf(
			'<p class="wpcpm-field"><label for="wpcpm-session-capacity">%1$s</label>'
				. '<input type="number" id="wpcpm-session-capacity" name="capacity" value="%5$s" min="%2$d" max="%3$d" required />'
				. '<span class="wpcpm-field__hint">%4$s</span></p>',
			esc_html__( 'Places', 'wpcredits-program-manager' ),
			(int) self::MIN_CAPACITY,
			(int) self::MAX_CAPACITY,
			esc_html__( 'How many students may join.', 'wpcredits-program-manager' ),
			esc_attr( $value( 'capacity', (string) self::places_to_offer( $mentor->ID ) ) )
		);

		printf(
			'<p class="wpcpm-field"><label for="wpcpm-session-topic">%1$s</label>'
				. '<textarea id="wpcpm-session-topic" name="topic" rows="3" maxlength="%2$d">%4$s</textarea>'
				. '<span class="wpcpm-field__hint">%3$s</span></p>',
			esc_html__( 'What it is about', 'wpcredits-program-manager' ),
			(int) WPCPM_Mentor_Calls::MAX_TOPIC,
			esc_html__( 'Shown to your students beside the session, so they know whether it is for them.', 'wpcredits-program-manager' ),
			esc_textarea( $value( 'topic' ) )
		);

		printf(
			'<p class="wpcpm-sessions__submit"><button type="submit" class="wpcpm-button">%1$s</button><span class="wpcpm-field__hint">%2$s</span></p>',
			esc_html__( 'Create the sessions', 'wpcredits-program-manager' ),
			esc_html__( 'The site does not email your students. Tell them.', 'wpcredits-program-manager' )
		);

		echo '</form>';
		echo '</details>';
	}

	/**
	 * The list a student sees: their mentor's sessions, with a way on and off each.
	 *
	 * @param WP_User $student           The student.
	 * @param bool    $viewer_is_student Whether the person looking is the student themselves.
	 * @param bool    $can_manage        Whether the person looking manages the program, and may take
	 *                                   the student off a session on their behalf (HOTFIX-1).
	 * @param string  $clock             The sentence that names the clock the times are on, said under the heading;
	 *                                   '' when the card said it above. Not in the older drawing.
	 */
	public static function render_student_list( WP_User $student, $viewer_is_student, $can_manage = false, string $clock = '' ) {
		if ( self::parts() ) {
			self::render_student_list_parts( $student, $viewer_is_student, $can_manage, $clock );

			return;
		}

		$sessions = self::for_student( $student->ID );

		if ( empty( $sessions ) ) {
			return;
		}

		$zone   = WPCPM_Mentor_Availability::viewer_timezone( $student->ID );
		$mentor = WPCPM_Mentor_Calls::mentor_for_student( $student->ID );
		$own    = $mentor instanceof WP_User ? (int) $mentor->ID : 0;

		// A session of another mentor's is on the list only because the student is on it, to leave
		// it (SESSIONS-7), and then the heading cannot say every session is their mentor's.
		$elsewhere = false;

		foreach ( $sessions as $session ) {
			if ( (int) get_post_meta( $session->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) !== $own ) {
				$elsewhere = true;
				break;
			}
		}

		echo '<div class="wpcpm-sessions wpcpm-sessions--student" id="' . esc_attr( self::LIST_ID ) . '">';

		printf(
			'<h4 class="wpcpm-calls__subheading">%s</h4>',
			esc_html( $elsewhere ? __( 'Group sessions', 'wpcredits-program-manager' ) : __( 'Group sessions with your mentor', 'wpcredits-program-manager' ) )
		);

		echo '<ul class="wpcpm-sessions__list">';

		foreach ( self::grouped( $sessions ) as $group ) {
			if ( $group['series'] > 0 ) {
				self::render_series( $group['sessions'], $zone, false, $student, $viewer_is_student, $own, $can_manage );
			} else {
				self::render_session_row( $group['sessions'][0], $zone, false, $student, $viewer_is_student, null, $own, $can_manage );
			}
		}

		echo '</ul>';
		echo '</div>';
	}

	/**
	 * Student sessions as shared rows, retaining each session's join and leave policy.
	 *
	 * @param WP_User $student           Whose sessions to draw.
	 * @param bool    $viewer_is_student Whether the reader is the student.
	 * @param bool    $can_manage        Whether the reader manages the program.
	 * @param string  $clock             The sentence that names the clock the times are on, or ''.
	 */
	private static function render_student_list_parts( WP_User $student, bool $viewer_is_student, bool $can_manage, string $clock = '' ): void {
		$sessions = self::for_student( $student->ID );
		if ( empty( $sessions ) ) {
			return;
		}
		$zone      = WPCPM_Mentor_Availability::viewer_timezone( $student->ID );
		$mentor    = WPCPM_Mentor_Calls::mentor_for_student( $student->ID );
		$own       = $mentor instanceof WP_User ? (int) $mentor->ID : 0;
		$elsewhere = false;
		$told      = array();
		foreach ( $sessions as $session ) {
			if ( (int) get_post_meta( $session->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) !== $own ) {
				$elsewhere = true;
			}
			if ( ( $viewer_is_student || $can_manage ) && self::has_joined( $session->ID, $student->ID ) && (int) get_post_meta( $session->ID, WPCPM_Mentor_Calls::META_START, true ) > time() ) {
				$told[] = WPCPM_Mentor_Calls::leave_line( $session, $viewer_is_student );
			}
		}
		// With several sessions to leave, or to take the student off, who gets an email is said once above them all, as
		// long as it is the same for each, and each button names the line; with one, it stands above its button.
		$told_by = count( $told ) > 1 && 1 === count( array_unique( $told ) ) ? self::LIST_ID . '-told' : '';
		echo '<section class="wpcpm-ui-block wpcpm-sessions wpcpm-sessions--student wpcpm-sessions--parts" id="' . esc_attr( self::LIST_ID ) . '">';
		echo WPCPM_UI::heading( $elsewhere ? __( 'Group sessions', 'wpcredits-program-manager' ) : __( 'Group sessions with your mentor', 'wpcredits-program-manager' ), 'h4' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared heading escapes its text.
		if ( '' !== $clock ) {
			echo WPCPM_UI::intro( $clock ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
		}
		if ( '' !== $told_by ) {
			echo WPCPM_UI::intro( $told[0], '', $told_by ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
		}
		foreach ( self::grouped( $sessions ) as $group ) {
			$first   = reset( $group['sessions'] );
			$heading = null;
			if ( $group['series'] > 0 ) {
				$heading = trim( (string) $first->post_content );
				$last    = end( $group['sessions'] );
				$count   = count( $group['sessions'] );
				$format  = get_option( 'date_format', 'F j, Y' );
				/* translators: %d: how many sessions. */
				$how_many = esc_html( sprintf( _n( '%d session', '%d sessions', $count, 'wpcredits-program-manager' ), $count ) );
				$from     = WPCPM_UI::whole( wp_date( $format, (int) get_post_meta( $first->ID, WPCPM_Mentor_Calls::META_START, true ), $zone ) );
				$to       = WPCPM_UI::whole( wp_date( $format, (int) get_post_meta( $last->ID, WPCPM_Mentor_Calls::META_START, true ), $zone ) );
				/* translators: 1: "1 session", 2: its date. */
				$summary = $count < 2 ? sprintf( esc_html__( '%1$s, on %2$s', 'wpcredits-program-manager' ), $how_many, $from )
					/* translators: 1: how many sessions, 2: the first date, 3: the last date. */
					: sprintf( esc_html__( '%1$s, %2$s to %3$s', 'wpcredits-program-manager' ), $how_many, $from, $to );
				echo WPCPM_UI::intro( '', '', '', $summary ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Summary uses escaped words and whole dates.
				if ( '' !== $heading ) {
					echo WPCPM_UI::note( $heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared note escapes its text.
				}
				$theirs = (int) get_post_meta( $first->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) === $own;
				if ( $viewer_is_student && $theirs && array() !== self::joinable( $group['sessions'], $student->ID )['take'] ) {
					self::student_action_parts( self::ACTION_JOIN_SERIES, 'series', self::series_of( $first->ID ), $student, __( 'Join all', 'wpcredits-program-manager' ), __( 'Joining…', 'wpcredits-program-manager' ) );
				}
			}
			echo WPCPM_UI::list_open( array( 'facts' => 'under' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
			foreach ( $group['sessions'] as $session ) {
				$facts   = WPCPM_Mentor_Calls::details( $session );
				$joined  = self::has_joined( $session->ID, $student->ID );
				$theirs  = (int) $facts['mentor_id'] === $own;
				$started = (int) $facts['start'] <= time();
				$runs    = ! $theirs ? get_user_by( 'id', (int) $facts['mentor_id'] ) : null;
				$when    = WPCPM_Mentor_Calls::format_range( $facts['start'], $facts['end'], $zone );
				/* translators: %s: human time difference. */
				$relative = sprintf( $started ? __( 'started %s ago', 'wpcredits-program-manager' ) : __( 'in %s', 'wpcredits-program-manager' ), human_time_diff( $facts['start'] ) );
				/* translators: 1: places taken, 2: places in total. */
				$places    = sprintf( __( '%1$s of %2$s places taken', 'wpcredits-program-manager' ), number_format_i18n( count( $facts['attendees'] ) ), number_format_i18n( $facts['capacity'] ) );
				$row_facts = array( $relative, $places );
				if ( $runs instanceof WP_User ) {
					/* translators: %s: mentor's name. */
					$row_facts[] = array( 'html' => WPCPM_UI::breakable( sprintf( __( 'With %s', 'wpcredits-program-manager' ), $runs->display_name ) ) );
				}
				ob_start();
				if ( $viewer_is_student ) {
					self::render_student_actions( $session, $facts, $student, $joined, $started, $theirs, $told_by );
				} elseif ( $joined ) {
					echo WPCPM_UI::intro( __( 'They are on this session.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.
					if ( $can_manage && ! $started ) {
						self::render_leave_form( $session, $student, __( 'Take them off the session', 'wpcredits-program-manager' ), __( 'Take them off this session? Their place goes back.', 'wpcredits-program-manager' ), '' === $told_by ? WPCPM_Mentor_Calls::leave_line( $session, false ) : '', $told_by );
					}
				}
				$controls = (string) ob_get_clean();
				$shared   = WPCPM_UI::row(
					array(
						'name_html' => WPCPM_UI::whole( $when ),
						'facts'     => $row_facts,
						'note'      => trim( (string) $facts['topic'] ) !== $heading ? $facts['topic'] : '',
						'more'      => $controls,
					)
				);
				echo $shared; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared row and its builders escape their contents.
			}
			echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
		}
		echo '</section>';
	}

	/**
	 * A student's session action with the existing posted contract.
	 *
	 * @param string  $action   Handler action and nonce action.
	 * @param string  $key      Session or series field name.
	 * @param int     $id       Session or series ID.
	 * @param WP_User $student  Whose place changes.
	 * @param string  $label    Button text.
	 * @param string  $busy     Busy text.
	 * @param string  $question Confirmation, when leaving.
	 * @param string  $told     Who gets an email, said above the button; '' for no line.
	 * @param string  $told_by  The id of a line elsewhere that says it, for the button to name.
	 */
	private static function student_action_parts( string $action, string $key, int $id, WP_User $student, string $label, string $busy, string $question = '', string $told = '', string $told_by = '' ): void {
		$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-wpcpm-once data-wpcpm-busy="' . esc_attr( $busy ) . '">'
			. WPCPM_UI::nonce( $action )
			. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />'
			. '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . (int) $id . '" />'
			. '<input type="hidden" name="student" value="' . (int) $student->ID . '" />'
			. ( '' !== $told ? WPCPM_UI::intro( $told ) : '' )
			. WPCPM_UI::button(
				array(
					'label'       => $label,
					'kind'        => '' !== $question ? 'quiet-danger' : 'secondary',
					'confirm'     => $question,
					'describedby' => $told_by,
					'side'        => 'front',
				)
			) . '</form>';
		echo WPCPM_UI::actions( array( $form ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared parts and escaped attributes above build the form.
	}

	/**
	 * A series' heading: how many sessions, and the first and last date on the viewer's clock.
	 *
	 * The topic is not in it: the list prints the topic once above the sessions, and a series
	 * down to its last session still reads as a series, since its tag says what it is (the
	 * design's section 3).
	 *
	 * @param WP_Post[]    $sessions The series' upcoming sessions, soonest first.
	 * @param DateTimeZone $zone     The clock to show the dates in.
	 * @return string
	 */
	public static function series_heading( array $sessions, DateTimeZone $zone ) {
		$first  = reset( $sessions );
		$last   = end( $sessions );
		$format = get_option( 'date_format', 'F j, Y' );
		$count  = count( $sessions );
		/* translators: %d: how many sessions. */
		$how_many = sprintf( _n( '%d session', '%d sessions', $count, 'wpcredits-program-manager' ), $count );
		$from     = wp_date( $format, (int) get_post_meta( $first->ID, WPCPM_Mentor_Calls::META_START, true ), $zone );

		if ( $count < 2 ) {
			/* translators: 1: "1 session", 2: its date. */
			return sprintf( __( '%1$s, on %2$s', 'wpcredits-program-manager' ), $how_many, $from );
		}

		return sprintf(
			/* translators: 1: "3 sessions", 2: the first date, 3: the last date. */
			__( '%1$s, %2$s to %3$s', 'wpcredits-program-manager' ),
			$how_many,
			$from,
			wp_date( $format, (int) get_post_meta( $last->ID, WPCPM_Mentor_Calls::META_START, true ), $zone )
		);
	}

	/**
	 * A series in a list: its heading, then its sessions as rows (the design's sections 5 and 7).
	 *
	 * The rows are the same rows a lone session gets, with the topic left off each, since the
	 * heading carries it once for all of them.
	 *
	 * @param WP_Post[]    $sessions          The series' upcoming sessions, soonest first.
	 * @param DateTimeZone $zone              The clock to show them in.
	 * @param bool         $for_mentor        Whether this is the mentor's own list.
	 * @param WP_User|null $student           The student, on their list.
	 * @param bool         $viewer_is_student Whether the viewer may join or leave.
	 * @param int          $own_mentor        On a student's list, their own mentor, whose sessions
	 *                                        they may join (SESSIONS-7).
	 * @param bool         $can_manage        On a student's list, whether the viewer manages the
	 *                                        program and may take the student off (HOTFIX-1).
	 */
	private static function render_series( array $sessions, DateTimeZone $zone, $for_mentor, $student = null, $viewer_is_student = false, $own_mentor = 0, $can_manage = false ) {
		$first = reset( $sessions );
		$topic = trim( (string) $first->post_content );

		echo '<li class="wpcpm-sessions__series">';
		echo '<p class="wpcpm-sessions__series-heading">';

		if ( '' !== $topic ) {
			printf( '<strong>%s</strong> ', esc_html( $topic ) );
		}

		printf( '<span class="wpcpm-sessions__series-span">%s</span>', esc_html( self::series_heading( $sessions, $zone ) ) );
		echo '</p>';

		// Join all, while there is a session of the series the student is not on that has a place
		// (the design's section 5). Not drawn for the mentor, nor for somebody looking over a
		// student's shoulder, nor on another mentor's series, which is only on the list for the
		// sessions of it the student may leave (SESSIONS-7).
		$theirs = (int) get_post_meta( $first->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) === (int) $own_mentor;

		if ( ! $for_mentor && $viewer_is_student && $theirs && $student instanceof WP_User && array() !== self::joinable( $sessions, $student->ID )['take'] ) {
			printf(
				'<form class="wpcpm-sessions__join wpcpm-sessions__join--series" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Joining…', 'wpcredits-program-manager' )
			);
			wp_nonce_field( self::ACTION_JOIN_SERIES );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_JOIN_SERIES ) );
			printf( '<input type="hidden" name="series" value="%d" />', (int) self::series_of( $first->ID ) );
			printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
			printf(
				'<button type="submit" class="wpcpm-button">%s</button>',
				esc_html__( 'Join all', 'wpcredits-program-manager' )
			);
			echo '</form>';
		}

		echo '<ul class="wpcpm-sessions__list wpcpm-sessions__list--series">';

		foreach ( $sessions as $session ) {
			self::render_session_row( $session, $zone, $for_mentor, $student, $viewer_is_student, $topic, $own_mentor, $can_manage );
		}

		echo '</ul>';
		echo '</li>';
	}

	/**
	 * One session in a list.
	 *
	 * @param WP_Post      $session           The session.
	 * @param DateTimeZone $zone              The clock to show it in.
	 * @param bool         $for_mentor        Whether this is the mentor's own list.
	 * @param WP_User|null $student           The student, on their list.
	 * @param bool         $viewer_is_student Whether the viewer may join or leave.
	 * @param string|null  $series_topic      The heading's topic when the row sits under a series
	 *                                        heading, which carries the topic for all of them; null
	 *                                        for a row of its own.
	 * @param int          $own_mentor        On a student's list, their own mentor, whose sessions
	 *                                        they may join (SESSIONS-7).
	 * @param bool         $can_manage        On a student's list, whether the viewer manages the
	 *                                        program and may take the student off (HOTFIX-1).
	 */
	private static function render_session_row( WP_Post $session, DateTimeZone $zone, $for_mentor, $student = null, $viewer_is_student = false, $series_topic = null, $own_mentor = 0, $can_manage = false ) {
		$facts  = WPCPM_Mentor_Calls::details( $session );
		$joined = ( $student instanceof WP_User ) && self::has_joined( $session->ID, $student->ID );
		$theirs = (int) $facts['mentor_id'] === (int) $own_mentor;

		// The list keeps a session for an hour after it starts, so a late student still finds
		// the link; the row must not then read "in 20 mins" or offer a Join the handler refuses
		// (1.108.1, the owner's request). The same predicate `session()` refuses on.
		$started = (int) $facts['start'] <= time();

		echo '<li class="wpcpm-sessions__item">';

		printf(
			'<p class="wpcpm-call__when"><strong>%1$s</strong> <span class="wpcpm-call__relative">%2$s</span></p>',
			esc_html( WPCPM_Mentor_Calls::format_range( $facts['start'], $facts['end'], $zone ) ),
			esc_html(
				$started
					? sprintf(
						/* translators: %s: human time difference, e.g. "20 mins". */
						__( 'started %s ago', 'wpcredits-program-manager' ),
						human_time_diff( $facts['start'] )
					)
					: sprintf(
						/* translators: %s: human time difference, e.g. "3 days". */
						__( 'in %s', 'wpcredits-program-manager' ),
						human_time_diff( $facts['start'] )
					)
			)
		);

		// Another mentor's session is on a student's list only because they are on it, after a
		// re-pairing (SESSIONS-7): it says whose it is, since the student's mentor is somebody else.
		if ( ! $for_mentor && ! $theirs ) {
			$runs = get_user_by( 'id', (int) $facts['mentor_id'] );

			if ( $runs instanceof WP_User ) {
				printf(
					'<p class="wpcpm-call__who">%s</p>',
					esc_html(
						sprintf(
							/* translators: %s: mentor's name. */
							__( 'With %s', 'wpcredits-program-manager' ),
							$runs->display_name
						)
					)
				);
			}
		}

		// The count, and for a student whether there is room. "Full" is the one fact that decides
		// whether reading any further is worth their time.
		printf(
			'<p class="wpcpm-sessions__places">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: places taken, 2: places in total. */
					__( '%1$s of %2$s places taken', 'wpcredits-program-manager' ),
					number_format_i18n( count( $facts['attendees'] ) ),
					number_format_i18n( $facts['capacity'] )
				)
			)
		);

		// Under a series heading the topic is printed once, above the rows. A row repeats it only
		// when this one session's topic has been changed and no longer says what the heading says,
		// which is the one case where leaving it off hides an edit the mentor made (the final
		// review of 1.108.0).
		$topic   = trim( (string) $facts['topic'] );
		$heading = null === $series_topic ? null : trim( (string) $series_topic );

		if ( '' !== $topic && $topic !== $heading ) {
			printf( '<p class="wpcpm-call__topic">%s</p>', esc_html( $facts['topic'] ) );
		}

		if ( $for_mentor ) {
			self::render_attendees( $facts );
			self::render_note_form( $session, $facts );
			self::render_mentor_actions( $session, $facts );
		} elseif ( $viewer_is_student && $student instanceof WP_User ) {
			self::render_student_actions( $session, $facts, $student, $joined, $started, $theirs );
		} elseif ( $joined ) {
			printf( '<p class="wpcpm-sessions__state">%s</p>', esc_html__( 'They are on this session.', 'wpcredits-program-manager' ) );

			// A program manager reading the student's page may take them off, which `handle_leave()`
			// already does for a manager on the student posted: the page offered them only the
			// call list's Cancel, which canceled the session for everybody (the deep check of
			// 1.109.1, HOTFIX-1).
			if ( $can_manage && $student instanceof WP_User && ! $started ) {
				self::render_leave_form( $session, $student, __( 'Take them off the session', 'wpcredits-program-manager' ), __( 'Take them off this session? Their place goes back.', 'wpcredits-program-manager' ) );
			}
		}

		echo '</li>';
	}

	/**
	 * Who is coming, for the mentor.
	 *
	 * Named, because the mentor needs to know who to expect - and the mentor is the one person
	 * who is already entitled to every one of these names.
	 *
	 * @param array $facts From `details()`.
	 */
	private static function render_attendees( array $facts ) {
		if ( empty( $facts['attendees'] ) ) {
			printf( '<p class="wpcpm-sessions__state">%s</p>', esc_html__( 'Nobody has joined yet.', 'wpcredits-program-manager' ) );

			return;
		}

		$names = array();

		foreach ( $facts['attendees'] as $student_id ) {
			$user = get_user_by( 'id', $student_id );

			if ( $user instanceof WP_User ) {
				$names[] = $user->display_name;
			}
		}

		printf(
			'<p class="wpcpm-sessions__attendees">%s</p>',
			esc_html( implode( ', ', $names ) )
		);
	}

	/**
	 * One note for everybody who came.
	 *
	 * Offered whether or not the session has happened, because a mentor writing up three sessions on
	 * a Friday should not be blocked by the clock - and hidden when nobody has joined, since there
	 * would be nobody for the note to land on.
	 *
	 * @param WP_Post $session The session.
	 * @param array   $facts   From `details()`.
	 */
	private static function render_note_form( WP_Post $session, array $facts ) {
		if ( empty( $facts['attendees'] ) ) {
			return;
		}

		echo '<details class="wpcpm-sessions__note">';
		printf(
			'<summary class="wpcpm-sessions__note-toggle">%s</summary>',
			esc_html__( 'Add a note for everybody on this session', 'wpcredits-program-manager' )
		);

		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving…', 'wpcredits-program-manager' )
		);
		wp_nonce_field( self::ACTION_NOTE . '_' . $session->ID );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_NOTE ) );
		printf( '<input type="hidden" name="session" value="%d" />', (int) $session->ID );

		printf(
			'<label class="screen-reader-text" for="wpcpm-session-note-%1$d">%2$s</label>'
				. '<textarea id="wpcpm-session-note-%1$d" name="note" rows="3" maxlength="%3$d" placeholder="%4$s"></textarea>',
			(int) $session->ID,
			esc_html__( 'Note', 'wpcredits-program-manager' ),
			(int) WPCPM_Mentor_Notes::MAX_LENGTH,
			esc_attr__( 'What did you cover with the group?', 'wpcredits-program-manager' )
		);

		printf(
			'<p class="wpcpm-sessions__note-hint">%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: number of students. */
					_n(
						'Saved once and shown on %s student\'s card.',
						'Saved once and shown on all %s students\' cards.',
						count( $facts['attendees'] ),
						'wpcredits-program-manager'
					),
					number_format_i18n( count( $facts['attendees'] ) )
				)
			)
		);

		printf(
			'<p><button type="submit" class="wpcpm-button">%s</button></p>',
			esc_html__( 'Save the note', 'wpcredits-program-manager' )
		);

		echo '</form>';
		echo '</details>';
	}

	/**
	 * The form that changes a session that has already been announced.
	 *
	 * Folded away behind a summary, because the common case is reading the list rather than
	 * changing it, and an open form per session would bury the sessions themselves.
	 *
	 * Pre-filled from the session in the mentor's own timezone, which is the clock they entered
	 * it in. The places field cannot be dragged below the number already on it, so the rule the
	 * handler enforces is visible before it is hit rather than only afterwards as an error.
	 *
	 * @param WP_Post $session The session.
	 * @param array   $facts   From `details()`.
	 */
	private static function render_edit_form( WP_Post $session, array $facts ) {
		$mentor_id = (int) $facts['mentor_id'];
		$zone      = WPCPM_Mentor_Availability::timezone( WPCPM_Mentor_Availability::get( $mentor_id )['timezone'] );
		$start     = ( new DateTimeImmutable( '@' . (int) $facts['start'] ) )->setTimezone( $zone );
		$minutes   = max( 1, (int) round( ( (int) $facts['end'] - (int) $facts['start'] ) / MINUTE_IN_SECONDS ) );
		$taken     = count( $facts['attendees'] );
		$floor     = max( (int) self::MIN_CAPACITY, $taken );
		$id        = 'wpcpm-session-' . (int) $session->ID;

		echo '<details class="wpcpm-sessions__edit">';
		printf(
			'<summary class="wpcpm-sessions__edit-toggle">%s</summary>',
			esc_html__( 'Change this session', 'wpcredits-program-manager' )
		);

		printf(
			'<form class="wpcpm-sessions__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving…', 'wpcredits-program-manager' )
		);

		wp_nonce_field( self::ACTION_EDIT . '_' . $session->ID );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_EDIT ) );
		printf( '<input type="hidden" name="session" value="%d" />', (int) $session->ID );

		printf(
			'<p class="wpcpm-field"><label for="%1$s-date">%2$s</label>'
				. '<input type="date" id="%1$s-date" name="date" value="%3$s" required /></p>',
			esc_attr( $id ),
			esc_html__( 'Date', 'wpcredits-program-manager' ),
			esc_attr( $start->format( 'Y-m-d' ) )
		);

		printf(
			'<p class="wpcpm-field"><label for="%1$s-time">%2$s</label>'
				. '<input type="time" id="%1$s-time" name="time" value="%3$s" required />'
				. '<span class="wpcpm-field__hint">%4$s</span></p>',
			esc_attr( $id ),
			esc_html__( 'Start time', 'wpcredits-program-manager' ),
			esc_attr( $start->format( 'H:i' ) ),
			esc_html(
				sprintf(
					/* translators: %s: timezone name, e.g. Europe/Riga. */
					__( 'In your own timezone, %s. Your students see it in theirs.', 'wpcredits-program-manager' ),
					WPCPM_Mentor_Availability::zone_label( $zone->getName() )
				)
			)
		);

		printf(
			'<p class="wpcpm-field"><label for="%1$s-minutes">%2$s</label>'
				. '<input type="number" id="%1$s-minutes" name="minutes" value="%3$d" min="%4$d" max="%5$d" step="%4$d" required /></p>',
			esc_attr( $id ),
			esc_html__( 'Length in minutes', 'wpcredits-program-manager' ),
			(int) $minutes,
			(int) self::MIN_MINUTES,
			(int) self::MAX_MINUTES
		);

		printf(
			'<p class="wpcpm-field"><label for="%1$s-capacity">%2$s</label>'
				. '<input type="number" id="%1$s-capacity" name="capacity" value="%3$d" min="%4$d" max="%5$d" required />'
				. '<span class="wpcpm-field__hint">%6$s</span></p>',
			esc_attr( $id ),
			esc_html__( 'Places', 'wpcredits-program-manager' ),
			(int) $facts['capacity'],
			(int) $floor,
			(int) self::MAX_CAPACITY,
			esc_html(
				$taken > 0
					? sprintf(
						/* translators: %s: how many students are already on the session. */
						_n( '%s student is already on it, so the places cannot go below that.', '%s students are already on it, so the places cannot go below that.', $taken, 'wpcredits-program-manager' ),
						number_format_i18n( $taken )
					)
					: __( 'How many students may join.', 'wpcredits-program-manager' )
			)
		);

		printf(
			'<p class="wpcpm-field"><label for="%1$s-topic">%2$s</label>'
				. '<textarea id="%1$s-topic" name="topic" rows="3" maxlength="%3$d">%4$s</textarea></p>',
			esc_attr( $id ),
			esc_html__( 'What it is about', 'wpcredits-program-manager' ),
			(int) WPCPM_Mentor_Calls::MAX_TOPIC,
			esc_textarea( (string) $facts['topic'] )
		);

		if ( $taken > 0 ) {
			printf(
				'<p class="wpcpm-field__hint">%s</p>',
				esc_html__( 'If you change the time, everybody on the session is emailed a new invitation that replaces the one in their calendar.', 'wpcredits-program-manager' )
			);
		}

		printf(
			'<p class="wpcpm-sessions__submit"><button type="submit" class="wpcpm-button">%s</button></p>',
			esc_html__( 'Save the changes', 'wpcredits-program-manager' )
		);

		echo '</form>';
		echo '</details>';
	}

	/**
	 * The mentor's controls for a session: change it, or cancel it.
	 *
	 * Canceling is the existing call cancellation, which trashes the post and tells every
	 * attendee - there is nothing group-specific to add. Changing it is this module's own, and
	 * comes first because canceling on everybody used to be the only way to move a session.
	 *
	 * @param WP_Post $session The session.
	 * @param array   $facts   From `details()`.
	 */
	private static function render_mentor_actions( WP_Post $session, array $facts ) {
		self::render_edit_form( $session, $facts );

		printf(
			'<form class="wpcpm-call__cancel" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Canceling…', 'wpcredits-program-manager' )
		);
		wp_nonce_field( WPCPM_Mentor_Calls::ACTION_CANCEL . '_' . $session->ID );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( WPCPM_Mentor_Calls::ACTION_CANCEL ) );
		printf( '<input type="hidden" name="call" value="%d" />', (int) $session->ID );
		printf(
			'<button type="submit" class="wpcpm-link-button" data-wpcpm-confirm="%1$s">%2$s</button>',
			esc_attr__( 'Cancel this session for everybody on it?', 'wpcredits-program-manager' ),
			esc_html__( 'Cancel the session', 'wpcredits-program-manager' )
		);
		echo '</form>';
	}

	/**
	 * The student's controls: join, or leave.
	 *
	 * @param WP_Post $session  The session.
	 * @param array   $facts    From `details()`.
	 * @param WP_User $student  The student.
	 * @param bool    $joined   Whether they are already on it.
	 * @param bool    $started  Whether it has started.
	 * @param bool    $may_join Whether it is their own mentor's, and so theirs to join: another
	 *                          mentor's session is theirs to leave only (SESSIONS-7).
	 * @param string  $told_by  The id of the line above the list that says who gets an email when they leave; '' when
	 *                          it stands above the button.
	 */
	private static function render_student_actions( WP_Post $session, array $facts, WP_User $student, $joined, $started = false, $may_join = true, $told_by = '' ) {
		// Neither joining nor leaving a session under way is a thing anybody means to do, and the
		// handlers refuse both (`session()`); the row says why the buttons are not there (1.108.1).
		if ( $started ) {
			if ( self::parts() ) {
				echo WPCPM_UI::intro( __( 'This session has started.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.

				return;
			}

			printf( '<p class="wpcpm-sessions__state">%s</p>', esc_html__( 'This session has started.', 'wpcredits-program-manager' ) );

			return;
		}

		if ( $joined ) {
			self::render_leave_form( $session, $student, __( 'Leave the session', 'wpcredits-program-manager' ), __( 'Leave this session? Your place goes back.', 'wpcredits-program-manager' ), '' === $told_by ? WPCPM_Mentor_Calls::leave_line( $session ) : '', $told_by );

			return;
		}

		// Another mentor's session they are not on is not theirs to join, and `handle_join()`
		// refuses it: `for_student()` lists no such session, and none is offered if one appears.
		if ( ! $may_join ) {
			return;
		}

		if ( $facts['places'] < 1 ) {
			if ( self::parts() ) {
				echo WPCPM_UI::intro( __( 'This session is full.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared intro escapes its text.

				return;
			}

			printf( '<p class="wpcpm-sessions__state">%s</p>', esc_html__( 'This session is full.', 'wpcredits-program-manager' ) );

			return;
		}

		if ( self::parts() ) {
			self::student_action_parts( self::ACTION_JOIN, 'session', $session->ID, $student, __( 'Join this session', 'wpcredits-program-manager' ), __( 'Joining…', 'wpcredits-program-manager' ) );

			return;
		}

		printf(
			'<form class="wpcpm-sessions__join" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Joining…', 'wpcredits-program-manager' )
		);
		wp_nonce_field( self::ACTION_JOIN );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_JOIN ) );
		printf( '<input type="hidden" name="session" value="%d" />', (int) $session->ID );
		printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
		printf(
			'<button type="submit" class="wpcpm-button wpcpm-button--secondary">%s</button>',
			esc_html__( 'Join this session', 'wpcredits-program-manager' )
		);
		echo '</form>';
	}

	/**
	 * The form that takes one student off a session: their own Leave, or a program manager's on
	 * their behalf (HOTFIX-1), which differ only in the words.
	 *
	 * @param WP_Post $session  The session.
	 * @param WP_User $student  The student it takes off.
	 * @param string  $label    The button.
	 * @param string  $question What the button asks before it posts.
	 * @param string  $told     Who gets an email, said above the button on the shared parts; '' for no line.
	 * @param string  $told_by  The id of a line elsewhere that says it, for the button on the shared parts to name.
	 */
	private static function render_leave_form( WP_Post $session, WP_User $student, $label, $question, $told = '', $told_by = '' ) {
		if ( self::parts() ) {
			self::student_action_parts( self::ACTION_LEAVE, 'session', $session->ID, $student, $label, __( 'Leaving…', 'wpcredits-program-manager' ), $question, $told, $told_by );

			return;
		}

		printf(
			'<form class="wpcpm-call__cancel" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Leaving…', 'wpcredits-program-manager' )
		);
		wp_nonce_field( self::ACTION_LEAVE );
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_LEAVE ) );
		printf( '<input type="hidden" name="session" value="%d" />', (int) $session->ID );
		printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
		printf(
			'<button type="submit" class="wpcpm-link-button" data-wpcpm-confirm="%1$s">%2$s</button>',
			esc_attr( $question ),
			esc_html( $label )
		);
		echo '</form>';
	}

	/*
	 * Helpers
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whose place is being taken.
	 *
	 * A program manager may act for a student who cannot get into their account - the same
	 * allowance one-to-one booking makes, and for the same reason.
	 *
	 * @return int User ID.
	 */
	private static function acting_student() {
		$student_id = get_current_user_id();

		if ( current_user_can( WPCPM_Roles::CAP_MANAGE ) && isset( $_POST['student'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller.
			$requested = absint( wp_unslash( $_POST['student'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller.

			if ( $requested ) {
				$student_id = $requested;
			}
		}

		return $student_id;
	}

	/**
	 * One session, if it is a session and it has not started.
	 *
	 * @param int $call_id Post ID.
	 * @return WP_Post|null
	 */
	private static function session( $call_id ) {
		$call = get_post( (int) $call_id );

		if ( ! $call instanceof WP_Post || WPCPM_Mentor_Calls::POST_TYPE !== $call->post_type || 'private' !== $call->post_status ) {
			return null;
		}

		if ( WPCPM_Mentor_Calls::capacity( $call->ID ) < 2 ) {
			return null;
		}

		// Joining something that has already started is not a thing anybody means to do.
		if ( (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_START, true ) <= time() ) {
			return null;
		}

		return $call;
	}

	/**
	 * Back where they came from, with a message.
	 *
	 * Which mentor a manager was inspecting rides on the referer, which the redirect preserves -
	 * so this needs no mentor argument, and an earlier draft's was doing nothing.
	 *
	 * @param string $status Message key.
	 * @param array  $args   The arguments its sentence takes, if any (1.108.0).
	 */
	private static function bounce( $status, array $args = array() ) {
		WPCPM_Mentor_Calls::bounce_to( $status, $args );
	}

	/**
	 * Whether mentor session controls use the shared parts.
	 *
	 * @return bool
	 */
	private static function parts(): bool {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * Draw the mentor planner on the shared parts.
	 *
	 * @param WP_User $mentor Mentor.
	 */
	private static function render_mentor_planner_parts( WP_User $mentor ): void {
		echo '<div class="wpcpm-sessions wpcpm-sessions--planner wpcpm-sessions--parts">';
		self::render_create_form_parts( $mentor, WPCPM_Mentor_Availability::get( $mentor->ID ) );
		echo WPCPM_UI::intro( __( 'An open session your students can join, at a time you choose. It also blocks that time from one-to-one booking, so nobody books you privately over it.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by intro().
		echo '</div>';
	}

	/**
	 * Draw the mentor panel on the shared parts.
	 *
	 * @param WP_User $mentor Mentor.
	 */
	private static function render_mentor_panel_parts( WP_User $mentor ): void {
		$sessions = self::for_mentor( $mentor->ID );
		$zone     = WPCPM_Mentor_Availability::viewer_timezone( $mentor->ID );
		echo '<div class="wpcpm-sessions wpcpm-sessions--parts">';
		echo WPCPM_UI::heading( __( 'Group sessions', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by heading().
		printf( '<span class="wpcpm-calls__count">%s</span>', esc_html( number_format_i18n( count( $sessions ) ) ) );
		if ( empty( $sessions ) ) {
			echo WPCPM_UI::list_empty( __( 'No sessions planned.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by list_empty().
		} else {
			$list_open = false;
			foreach ( self::grouped( $sessions ) as $group ) {
				if ( $group['series'] > 0 ) {
					if ( $list_open ) {
						echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
						$list_open = false;
					}
					$first        = reset( $group['sessions'] );
					$series_topic = $first instanceof WP_Post ? trim( (string) $first->post_content ) : '';
					echo WPCPM_UI::heading( self::series_heading( $group['sessions'], $zone ), 'h4' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by heading().
					if ( '' !== $series_topic ) {
						echo WPCPM_UI::note( $series_topic ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by note().
					}
					echo WPCPM_UI::list_open( array( 'facts' => 'under' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
					foreach ( $group['sessions'] as $session ) {
						self::render_mentor_panel_row_parts( $session, $zone, $series_topic );
					}
					echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
				} else {
					if ( ! $list_open ) {
						echo WPCPM_UI::list_open( array( 'facts' => 'under' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
						$list_open = true;
					}
					self::render_mentor_panel_row_parts( $group['sessions'][0], $zone, null );
				}
			}
			if ( $list_open ) {
				echo WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
			}
		}
		echo '</div>';
	}

	/**
	 * Draw one session row inside the mentor panel on the shared parts.
	 *
	 * @param WP_Post      $session      Session.
	 * @param DateTimeZone $zone         Viewer's timezone.
	 * @param string|null  $series_topic Topic printed once above the series, or null for a lone session.
	 */
	private static function render_mentor_panel_row_parts( WP_Post $session, DateTimeZone $zone, ?string $series_topic ): void {
		$facts   = WPCPM_Mentor_Calls::details( $session );
		$moments = WPCPM_Mentor_Calls::range_moments( $facts['start'], $facts['end'], $zone );
		/* translators: 1: start date and time, 2: end time, with its date when the session crosses midnight. */
		$when = sprintf( esc_html__( '%1$s to %2$s', 'wpcredits-program-manager' ), WPCPM_UI::whole( $moments['from'] ), WPCPM_UI::whole( $moments['to'] ) );
		/* translators: %s: human time difference. */
		$relative = $facts['start'] <= time() ? __( 'started %s ago', 'wpcredits-program-manager' ) : __( 'in %s', 'wpcredits-program-manager' );
		/* translators: 1: places taken, 2: places in total. */
		$places  = sprintf( __( '%1$s of %2$s places taken', 'wpcredits-program-manager' ), number_format_i18n( count( $facts['attendees'] ) ), number_format_i18n( $facts['capacity'] ) );
		$topic   = trim( (string) $facts['topic'] );
		$heading = null === $series_topic ? null : trim( $series_topic );
		$note    = '' !== $topic && $topic !== $heading ? $topic : '';

		ob_start();
		self::render_mentor_controls_parts( $session, $facts );
		$controls = (string) ob_get_clean();

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_UI::row() and helpers.
		echo WPCPM_UI::row(
			array(
				'name_html' => $when,
				'facts'     => array(
					sprintf( $relative, human_time_diff( $facts['start'] ) ),
					$places,
				),
				'note'      => $note,
				'more'      => $controls,
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Draw the session controls on the shared parts.
	 *
	 * @param WP_Post $session Session.
	 * @param array   $facts Session details.
	 */
	private static function render_mentor_controls_parts( WP_Post $session, array $facts ): void {
		self::render_attendees( $facts );
		self::render_note_form_parts( $session, $facts );
		self::render_edit_form_parts( $session, $facts );
		printf( '<form class="wpcpm-call__cancel" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Canceling…', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::nonce( WPCPM_Mentor_Calls::ACTION_CANCEL . '_' . $session->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by nonce().
		printf( '<input type="hidden" name="action" value="%s" /><input type="hidden" name="call" value="%d" />', esc_attr( WPCPM_Mentor_Calls::ACTION_CANCEL ), (int) $session->ID );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared helper escapes its arguments.
		echo WPCPM_UI::intro( WPCPM_Mentor_Calls::cancel_line( $session, $facts ) );
		echo WPCPM_UI::button(
			array(
				'label'   => __( 'Cancel the session', 'wpcredits-program-manager' ),
				'kind'    => 'quiet-danger',
				'confirm' => __( 'Cancel this session for everybody on it?', 'wpcredits-program-manager' ),
				'side'    => 'front',
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by button().
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</form>';
	}

	/**
	 * The places the planner starts at: one for each of the mentor's current students, within what the box allows,
	 * so a session planned for the group holds the group (1.123.160).
	 *
	 * @param int $mentor_id The mentor.
	 * @return int
	 */
	private static function places_to_offer( int $mentor_id ): int {
		$current = 0;

		foreach ( WPCPM_Mentors_Dashboard::get_mentees( $mentor_id ) as $mentee ) {
			if ( is_array( $mentee ) && empty( $mentee['is_past'] ) ) {
				++$current;
			}
		}

		return 0 === $current ? self::DEFAULT_CAPACITY : max( self::MIN_CAPACITY, min( self::MAX_CAPACITY, $current ) );
	}

	/**
	 * Draw the planner with the shared fields, retaining the refused values and field IDs.
	 *
	 * @param WP_User $mentor Mentor.
	 * @param array   $settings Availability settings.
	 */
	private static function render_create_form_parts( WP_User $mentor, array $settings ) {
		$kept     = WPCPM_Flash::kept( self::planner_form( $mentor->ID ) );
		$typed    = $kept['values'];
		$problems = $kept['problems'];
		$zone     = WPCPM_Mentor_Availability::timezone( $settings['timezone'] );
		printf( '<details class="wpcpm-ui-fold wpcpm-sessions__new"%s><summary class="wpcpm-ui-fold__head">', array() !== $typed || array() !== $problems ? ' open' : '' );
		echo WPCPM_UI::fold_head( array( 'title' => __( 'Plan a group session', 'wpcredits-program-manager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		echo '</summary><div class="wpcpm-ui-fold__body">';
		printf( '<form class="wpcpm-sessions__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Creating…', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::nonce( self::ACTION_CREATE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		printf( '<input type="hidden" name="action" value="%s" /><input type="hidden" name="mentor" value="%d" />', esc_attr( self::ACTION_CREATE ), (int) $mentor->ID );
		$labels = array(
			'wpcpm-session-date'   => array(
				'id'    => 'wpcpm-session-date',
				'label' => __( 'Date', 'wpcredits-program-manager' ),
			),
			'wpcpm-session-repeat' => array(
				'id'    => 'wpcpm-session-repeat',
				'label' => __( 'Repeat', 'wpcredits-program-manager' ),
			),
		);
		for ( $box = 2; $box <= self::MORE_BOXES + 1; ++$box ) {
			/* translators: %d: the date's place in the series, from 2. */
			$labels[ self::more_box_id( $box ) ] = array(
				'id'    => self::more_box_id( $box ),
				/* translators: %d: the date's place in the series, from 2. */
				'label' => sprintf( __( 'Date %d', 'wpcredits-program-manager' ), $box ),
			);
		}
		if ( array() !== $problems ) {
			echo WPCPM_Form_Errors::summary( $problems, $labels, array( 'level' => 4 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		}
		$link_line = '' !== ( $settings['meeting_url'] ?? '' )
			? __( 'The link to the call is the one in Where we meet, under Your availability for calls. A session has no link of its own.', 'wpcredits-program-manager' )
			: __( 'You have not set a meeting link yet. Add one in Where we meet, under Your availability for calls, so the students who join get it. A session has no link of its own.', 'wpcredits-program-manager' );
		echo WPCPM_UI::intro( $link_line, 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		// The repeat fields and extra dates sit between Date and Start time, matching the old form's order.
		ob_start();
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared helper escapes its arguments.
		echo WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-session-repeat',
				'name'    => 'repeat',
				'type'    => 'select',
				'label'   => __( 'Repeat', 'wpcredits-program-manager' ),
				'value'   => $typed['repeat'] ?? '',
				'options' => self::repeat_rules(),
				'problem' => $problems['wpcpm-session-repeat'] ?? '',
			)
		);
		echo WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-session-repeat-count',
				'name'    => 'repeat_count',
				'type'    => 'number',
				'label'   => __( 'Sessions', 'wpcredits-program-manager' ),
				'value'   => $typed['repeat_count'] ?? '',
				'hint'    => sprintf(
					/* translators: %d: how many sessions a series holds at most. */
					__( 'Counting the first date. Up to %d. The box opens once a rule is picked.', 'wpcredits-program-manager' ),
					(int) self::MAX_SERIES
				),
				'attrs'   => array(
					'min'  => 2,
					'max'  => (int) self::MAX_SERIES,
					'step' => 1,
				),
				'data'    => array( 'wpcpm-needs' => 'repeat' ),
				'problem' => $problems['wpcpm-session-repeat-count'] ?? '',
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<fieldset class="wpcpm-ui-field wpcpm-sessions__more">';
		printf( '<legend class="wpcpm-ui-choices__legend">%s</legend>', esc_html__( 'More dates', 'wpcredits-program-manager' ) );
		echo '<div class="wpcpm-sessions__more-boxes">';
		for ( $box = 2; $box <= self::MORE_BOXES + 1; ++$box ) {
			$id      = self::more_box_id( $box );
			$problem = $problems[ $id ] ?? '';
			echo '<div class="wpcpm-sessions__more-item">';
			printf(
				'<input type="date" class="wpcpm-ui-field__control wpcpm-ui-field__control--date" id="%1$s" name="more_dates[]" value="%2$s" aria-label="%3$s"%4$s />',
				esc_attr( $id ),
				esc_attr( $typed['more_dates'][ $box - 2 ] ?? '' ),
				esc_attr( $labels[ $id ]['label'] ),
				WPCPM_Form_Errors::attrs( $id, $problem, 'wpcpm-sessions-more-hint' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs escapes its arguments.
			);
			echo WPCPM_Form_Errors::problem( $id, $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
			echo '</div>';
		}
		echo '</div>';
		printf( '<p class="wpcpm-ui-field__hint" id="wpcpm-sessions-more-hint">%s</p></fieldset>', esc_html__( 'Leave the ones you do not need empty. The same time, length, places and topic apply to every date.', 'wpcredits-program-manager' ) );
		$after_date = (string) ob_get_clean();
		self::session_fields_parts( 'wpcpm-session', $typed + array( 'capacity' => (string) self::places_to_offer( $mentor->ID ) ), $zone, self::MIN_CAPACITY, $problems, 0, $after_date );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared helper escapes its arguments.
		echo WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Create the sessions', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				),
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helpers.
		echo WPCPM_UI::intro( __( 'The site does not email your students. Tell them.', 'wpcredits-program-manager' ), 'muted' );
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</form></div></details>';
	}

	/**
	 * The fields shared by a new session and an existing session.
	 *
	 * @param string       $id         Prefix for field IDs.
	 * @param array        $values     Form values.
	 * @param DateTimeZone $zone       Mentor's timezone.
	 * @param int          $floor      Minimum places.
	 * @param array        $problems   Refused fields.
	 * @param int          $taken      Attendees on an existing session.
	 * @param string       $after_date Escaped markup printed between Date and Start time.
	 */
	private static function session_fields_parts( string $id, array $values, DateTimeZone $zone, int $floor, array $problems = array(), int $taken = 0, string $after_date = '' ): void {
		/* translators: %s: timezone name. */
		$clock  = sprintf( __( 'In your own timezone, %s. Your students see it in theirs.', 'wpcredits-program-manager' ), WPCPM_Mentor_Availability::zone_label( $zone->getName() ) );
		$places = __( 'How many students may join.', 'wpcredits-program-manager' );
		if ( $taken > 0 ) {
			/* translators: %s: how many students are already on the session. */
			$places = sprintf( _n( '%s student is already on it, so the places cannot go below that.', '%s students are already on it, so the places cannot go below that.', $taken, 'wpcredits-program-manager' ), number_format_i18n( $taken ) );

		}
		$fields = array(
			'date'     => array(
				'label' => __( 'Date', 'wpcredits-program-manager' ),
				'type'  => 'date',
			),
			'time'     => array(
				'label' => __( 'Start time', 'wpcredits-program-manager' ),
				'type'  => 'time',
				'hint'  => $clock,
			),
			'minutes'  => array(
				'label' => __( 'Length in minutes', 'wpcredits-program-manager' ),
				'type'  => 'number',
				'attrs' => array(
					'min'  => self::MIN_MINUTES,
					'max'  => self::MAX_MINUTES,
					'step' => self::MIN_MINUTES,
				),
			),
			'capacity' => array(
				'label' => __( 'Places', 'wpcredits-program-manager' ),
				'type'  => 'number',
				'hint'  => $places,
				'attrs' => array(
					'min' => $floor,
					'max' => self::MAX_CAPACITY,
				),
			),
			'topic'    => array(
				'label' => __( 'What it is about', 'wpcredits-program-manager' ),
				'type'  => 'textarea',
				'rows'  => 3,
				'attrs' => array( 'maxlength' => WPCPM_Mentor_Calls::MAX_TOPIC ),
			),
		);
		if ( 'wpcpm-session' === $id ) {
			$fields['capacity']['hint'] = __( 'How many students may join.', 'wpcredits-program-manager' );
			$fields['topic']['hint']    = __( 'Shown to your students beside the session, so they know whether it is for them.', 'wpcredits-program-manager' );
		}
		foreach ( $fields as $key => $field ) {
			$field['id']      = $id . '-' . $key;
			$field['name']    = $key;
			$field['value']   = $values[ $key ] ?? ( 'minutes' === $key ? '60' : '' );
			$field['problem'] = $problems[ $field['id'] ] ?? '';
			$field['need']    = 'topic' === $key ? 'optional' : 'required';
			echo WPCPM_UI::field( $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
			if ( 'date' === $key && '' !== $after_date ) {
				echo $after_date; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by caller.
			}
		}
	}

	/**
	 * Draw the note form on the shared parts.
	 *
	 * @param WP_Post $session Session.
	 * @param array   $facts Session details.
	 */
	private static function render_note_form_parts( WP_Post $session, array $facts ) {
		if ( empty( $facts['attendees'] ) ) {
			return;
		}
		echo WPCPM_UI::inner_open( array( 'title' => __( 'Add a note for everybody on this session', 'wpcredits-program-manager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		printf( '<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Saving…', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::nonce( self::ACTION_NOTE . '_' . $session->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		printf( '<input type="hidden" name="action" value="%s" /><input type="hidden" name="session" value="%d" />', esc_attr( self::ACTION_NOTE ), (int) $session->ID );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared helper escapes its arguments.
		echo WPCPM_UI::field(
			array(
				'id'    => 'wpcpm-session-note-' . $session->ID,
				'name'  => 'note',
				'label' => __( 'Note', 'wpcredits-program-manager' ),
				'hint'  => WPCPM_Mentor_Notes::readers_line(),
				'type'  => 'textarea',
				'rows'  => 3,
				'attrs' => array(
					'maxlength'   => WPCPM_Mentor_Notes::MAX_LENGTH,
					'placeholder' => __( 'What did you cover with the group?', 'wpcredits-program-manager' ),
				),
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		/* translators: %s: number of students. */
		$consequence = sprintf( _n( 'Saved once and shown on %s student\'s card.', 'Saved once and shown on all %s students\' cards.', count( $facts['attendees'] ), 'wpcredits-program-manager' ), number_format_i18n( count( $facts['attendees'] ) ) );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared helper escapes its arguments.
		echo WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Save the note', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				),
			),
			$consequence
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helpers.
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</form>';
		echo WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
	}

	/**
	 * Draw the edit form on the shared parts.
	 *
	 * @param WP_Post $session Session.
	 * @param array   $facts Session details.
	 */
	private static function render_edit_form_parts( WP_Post $session, array $facts ) {
		$zone   = WPCPM_Mentor_Availability::timezone( WPCPM_Mentor_Availability::get( (int) $facts['mentor_id'] )['timezone'] );
		$start  = ( new DateTimeImmutable( '@' . (int) $facts['start'] ) )->setTimezone( $zone );
		$values = array(
			'date'     => $start->format( 'Y-m-d' ),
			'time'     => $start->format( 'H:i' ),
			'minutes'  => max( 1, (int) round( ( $facts['end'] - $facts['start'] ) / MINUTE_IN_SECONDS ) ),
			'capacity' => $facts['capacity'],
			'topic'    => $facts['topic'],
		);
		echo WPCPM_UI::inner_open( array( 'title' => __( 'Change this session', 'wpcredits-program-manager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		printf( '<form class="wpcpm-sessions__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Saving…', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::nonce( self::ACTION_EDIT . '_' . $session->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		printf( '<input type="hidden" name="action" value="%s" /><input type="hidden" name="session" value="%d" />', esc_attr( self::ACTION_EDIT ), (int) $session->ID );
		$taken = count( $facts['attendees'] );
		self::session_fields_parts( 'wpcpm-session-' . $session->ID, $values, $zone, max( self::MIN_CAPACITY, $taken ), array(), $taken );
		if ( $taken > 0 ) {
			echo WPCPM_UI::intro( __( 'If you change the time, everybody on the session is emailed a new invitation that replaces the one in their calendar.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helper.
		}
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared helper escapes its arguments.
		echo WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Save the changes', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				),
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by helpers.
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</form>';
		echo WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
	}
}
