<?php
/**
 * The status a finished Feedback form 3 sets: Pending graduation (1.123.95).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sets a student's Students row to Pending graduation when they finish Feedback form 3 on this site, and keeps a
 * write that failed owed until the program's records say so.
 *
 * **What the base's own form does, done here.** A track ends with Form 3. Sent through the form in the program's
 * records, an automation of that base sets the student's Students row to `Pending graduation`, and the Administrator
 * Dashboard's card "Students waiting to graduate" lists the students at that status. Sent on this site, the answers
 * reach the Feedback table by `update_records()`, which fires no form trigger, so nothing set the status and a finished
 * student waited unseen. `WPCPM_Student_Feedback::handle_save()` now calls `form_finished()` when a save leaves Form 3
 * complete that was not complete before it, once per account: an account the site has set the status for
 * (`META_SET`) is never set again from a later save, so an Administrator who puts a student back on a track is not
 * overruled by the student opening their form.
 *
 * **The row is found by its record ID, never by an address.** The roster index holds every Students row the last
 * students sync read, each with the account the sync joined it to (`user_id`), and that join is the site's own word
 * about whose row it is (`rows_of()`). The base's automation matches a typed address and misses when it differs.
 *
 * **Written only from a track, on what the records say now.** The site's copy of the student's status (the program
 * row the students sync keeps) must be a track first; then each row is read live, and only a row the records still
 * hold at a track, and that still carries the address the site holds for the student's reports row, is written
 * (`attempt()`). The save and the sync's retry both go through it.
 *
 * **It never costs the student anything.** The answers and the consent stamp are saved first; a fault in here becomes
 * a debt and is never the student's error; and a finishing save adds at most `BUDGET` seconds: the save's own client
 * is given short timeouts, and a request with no room left is not sent but owed.
 *
 * **A failed write is owed, not lost.** A status that could not be read or written is stamped on the account
 * (`META_OWED`). At the end of each students sync run every owing account is looked at (`retry()`): written when its
 * rows are still on a track, cleared when it can no longer be paid, kept with its reason when it has no Students row.
 * The card lists the student meanwhile, with words saying which of the two it is.
 *
 * No hours or time guard, as the base's automation has none; no mail, as the card is the notice; and no backfill: a
 * Form 3 finished before 1.123.95 is not touched.
 *
 * **Once the site keeps the students' record** (`WPCPM_People::on_site()`), nothing here asks Airtable anything: a
 * finished Form 3 moves the student's current enrollment to Pending graduation through
 * `WPCPM_Enrollment_States::move()`, which writes its own history row, and nothing is ever owed (`owing()` is empty,
 * `retry()` does nothing). The send is kept on the account (`META_SENT`) from before the move is tried until it is
 * known to be made. A move refused there is tried once more at the end of the request; refused again, one row of the
 * enrollment's history says so, and the daily run tries again (`sent_waiting()`, `settle_sent()`). The move is made
 * once a program there too: before it, `blocks()` is asked of the program row as the copies' path asks it, and every
 * move made stamps the account (`META_SET`) as `settled()` does, so an Administrator who puts the student back on the
 * same enrollment and track is not overruled by the same form finished again.
 *
 * **While the record is frozen for the move** (`WPCPM_People_Freeze::holds()`), the form's own save is refused before
 * it gets here; the two writers still ask the freeze first, before the mode, since between the switch's last two
 * steps the setting is on and the record still frozen: `form_finished()` moves, owes and asks nothing, and `retry()`
 * answers the freeze's refusal. In site mode `form_finished()` keeps the send (`META_SENT`): it is called once a save
 * has written the answers, and a freeze that began during that save must not lose the move, which the daily run makes
 * once the freeze is lifted. With the setting off it writes nothing. The reads (`owing()`, `on_track()`) ask the mode
 * alone. Every test of the mode and the freeze is behind `class_exists()`: the students sync's suites load this file
 * without the record's classes.
 *
 * **Graduation on the site** (`graduate()`): in site mode an Administrator, or a school while the program offers it,
 * graduates a student today, or chooses a later day (`graduates_on`) and the daily run graduates them on it, each with
 * an optional note kept in the enrollment's history and sent to nobody.
 *
 * **The daily run** (`CRON_DAILY`, 00:15 UTC, `daily()`), in site mode only and never while frozen, puts right each
 * day what a request cut short could leave: the day's graduations, the kept sends, an account for each enrolled
 * student who has none, the roles, the certificate codes' equal copies and the retention, inside one batch of the
 * views; then it books the whole rebuild of the views as an event of its own (`CRON_REBUILD`, `run_rebuild()`). One
 * run at a time (each holds a lock); with the setting off it reads the setting and nothing else. The daily event is
 * scheduled in both states.
 *
 * **A graduation day is used once.** The move it asked for spends it, and any other move of the enrollment after the
 * day was chosen drops it, so a day never graduates a student an Administrator has since moved. The rule reads the
 * enrollment's history: whatever removes the history rows of an enrollment that still carries a day must clear the
 * day with them.
 */
class WPCPM_Student_Graduation {

	/**
	 * User meta: when this site set the student's Students row to Pending graduation, by whom and as whom, and which
	 * rows: `at` (Unix time of the write), `finished` (when the form was finished: the save's own time, or the debt's
	 * first time for a retry), `by` (the account that saved the form), `as` (`student` or `administrator`), `records`
	 * (Students record IDs), `via` (`form`, or `sync` for a retry), `report` (the student's reports record) and `track`
	 * (the track they finished). The base keeps no date for the status; this answers "when did this student become
	 * pending" for the ones the site set, and `blocks()` reads the last two: the site sets the status once per program.
	 *
	 * Once the site keeps the record, its move to Pending graduation writes the same keys (`stamp_moved()`): `records`
	 * names the enrollment moved; `report` and `track` are the program row's as it read before the move (the key of the
	 * enrollment it follows, and that enrollment's status words); `finished` is the time the send was kept; `via` is
	 * `site` for the save's move and its try at the end of the request, `daily` for the daily run's, which is made by
	 * nobody (`by` 0) and as `system`, since a kept send does not say who sent it.
	 */
	const META_SET = 'wpcpm_student_pending_set';

	/**
	 * User meta: a Pending graduation this site owes the program's records, because the write failed or had no row to
	 * go to: `at` (when the form was finished, kept across attempts), `by`, `as`, `reason` (what the records or the
	 * site said), `tried` (the last attempt), `kind` (which line the card draws: `retry` for a debt the sync pays itself,
	 * `no-row` when no Students row matched, `other-email` when the row holds another address), `report` and `track`
	 * (the reports record and the track it was made for: a debt is only ever paid for that program). Deleted when the
	 * status is written, or when a students sync finds it can no longer be paid.
	 */
	const META_OWED = 'wpcpm_student_pending_owed';

	/**
	 * User meta: the time a Feedback form 3 was sent in site mode whose move to Pending graduation is not yet known to
	 * be made. Written before the move is tried, keeping the first time; deleted once a try ends with the enrollment at
	 * Pending graduation or with nothing to move. A send whose request ended before its move was made is found by it
	 * (`sent_waiting()`) and moved by the daily run (`settle_sent()`). Never read by `owing()`: nothing here is owed to
	 * Airtable.
	 */
	const META_SENT = 'wpcpm_student_pending_sent';

	/** Who saved the form: the student themselves. */
	const AS_STUDENT = 'student';

	/** Who saved the form: an Administrator typing it up for the student. */
	const AS_ADMINISTRATOR = 'administrator';

	/** The audit trail's kind for the write. */
	const KIND_LOG = 'student_pending';

	/** Seconds a finishing save may add to what a save takes, the answers' read before it included. */
	const BUDGET = 10;

	/** Seconds one request of a finishing save, or of the sync's retry, may take at most. */
	const REQUEST_MAX = 5;

	/** Seconds the retry step at the end of a students sync run may take; what is left goes to the next run. */
	const STEP_BUDGET = 20;

	/** The card's line for a debt the students sync pays itself. */
	const KIND_RETRY = 'retry';

	/** The card's line for a debt with no Students row matched. */
	const KIND_NO_ROW = 'no-row';

	/** The card's line for a debt whose row holds another address. */
	const KIND_OTHER_EMAIL = 'other-email';

	/** The enrollments' daily event (design 11.1): first at the next 00:15 UTC, then each day. */
	const CRON_DAILY = 'wpcpm_enrollments_daily';

	/**
	 * The lock a daily run holds, so a second cron request does not start the same run beside it. Under the prefix
	 * `wpcpm_people_`, which the uninstaller sweeps.
	 */
	private const DAILY_LOCK = 'wpcpm_people_daily_lock';

	/** How long that lock holds at most, in seconds: past the longest run, well short of the next day's. */
	private const DAILY_LOCK_TTL = 3600;

	/** What a daily step's key holds when the step threw. */
	private const DAILY_FAULT = 'wpcpm_daily_fault';

	/** What a daily step's key holds when a freeze begun during the run passed it over. */
	private const DAILY_FROZEN = 'wpcpm_people_frozen';

	/** What a daily step's key holds when the site stopped keeping the record during the run. */
	private const DAILY_OFF = 'wpcpm_daily_off';

	/** The whole rebuild of the views, booked by a daily run as a single event of its own. */
	const CRON_REBUILD = 'wpcpm_enrollments_rebuild';

	/** The lock one run of the rebuild's event holds. Under the prefix `wpcpm_people_`, which the uninstaller sweeps. */
	private const REBUILD_LOCK = 'wpcpm_people_rebuild_lock';

	/**
	 * How long that lock holds at most, in seconds: past the longest rebuild, and short, so a rebuild the host cut does
	 * not keep the next one out for long.
	 */
	private const REBUILD_LOCK_TTL = 600;

	/** How many days after today a graduation day may be chosen at most. */
	private const DAYS_AHEAD = 366;

	/**
	 * Option (autoload off, under the swept prefix `wpcpm_people_`): the last whole rebuild's `at` (when it began, while
	 * `outcome` is `running`; when it ended, after), `seconds` and `outcome` (`running`, `done`, or a code).
	 */
	const OPT_REBUILD = 'wpcpm_people_rebuild_last';

	/**
	 * The students whose refused move waits for the end of this request, so a second send in the same request adds
	 * no second try.
	 *
	 * @var array<int, true>
	 */
	private static $at_shutdown = array();

	/**
	 * Stand-in for `microtime( true )`, for the suites. Null means the real clock.
	 *
	 * @var callable|null
	 */
	public static $clock = null;

	/**
	 * Now, in seconds, from the clock above.
	 *
	 * @return float
	 */
	public static function now() {
		return is_callable( self::$clock ) ? (float) call_user_func( self::$clock ) : microtime( true );
	}

	/**
	 * Whether the site has already set this account's status after a finished Form 3.
	 *
	 * @param int $user_id The account.
	 * @return bool
	 */
	public static function was_set( $user_id ) {
		$set = get_user_meta( (int) $user_id, self::META_SET, true );

		return is_array( $set ) && ! empty( $set['at'] );
	}

	/**
	 * Whether the site's earlier write blocks setting the status again for this program.
	 *
	 * Once per program: while the student's reports record and track are the ones the status was set for, a later save
	 * never sets it again, so an Administrator who puts a student back on the same track is not overruled. A new
	 * reports record (a new program) or another track is not blocked. A set meta of round 1's shape names no program,
	 * and blocks as it did: it can only be on a trial copy, and blocking is the reading that never writes where the
	 * earlier build would not.
	 *
	 * Once the site keeps the record the program row is the record's (`WPCPM_People::program_row()`): its `record_id`
	 * is the key of the enrollment it follows and its status that enrollment's status words, the two the site's own move
	 * stamps as they read before it (`stamp_moved()`). A new enrollment has another key, and a track changed on the
	 * enrollment other words, so neither is blocked.
	 *
	 * @param int   $user_id The account.
	 * @param array $program Its program row now (`WPCPM_Students_Sync::get_program()`).
	 * @return bool
	 */
	public static function blocks( $user_id, array $program ) {
		$set = get_user_meta( (int) $user_id, self::META_SET, true );

		if ( ! is_array( $set ) || empty( $set['at'] ) ) {
			return false;
		}

		if ( ! array_key_exists( 'report', $set ) ) {
			return true;
		}

		$track = isset( $set['track'] ) ? (string) $set['track'] : '';

		return self::report_of( $program ) === (string) $set['report'] && WPCPM_Students_Sync::status_of( $program ) === $track;
	}

	/**
	 * The reports record a program row is about.
	 *
	 * @param array $program A program row.
	 * @return string
	 */
	private static function report_of( array $program ) {
		return isset( $program['record_id'] ) && is_scalar( $program['record_id'] ) ? trim( (string) $program['record_id'] ) : '';
	}

	/**
	 * Keep a debt after a fault the students sync caught in its retry: the time the form was finished, who saved it and
	 * as whom stay; the reason is the fault's.
	 *
	 * @param int    $user_id The account.
	 * @param string $reason  What went wrong.
	 */
	public static function keep_owed( $user_id, $reason ) {
		$owed = self::owed( $user_id );

		self::owe( $user_id, $owed ? $owed['by'] : 0, $owed ? $owed['as'] : self::AS_STUDENT, $reason, self::KIND_RETRY );
	}

	/**
	 * A Form 3 was just finished: set the student's Students rows on a track to Pending graduation.
	 *
	 * Never throws: whatever goes wrong in here becomes a debt, and the student's save goes on as it would have.
	 *
	 * While the record is frozen it moves, owes and asks nothing, and answers `frozen`, whatever the mode; in site mode
	 * it keeps the send (`META_SENT`), since the answers it is called for are written, so the daily run makes the move
	 * once the freeze is lifted; with the setting off it writes nothing. In site mode it moves the student's current
	 * enrollment instead (`finish_on_site()`): `set`, `already-set` (it is at Pending graduation already, or the site
	 * moved it for this program before: `blocks()`), `not-track` (none current, or the current one is not Enrolled), or
	 * `owed` (the move was refused and is tried once more at the end of the request).
	 *
	 * @param int   $student_id The student whose form it is.
	 * @param int   $actor_id   Who saved it: the student, or an Administrator for them.
	 * @param float $spent      Seconds of `BUDGET` the save has already used, on the answers' read before it.
	 * @return string What happened: `set`, `already-set`, `not-track` (the site's copy says no track), `not-in-base`
	 *                (the records hold no row on a track), `owed`, or `frozen`.
	 */
	public static function form_finished( $student_id, $actor_id, $spent = 0.0 ) {
		$student_id = (int) $student_id;
		$actor_id   = (int) $actor_id;

		// The freeze first: between the switch's last two steps the setting is on and the record still frozen. In site
		// mode the save that called this has written the answers already, so its send is kept for the daily run to move
		// once the freeze is lifted; with the setting off nothing is written.
		if ( self::frozen() ) {
			if ( self::on_site() ) {
				try {
					self::keep_send( $student_id );
				} catch ( \Throwable $fault ) {
					// Never the student's error: the answers are saved, and an Administrator can make the move.
					unset( $fault );
				}
			}

			return 'frozen';
		}

		if ( self::on_site() ) {
			return self::finish_on_site( $student_id, $actor_id );
		}

		$role = $actor_id === $student_id ? self::AS_STUDENT : self::AS_ADMINISTRATOR;

		try {
			return self::finish( $student_id, $actor_id, $role, (float) $spent );
		} catch ( \Throwable $fault ) {
			try {
				self::owe( $student_id, $actor_id, $role, $fault->getMessage(), self::KIND_RETRY );
			} catch ( \Throwable $also ) {
				// Nothing more can be kept; the student's save is still not theirs to lose over it.
				unset( $also );
			}

			return 'owed';
		}
	}

	/**
	 * The body of `form_finished()`.
	 *
	 * @param int    $student_id The student.
	 * @param int    $actor_id   Who saved the form.
	 * @param string $role       `student` or `administrator`.
	 * @param float  $spent      Seconds of the budget already used.
	 * @return string
	 */
	private static function finish( $student_id, $actor_id, $role, $spent ) {
		$program = WPCPM_Students_Sync::get_program( $student_id );
		$status  = WPCPM_Students_Sync::status_of( $program );

		if ( self::blocks( $student_id, $program ) ) {
			return 'already-set';
		}

		if ( ! WPCPM_Program::is_track( $status ) ) {
			return 'not-track';
		}

		$rows = self::rows_of( $student_id );

		if ( empty( $rows ) ) {
			self::owe( $student_id, $actor_id, $role, self::reason_no_row(), self::KIND_NO_ROW );

			return 'owed';
		}

		$result = self::attempt( $program, array_keys( $rows ), self::now() + self::BUDGET - max( 0.0, $spent ) );

		// What the records say now is what the card reads now: a row already at Pending graduation is listed at once.
		foreach ( $result['live'] as $record => $live ) {
			if ( '' !== $live && ! WPCPM_Program::is_track( $live ) && $live !== $rows[ $record ]['status'] ) {
				self::index( $rows[ $record ]['institution'], $record, $live );
			}
		}

		if ( 'owed' === $result['outcome'] ) {
			self::owe( $student_id, $actor_id, $role, $result['reason'], $result['kind'] );

			return 'owed';
		}

		if ( 'none' === $result['outcome'] ) {
			return 'not-in-base';
		}

		// From here on the write has landed: nothing may turn it into a debt but a marker the site could not keep.
		try {
			foreach ( array_keys( $result['written'] ) as $record ) {
				self::index( $rows[ $record ]['institution'], $record, WPCPM_Program::STATUS_PENDING );
			}
		} catch ( \Throwable $fault ) {
			unset( $fault );
		}

		if ( ! self::settled( $student_id, $actor_id, $role, $result['written'], $program, 'form', time() ) ) {
			self::owe( $student_id, $actor_id, $role, self::reason_unmarked(), self::KIND_RETRY );

			return 'owed';
		}

		return 'set';
	}

	/**
	 * `form_finished()` once the site keeps the record: the student's current enrollment moves to Pending graduation,
	 * on the `student` ground when the student sent the form, on `manager` when an Administrator saved it for them.
	 *
	 * Nothing is asked of Airtable; the account holds the kept send (`META_SENT`) until the move is made, then the set
	 * stamp (`META_SET`) that keeps it once a program, and the move's own history row is the record of it. A move refused (the person's lock held by another change, or a write the database did not take) is tried
	 * once more when the request ends, on `shutdown`, after the form's own work and every lock of this request is let
	 * go; a second send in the same request waits for the same one try.
	 *
	 * @param int $student_id The student.
	 * @param int $actor_id   Who saved the form.
	 * @return string `set`, `already-set`, `not-track` or `owed`.
	 */
	private static function finish_on_site( $student_id, $actor_id ) {
		$ground = $actor_id === $student_id ? WPCPM_Institution_Audit::GROUND_STUDENT : WPCPM_Institution_Audit::GROUND_MANAGER;

		try {
			$answer = self::move_to_pending( $student_id, $actor_id, $ground );
		} catch ( \Throwable $fault ) {
			// A fault is a refused move: never the student's error, and tried once more below.
			$answer = new WP_Error( 'wpcpm_pending_fault', $fault->getMessage() );
		}

		if ( is_string( $answer ) ) {
			return $answer;
		}

		if ( ! isset( self::$at_shutdown[ $student_id ] ) ) {
			self::$at_shutdown[ $student_id ] = true;

			add_action(
				'shutdown',
				static function () use ( $student_id, $actor_id, $ground ) {
					self::settle_at_shutdown( $student_id, $actor_id, $ground );
				}
			);
		}

		return 'owed';
	}

	/**
	 * Move a student's current enrollment to Pending graduation, as the enrollment reads now, keeping the send
	 * (`META_SENT`) until the move is known to be made.
	 *
	 * The stamp is written before the move is tried, and only when one is (the current enrollment is Enrolled, and the
	 * site has not moved it for this program before); it is deleted whenever the try ends at Pending graduation or with
	 * nothing to move. A refused move leaves it.
	 *
	 * @param int    $student_id The student.
	 * @param int    $actor_id   Who moves it.
	 * @param string $ground     The ground of the move.
	 * @param string $note       A note for the move's history row, or '' for none.
	 * @param string $via        What makes the move, for the set stamp: `site` (the save, or its try at the end of the
	 *                           request) or `daily` (the daily run).
	 * @return string|WP_Error `set`, `already-set`, `not-track`, or the move's refusal.
	 */
	private static function move_to_pending( $student_id, $actor_id, $ground, $note = '', $via = 'site' ) {
		$answer = self::try_move( $student_id, $actor_id, $ground, $note, $via );

		if ( is_string( $answer ) && '' !== get_user_meta( $student_id, self::META_SENT, true ) ) {
			delete_user_meta( $student_id, self::META_SENT );
		}

		return $answer;
	}

	/**
	 * The body of `move_to_pending()`: the enrollment read, the program row asked whether the site moved it for this
	 * program before, the stamp written before a move is tried, the move, and the set stamp once it is made.
	 *
	 * @param int    $student_id The student.
	 * @param int    $actor_id   Who moves it.
	 * @param string $ground     The ground of the move.
	 * @param string $note       A note for the move's history row, or '' for none.
	 * @param string $via        `site` or `daily`, for the set stamp.
	 * @return string|WP_Error
	 */
	private static function try_move( $student_id, $actor_id, $ground, $note = '', $via = 'site' ) {
		$post_id = WPCPM_Enrollments::current_of( $student_id );
		$record  = 0 !== $post_id ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $record || $record['removed'] ) {
			return 'not-track';
		}

		if ( WPCPM_Enrollment_States::PENDING === $record['state'] ) {
			return 'already-set';
		}

		if ( WPCPM_Enrollment_States::ENROLLED !== $record['state'] ) {
			return 'not-track';
		}

		// Once a program, as with the setting off: a student the site moved for this enrollment and track, whom an
		// Administrator has put back on them since, is not moved again by the same form finished once more. Read at
		// Enrolled, before the move, so the stamp below holds what this compares.
		$program = WPCPM_Students_Sync::get_program( $student_id );

		if ( self::blocks( $student_id, $program ) ) {
			return 'already-set';
		}

		// Kept first, so a request that ends before the move is made leaves the send to the daily run.
		self::keep_send( $student_id );

		$moved = WPCPM_Enrollment_States::move(
			$record['key'],
			WPCPM_Enrollment_States::PENDING,
			array(
				'actor'  => $actor_id,
				'ground' => $ground,
				'note'   => $note,
			)
		);

		// A move whose history row was refused while its state would not go back is made and announced all the same:
		// the enrollment is at Pending graduation, and nothing is left for this class to do but the set stamp.
		if ( true === $moved || ( is_wp_error( $moved ) && array( 'moved' => true ) === $moved->get_error_data() ) ) {
			self::stamp_moved( $student_id, $actor_id, $ground, $via, $program, $record['key'] );

			return 'set';
		}

		return is_wp_error( $moved ) ? $moved : new WP_Error( 'wpcpm_pending_move', '' );
	}

	/**
	 * Keep a Feedback form 3 send on the account (`META_SENT`), the time it was first kept, until its move is known to
	 * be made.
	 *
	 * @param int $user_id The student's account.
	 */
	private static function keep_send( $user_id ) {
		if ( '' === get_user_meta( $user_id, self::META_SENT, true ) ) {
			update_user_meta( $user_id, self::META_SENT, time() );
		}
	}

	/**
	 * After a move this class made in site mode: the set stamp (`META_SET`), with the keys `settled()` writes, so
	 * `blocks()` holds for this program as it does with the setting off.
	 *
	 * `report` and `track` are the program row's as it read at Enrolled, before the move; `records` names the
	 * enrollment moved; `finished` is the time the send was kept (`META_SENT`, written before the move); `by` and `as`
	 * are the move's: the student, an Administrator, or for the daily run nobody, as `system`. Never throws: the move is
	 * made, and a stamp the site could not keep loses only the guard.
	 *
	 * @param int    $student_id The student.
	 * @param int    $actor_id   Who made the move.
	 * @param string $ground     The ground it was made on.
	 * @param string $via        `site` or `daily`.
	 * @param array  $program    The program row as it read before the move.
	 * @param string $key        The key of the enrollment moved.
	 */
	private static function stamp_moved( $student_id, $actor_id, $ground, $via, array $program, $key ) {
		if ( WPCPM_Institution_Audit::GROUND_STUDENT === $ground ) {
			$as = self::AS_STUDENT;
		} elseif ( WPCPM_Institution_Audit::GROUND_MANAGER === $ground ) {
			$as = self::AS_ADMINISTRATOR;
		} else {
			$as = WPCPM_Institution_Audit::GROUND_SYSTEM;
		}

		try {
			$sent = (int) get_user_meta( $student_id, self::META_SENT, true );

			update_user_meta(
				$student_id,
				self::META_SET,
				array(
					'at'       => time(),
					'finished' => $sent > 0 ? $sent : time(),
					'by'       => (int) $actor_id,
					'as'       => $as,
					'records'  => array( (string) $key ),
					'via'      => (string) $via,
					'report'   => self::report_of( $program ),
					'track'    => WPCPM_Students_Sync::status_of( $program ),
				)
			);
		} catch ( \Throwable $fault ) {
			unset( $fault );
		}
	}

	/**
	 * The one more try of a refused move, when the request ends. The enrollment is read again first: one moved
	 * meanwhile, or no longer Enrolled, is left as it is. Refused again, one `enrollment_changed` row on the `system`
	 * ground says so, naming no person, and the send stays kept (`META_SENT`) for the daily run; nothing is owed to
	 * Airtable. A request ended before `shutdown` leaves the enrollment as it was, with no row and the send kept.
	 *
	 * @param int    $student_id The student.
	 * @param int    $actor_id   Who saved the form.
	 * @param string $ground     The ground of the move.
	 * @return string `set`, `already-set`, `not-track` or `owed`.
	 */
	private static function settle_at_shutdown( $student_id, $actor_id, $ground ) {
		unset( self::$at_shutdown[ $student_id ] );

		try {
			$answer = self::move_to_pending( $student_id, $actor_id, $ground );
		} catch ( \Throwable $fault ) {
			$answer = new WP_Error( 'wpcpm_pending_fault', $fault->getMessage() );
		}

		if ( is_string( $answer ) ) {
			return $answer;
		}

		try {
			$post_id = WPCPM_Enrollments::current_of( $student_id );
			$record  = 0 !== $post_id ? WPCPM_Enrollments::get( $post_id ) : null;

			if ( null !== $record ) {
				WPCPM_Institution_Audit::record_enrollment(
					array(
						'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
						'enrollment' => $record['key'],
						'subject'    => $record['key'],
						'actor'      => (int) $actor_id,
						'ground'     => WPCPM_Institution_Audit::GROUND_SYSTEM,
						'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
						'message'    => __( 'Feedback form 3 was sent, but the move to Pending graduation was refused. The daily run tries it again.', 'wpcredits-program-manager' ),
						'data'       => array( 'form3' => 'not moved' ),
					)
				);
			}
		} catch ( \Throwable $fault ) {
			unset( $fault );
		}

		return 'owed';
	}

	/**
	 * The accounts holding a Feedback form 3 sent in site mode whose move is not yet known to be made: one query.
	 *
	 * @return int[] Account IDs, in ID order; `array()` with the setting off, with no query.
	 */
	public static function sent_waiting() {
		if ( ! self::on_site() ) {
			return array();
		}

		$ids = array();

		foreach ( (array) get_users(
			array(
				'meta_key' => self::META_SENT,
				'fields'   => 'ID',
				'number'   => -1,
				'orderby'  => 'ID',
				'order'    => 'ASC',
			)
		) as $user ) {
			$id = is_object( $user ) ? (int) $user->ID : (int) $user;

			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		sort( $ids );

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The daily run's try of a kept send: the move to Pending graduation on the `system` ground, actor 0, its history
	 * row carrying a note that says why.
	 *
	 * While frozen it does nothing and answers `frozen`; with the setting off it does nothing and answers `not-site`;
	 * in either case the stamp is kept. It gives way to any later decision: when the enrollment's history holds a move
	 * of its state, by anybody and to any state, dated at or after the send's stamp, the stamp is deleted, nothing is
	 * moved and the answer is `superseded`. A history that cannot be read moves nothing. A refused move, or an
	 * unreadable history, answers `owed`, keeps the stamp and writes no row: the next day's run tries again. A program
	 * the site has moved the student for before (`blocks()`) answers `already-set` and lets the stamp go; a move made
	 * stamps the account as the save's own does, `via` `daily`.
	 *
	 * @param int $user_id The student's account.
	 * @return string `set`, `already-set`, `not-track`, `superseded`, `owed`, `frozen` or `not-site`.
	 */
	public static function settle_sent( $user_id ) {
		$user_id = (int) $user_id;

		if ( self::frozen() ) {
			return 'frozen';
		}

		if ( ! self::on_site() ) {
			return 'not-site';
		}

		try {
			if ( self::moved_since_sent( $user_id ) ) {
				delete_user_meta( $user_id, self::META_SENT );

				return 'superseded';
			}

			$answer = self::move_to_pending(
				$user_id,
				0,
				WPCPM_Institution_Audit::GROUND_SYSTEM,
				__( 'Feedback form 3 was sent earlier; the daily run made the move.', 'wpcredits-program-manager' ),
				'daily'
			);
		} catch ( \Throwable $fault ) {
			$answer = new WP_Error( 'wpcpm_pending_fault', $fault->getMessage() );
		}

		return is_string( $answer ) ? $answer : 'owed';
	}

	/**
	 * Whether the student's current enrollment was moved, to any state and by anybody, at or after the time of the kept
	 * send: its history (`WPCPM_Institution_Audit::entries_for_enrollment()`, every row) holds an `enrollment_moved` row
	 * dated then or later.
	 *
	 * @param int $user_id The student's account.
	 * @return bool False with no stamp or no current enrollment, which leave the decision to the move's own reading.
	 */
	private static function moved_since_sent( $user_id ) {
		$sent    = (int) get_user_meta( $user_id, self::META_SENT, true );
		$post_id = WPCPM_Enrollments::current_of( $user_id );
		$record  = 0 !== $post_id ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( $sent <= 0 || null === $record ) {
			return false;
		}

		$rows = WPCPM_Institution_Audit::entries_for_enrollment( $record['key'], 0 );

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['kind'], $row['time'] ) && WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $row['kind'] && (int) $row['time'] >= $sent ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Graduate a student today, or choose the later day the daily run graduates them on (design 11.1, decision 16).
	 *
	 * Refused while the record is frozen (the freeze's refusal); for a day that is not a `Y-m-d` that reads back to
	 * itself in UTC (`wpcpm_graduate_day`); for a day before today in UTC, and for any day but today on the `member`
	 * ground (`wpcpm_graduate_past`). Then, before anything is written, the enrollment must be one the `manager` ground
	 * may graduate, and a school's (`member`) only while `WPCPM_Institution_Students::graduation_offered()`, else the
	 * move's refusal; and the ground must be one that may make the move (today), or `manager` (a later day: a later day
	 * is an Administrator's), else the ground's refusal.
	 *
	 * **Today**: `WPCPM_Enrollments::patch_entries()` writes the graduation's `date`, the rest of it kept, and
	 * `WPCPM_Enrollment_States::move()` makes the move, the note in its history row; once the move is made, a day the
	 * enrollment carried is spent: cleared by the same hand. **A later day**: `patch()` writes `graduates_on` and the
	 * state stays; a note is kept in one more `enrollment_changed` row. The day already set, chosen again on an enrollment
	 * moved since it was chosen, is chosen now: one row "The graduation day was confirmed." says so, and the daily run
	 * counts it as the choice; not moved since, the press writes nothing. The note's row is written under the person's
	 * lock, taken again once `patch()` let it go, from a fresh read (`WPCPM_Enrollments::with_key()`): a record an
	 * erasure marked or erased since the day was written takes no note, and its refusal (`wpcpm_enr_erasing`,
	 * `wpcpm_enr_erased`, or `wpcpm_person_locked` while the lock is held elsewhere) is the answer, the day left as
	 * written; so is the note's row refused by the database (`wpcpm_audit_write`). A day more than `DAYS_AHEAD` days
	 * after today is refused (`wpcpm_graduate_far`) before anything is written. A refusal of `patch()` or `move()` is
	 * the answer as they gave it. A move refused after the date was written leaves that date until the Administrator presses again.
	 *
	 * The date alone is written, under the person's lock from the store's own fresh read, so what another request wrote
	 * of the graduation meanwhile (the certificate's day and track, a code) stays beside it.
	 *
	 * @param mixed $key  The enrollment's key, or an old Airtable ID it came from.
	 * @param mixed $day  The day, `Y-m-d`, UTC.
	 * @param array $args `actor` (0 for the system), `ground` (`manager`, `member` or `system`), `note` (trimmed).
	 * @return string|WP_Error `graduated`, `scheduled`, or why not.
	 */
	public static function graduate( $key, $day, array $args = array() ) {
		return self::graduate_on( $key, $day, $args, gmdate( 'Y-m-d', time() ) );
	}

	/**
	 * `graduate()` as of a day taken for today, so the daily run graduates on its own day.
	 *
	 * @param mixed  $key   The enrollment's key.
	 * @param mixed  $day   The day asked.
	 * @param array  $args  As `graduate()` takes them.
	 * @param string $today Today, `Y-m-d`, UTC.
	 * @return string|WP_Error
	 */
	private static function graduate_on( $key, $day, array $args, $today ) {
		if ( self::frozen() ) {
			return WPCPM_People_Freeze::refusal();
		}

		$actor  = isset( $args['actor'] ) ? $args['actor'] : 0;
		$ground = isset( $args['ground'] ) && is_string( $args['ground'] ) ? $args['ground'] : '';
		$note   = isset( $args['note'] ) && is_string( $args['note'] ) ? trim( $args['note'] ) : '';

		if ( ! self::is_day( $day ) ) {
			return new WP_Error( 'wpcpm_graduate_day', __( 'Choose a day.', 'wpcredits-program-manager' ) );
		}

		// A school graduates on the day it presses, or not at all.
		if ( $day < $today || ( WPCPM_Institution_Audit::GROUND_MEMBER === $ground && $day !== $today ) ) {
			return new WP_Error( 'wpcpm_graduate_past', __( 'Choose today or a later day.', 'wpcredits-program-manager' ) );
		}

		// A mistyped year would leave a student waiting for ever with nothing said.
		$farthest = DateTimeImmutable::createFromFormat( '!Y-m-d', $today, new DateTimeZone( 'UTC' ) )->modify( '+' . self::DAYS_AHEAD . ' days' )->format( 'Y-m-d' );

		if ( $day > $farthest ) {
			return new WP_Error( 'wpcpm_graduate_far', __( 'Choose a day within a year from today.', 'wpcredits-program-manager' ) );
		}

		$post_id = WPCPM_Enrollments::find_by_key( $key );
		$record  = 0 !== $post_id ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $record || $record['removed'] ) {
			return new WP_Error( 'wpcpm_enr_unknown', __( 'The enrollment was not found.', 'wpcredits-program-manager' ) );
		}

		// Asked before anything is written, so a move the enrollment does not allow leaves no date and no day behind.
		$from    = is_string( $record['state'] ) ? $record['state'] : '';
		$later   = $day !== $today;
		$offered = class_exists( 'WPCPM_Institution_Students' ) && WPCPM_Institution_Students::graduation_offered();

		if ( ! WPCPM_Enrollment_States::allowed( $from, WPCPM_Enrollment_States::GRADUATED, WPCPM_Institution_Audit::GROUND_MANAGER ) || ( WPCPM_Institution_Audit::GROUND_MEMBER === $ground && ! $offered ) ) {
			/* translators: 1: the state the enrollment is in, 2: the state asked for, each in its words. */
			return new WP_Error( 'wpcpm_move_refused', sprintf( __( 'This enrollment cannot move from %1$s to %2$s.', 'wpcredits-program-manager' ), WPCPM_Enrollment_States::words( $from ), WPCPM_Enrollment_States::words( WPCPM_Enrollment_States::GRADUATED ) ) );
		}

		if ( $later ? WPCPM_Institution_Audit::GROUND_MANAGER !== $ground : ! WPCPM_Enrollment_States::allowed( $from, WPCPM_Enrollment_States::GRADUATED, $ground ) ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		if ( $later ) {
			$changes = WPCPM_Enrollments::patch( $post_id, array( 'graduates_on' => $day ), $actor, $ground );

			if ( is_wp_error( $changes ) ) {
				return $changes;
			}

			// The day already set, chosen again after a move: the store writes nothing, so this row is the choice.
			if ( array() === $changes && self::moved_since_chosen( $record ) ) {
				$confirmed = WPCPM_Institution_Audit::record_enrollment(
					array(
						'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
						'enrollment' => $record['key'],
						'subject'    => $record['key'],
						'actor'      => (int) $actor,
						'ground'     => $ground,
						'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
						'message'    => __( 'The graduation day was confirmed.', 'wpcredits-program-manager' ),
						'data'       => array( 'confirmed' => $day ),
					)
				);

				if ( is_wp_error( $confirmed ) ) {
					return $confirmed;
				}
			}

			// The note is the person's: its row is written under the person's lock, taken again after the store's patch
			// let it go, from a fresh read, and refused for a record an erasure has marked or erased since the day was
			// written, so no erasure finds the record done while the note stays. A row the database refused is the
			// answer, never `scheduled`.
			if ( '' !== $note ) {
				$noted = WPCPM_Enrollments::with_key(
					$record['key'],
					static function () use ( $record, $actor, $ground, $note ) {
						$row = WPCPM_Institution_Audit::record_enrollment(
							array(
								'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
								'enrollment' => $record['key'],
								'subject'    => $record['key'],
								'actor'      => (int) $actor,
								'ground'     => $ground,
								'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
								'message'    => __( 'A note was kept with the graduation day.', 'wpcredits-program-manager' ),
								'data'       => array( 'note' => $note ),
							)
						);

						return is_wp_error( $row ) ? $row : true;
					}
				);

				if ( is_wp_error( $noted ) ) {
					return $noted;
				}
			}

			return 'scheduled';
		}

		$changes = WPCPM_Enrollments::patch_entries( $post_id, 'graduation', array( 'date' => $day ), array(), $actor, $ground );

		if ( is_wp_error( $changes ) ) {
			return $changes;
		}

		$moved = WPCPM_Enrollment_States::move(
			$record['key'],
			WPCPM_Enrollment_States::GRADUATED,
			array(
				'actor'  => $actor,
				'ground' => $ground,
				'note'   => $note,
			)
		);

		if ( true !== $moved ) {
			return $moved;
		}

		// The day is spent by the move it asked for: cleared after it, never before, so a refused move keeps it. A
		// request that ends here leaves a day the daily run drops after the enrollment's next move.
		$spent = WPCPM_Enrollments::get( $post_id );

		if ( null !== $spent && '' !== $spent['graduates_on'] ) {
			WPCPM_Enrollments::patch( $post_id, array( 'graduates_on' => '' ), $actor, $ground );
		}

		return 'graduated';
	}

	/**
	 * Whether a value is a day: a `Y-m-d` that reads back to itself in UTC.
	 *
	 * @param mixed $day The value.
	 * @return bool
	 */
	private static function is_day( $day ) {
		if ( ! is_string( $day ) ) {
			return false;
		}

		$read = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, new DateTimeZone( 'UTC' ) );

		return false !== $read && $read->format( 'Y-m-d' ) === $day;
	}

	/**
	 * Hook the daily run and the whole rebuild to their events, and schedule the daily event when it is not
	 * scheduled. Called from `wpcpm_bootstrap()`; the daily event is scheduled with the setting off too, and runs
	 * nothing then. The rebuild's event is booked only by a daily run.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::CRON_DAILY, array( __CLASS__, 'on_daily_event' ) );
		add_action( self::CRON_REBUILD, array( __CLASS__, 'on_rebuild_event' ) );

		if ( ! wp_next_scheduled( self::CRON_DAILY ) ) {
			self::schedule();
		}
	}

	/**
	 * The daily event's callback: `run_daily()`, whose answer an event has no use for.
	 *
	 * @return void
	 */
	public static function on_daily_event(): void {
		self::run_daily();
	}

	/**
	 * The rebuild event's callback: `run_rebuild()`, whose answer an event has no use for.
	 *
	 * @return void
	 */
	public static function on_rebuild_event(): void {
		self::run_rebuild();
	}

	/**
	 * Put the daily event on the clock at the next 00:15 UTC, when it is not there.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_DAILY ) ) {
			wp_schedule_event( self::next_run( time() ), 'daily', self::CRON_DAILY );
		}
	}

	/**
	 * Take the daily event, and a rebuild it booked, off the clock.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_DAILY );
		wp_clear_scheduled_hook( self::CRON_REBUILD );
	}

	/**
	 * The next 00:15 UTC after a time, whatever the site's own zone.
	 *
	 * @param int $now Unix time.
	 * @return int
	 */
	public static function next_run( $now ) {
		$now   = (int) $now;
		$today = $now - ( $now % DAY_IN_SECONDS ) + 15 * MINUTE_IN_SECONDS;

		return $today > $now ? $today : $today + DAY_IN_SECONDS;
	}

	/**
	 * The daily event's callback: `daily()`, one run at a time.
	 *
	 * With the setting off it answers `daily()`'s zeros having read the setting and nothing else, and takes no lock.
	 * While another request holds the run's lock (a second cron request, or a command run by hand, beside the first) it
	 * answers false and does nothing; a run cut short holds the lock for `DAILY_LOCK_TTL` at most.
	 *
	 * @return array|false What `daily()` answered, or false while another run holds the lock.
	 */
	public static function run_daily() {
		if ( ! self::on_site() ) {
			return self::daily_zeros();
		}

		$token = WPCPM_Lock::take( self::DAILY_LOCK, self::DAILY_LOCK_TTL );

		if ( '' === $token ) {
			return false;
		}

		try {
			return self::daily( time() );
		} finally {
			WPCPM_Lock::release( self::DAILY_LOCK, $token );
		}
	}

	/**
	 * The rebuild's event: `WPCPM_People_Views::rebuild_whole()`, one at a time, in a request of its own, so a host's
	 * time limit that cuts it never cuts the daily run's other steps.
	 *
	 * With the setting off it reads the setting and nothing else; frozen, the setting and the freeze; and does nothing.
	 * While another request holds its lock it answers `busy`. Else it writes `OPT_REBUILD` with the outcome `running`
	 * and the time it began, rebuilds, and writes the time it ended, the seconds and the outcome (`done`, or the code
	 * of the refusal or the fault), with no name and no key.
	 *
	 * @return string The outcome, `busy`, or '' when it did nothing.
	 */
	public static function run_rebuild() {
		if ( ! self::on_site() || self::frozen_now() ) {
			return '';
		}

		$token = WPCPM_Lock::take( self::REBUILD_LOCK, self::REBUILD_LOCK_TTL );

		if ( '' === $token ) {
			return 'busy';
		}

		$started = microtime( true );

		try {
			// Said before it rebuilds: a run the host cuts leaves `running` with the time it began.
			update_option(
				self::OPT_REBUILD,
				array(
					'at'      => time(),
					'seconds' => 0,
					'outcome' => 'running',
				),
				false
			);

			try {
				$done    = WPCPM_People_Views::rebuild_whole();
				$outcome = is_wp_error( $done ) ? $done->get_error_code() : ( is_array( $done ) ? 'done' : self::DAILY_FAULT );
			} catch ( \Throwable $fault ) {
				unset( $fault );
				$outcome = self::DAILY_FAULT;
			}

			update_option(
				self::OPT_REBUILD,
				array(
					'at'      => time(),
					'seconds' => round( microtime( true ) - $started, 3 ),
					'outcome' => $outcome,
				),
				false
			);

			return $outcome;
		} finally {
			WPCPM_Lock::release( self::REBUILD_LOCK, $token );
		}
	}

	/**
	 * The daily run, once the site keeps the record and while it is not frozen; else its zeros, at once.
	 *
	 * In this order, each step's answer under its key:
	 *
	 * 1. `graduated`, `failed`, `dropped`: one query asks for the enrollments whose `graduates_on` is today or earlier
	 *    (compared as a `DATE`) at a state of an enrolled student (Enrolled, Paused, Pending graduation), and each is
	 *    read again. One moved since its day was chosen, by anybody and in any direction, has the day cleared, one
	 *    history row saying so, and nothing moved: its key in `dropped`. Else it is graduated today on the `system`
	 *    ground by nobody, the day spent once the move is made. What the store refused, or what threw, is in `failed`,
	 *    key => code; its day is kept for the next night. A student whose graduation was made and whose listener then
	 *    threw is listed under `failed` although graduated.
	 * 2. `sends`: each kept Feedback form 3 send (`sent_waiting()`) settled (`settle_sent()`), the count of each outcome.
	 * 3. `accounts`: `WPCPM_People_Accounts::follow()` for every enrollment at Enrolled that no account holds, `asked`
	 *    and `given` (an account holds it now); an address the class cannot serve is its answer, not the run's failure.
	 *    Null when that class is not loaded.
	 * 4. `roles`: `WPCPM_People_Accounts::heal()`'s answer; null when it is not there.
	 * 5. `codes`: the answer of the certificate codes' `settle_imported()`; null when it is not there.
	 * 6. `retained`: `WPCPM_People_Privacy::retain()`'s answer; `array()` when that class is not loaded.
	 * 7. `pictures`: how many screenshot files no enrollment names were deleted (`WPCPM_Report_Pictures::sweep()`); null
	 *    when that class is not loaded.
	 * 8. `views`: the whole rebuild booked as an event of its own a minute later (`booked`, never two), or what kept it
	 *    from booking.
	 *
	 * Steps 1 to 7 run inside one `WPCPM_People_Views::batch()`, so the people they change are rebuilt once. A step
	 * that throws holds `wpcpm_daily_fault`, and one that answers an error holds its code; the steps after it run. The
	 * mode and the freeze are asked afresh before each step and before each record of the first three: the setting
	 * turned off, or a freeze begun, during the run stops it there, what was done is answered, and each step passed over
	 * holds `wpcpm_daily_off` or `wpcpm_people_frozen`. Run twice in a day it changes nothing more.
	 *
	 * @param int $now Unix time of the run; 0 for now.
	 * @return array `graduated` (int), `failed`, `dropped`, `sends`, `accounts`, `roles`, `codes`, `retained`, `pictures`, `views`.
	 */
	public static function daily( $now = 0 ): array {
		$answer = self::daily_zeros();

		if ( ! self::on_site() || self::frozen_now() ) {
			return $answer;
		}

		$now   = $now > 0 ? (int) $now : time();
		$today = gmdate( 'Y-m-d', $now );
		$stop  = '';

		$steps = static function () use ( &$answer, &$stop, $now, $today ) {
			$stop = self::daily_graduations( $today, $answer );

			// Each step after the graduations, or null for one whose class or method is not there.
			$todo = array(
				'sends'    => array( __CLASS__, 'daily_sends' ),
				'accounts' => class_exists( 'WPCPM_People_Accounts' ) ? array( __CLASS__, 'daily_accounts' ) : null,
				'roles'    => is_callable( array( 'WPCPM_People_Accounts', 'heal' ) ) ? static function () {
					return WPCPM_People_Accounts::heal();
				} : null,
				'codes'    => is_callable( array( 'WPCPM_Certificate_Codes', 'settle_imported' ) ) ? static function () {
					return call_user_func( array( 'WPCPM_Certificate_Codes', 'settle_imported' ) );
				} : null,
				'retained' => class_exists( 'WPCPM_People_Privacy' ) ? static function () use ( $now ) {
					return call_user_func( array( 'WPCPM_People_Privacy', 'retain' ), $now );
				} : null,
				'pictures' => class_exists( 'WPCPM_Report_Pictures' ) ? static function () use ( $now ) {
					return WPCPM_Report_Pictures::sweep( $now );
				} : null,
			);

			foreach ( $todo as $key => $step ) {
				if ( '' !== $stop ) {
					$answer[ $key ] = $stop;
				} elseif ( null !== $step ) {
					$stop = self::daily_step( $answer, $key, $step );
				}
			}
		};

		if ( class_exists( 'WPCPM_People_Views' ) ) {
			WPCPM_People_Views::batch( $steps );
		} else {
			$steps();
		}

		$answer['views'] = '' !== $stop ? $stop : self::stop_reason();

		if ( '' === $answer['views'] ) {
			$answer['views'] = self::book_rebuild();
		}

		return $answer;
	}

	/**
	 * What `daily()` answers when it does nothing.
	 *
	 * @return array
	 */
	private static function daily_zeros() {
		return array(
			'graduated' => 0,
			'failed'    => array(),
			'dropped'   => array(),
			'sends'     => array(),
			'accounts'  => null,
			'roles'     => null,
			'codes'     => null,
			'retained'  => array(),
			'pictures'  => null,
			'views'     => null,
		);
	}

	/**
	 * What stops the daily run now, asked afresh: `wpcpm_daily_off` once the site no longer keeps the record (a way
	 * back taken during the run), `wpcpm_people_frozen` while frozen, '' to go on.
	 *
	 * @return string
	 */
	private static function stop_reason() {
		if ( ! self::on_site() ) {
			return self::DAILY_OFF;
		}

		return self::frozen_now() ? self::DAILY_FROZEN : '';
	}

	/**
	 * Run one step of the daily run, its answer under its key, after asking what stops the run.
	 *
	 * @param array    $answer The run's answer, written here.
	 * @param string   $key    The step's key.
	 * @param callable $step   The step, given one argument by reference that a loop sets to what stopped it.
	 * @return string What stopped the run, before the step (its key then holds it) or within it; '' to go on.
	 */
	private static function daily_step( array &$answer, $key, callable $step ) {
		$stop = self::stop_reason();

		if ( '' !== $stop ) {
			$answer[ $key ] = $stop;

			return $stop;
		}

		try {
			$done = call_user_func_array( $step, array( &$stop ) );
		} catch ( \Throwable $fault ) {
			unset( $fault );
			$done = self::DAILY_FAULT;
		}

		$answer[ $key ] = is_wp_error( $done ) ? $done->get_error_code() : $done;

		return $stop;
	}

	/**
	 * Step 1 of the daily run: the day's graduations and the days dropped, what stops the run asked before each record.
	 *
	 * @param string $today  Today, `Y-m-d`, UTC.
	 * @param array  $answer The run's answer: `graduated`, `failed` and `dropped` written here.
	 * @return string What stopped it, or ''.
	 */
	private static function daily_graduations( $today, array &$answer ) {
		try {
			$due = self::due( $today );
		} catch ( \Throwable $fault ) {
			unset( $fault );
			$answer['graduated'] = self::DAILY_FAULT;

			return self::stop_reason();
		}

		foreach ( $due as $post_id ) {
			$stop = self::stop_reason();

			if ( '' !== $stop ) {
				return $stop;
			}

			try {
				$record = WPCPM_Enrollments::get( $post_id );

				// Read again: the day must still be come, at a state the run reads.
				if ( null === $record || $record['removed'] || ! self::is_day( $record['graduates_on'] ) || $record['graduates_on'] > $today || ! in_array( $record['state'], self::graduating_states(), true ) ) {
					continue;
				}

				if ( self::moved_since_chosen( $record ) ) {
					$done = self::drop_day( $record );

					if ( true === $done ) {
						$answer['dropped'][] = $record['key'];
					} else {
						$answer['failed'][ $record['key'] ] = $done->get_error_code();
					}

					continue;
				}

				$done = self::graduate_on(
					$record['key'],
					$today,
					array(
						'actor'  => 0,
						'ground' => WPCPM_Institution_Audit::GROUND_SYSTEM,
					),
					$today
				);
			} catch ( \Throwable $fault ) {
				unset( $fault );
				$done = null;
			}

			if ( 'graduated' === $done ) {
				++$answer['graduated'];
			} elseif ( isset( $record['key'] ) ) {
				$answer['failed'][ $record['key'] ] = is_wp_error( $done ) ? $done->get_error_code() : self::DAILY_FAULT;
			}
		}

		return '';
	}

	/**
	 * The states of an enrolled student, from which the daily run graduates an enrollment or drops its day: the current
	 * states but Waiting for a decision.
	 *
	 * @return string[]
	 */
	private static function graduating_states() {
		return array_values( array_diff( WPCPM_Enrollment_States::current_states(), array( WPCPM_Enrollment_States::REGISTERED ) ) );
	}

	/**
	 * The enrollments whose graduation day has come, at a state of an enrolled student: one query, the day compared
	 * as a `DATE`, by post ID.
	 *
	 * @param string $today Today, `Y-m-d`, UTC.
	 * @return int[]
	 */
	private static function due( $today ) {
		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::READ_STATUSES,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, on the few enrollments given a day.
				'meta_query'       => array(
					'relation' => 'AND',
					array(
						'key'     => WPCPM_Enrollments::META_GRADUATES_ON,
						'value'   => $today,
						'compare' => '<=',
						'type'    => 'DATE',
					),
					array(
						'key'     => WPCPM_Enrollments::META_STATE,
						'value'   => self::graduating_states(),
						'compare' => 'IN',
					),
				),
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Whether an enrollment was moved since its graduation day was chosen.
	 *
	 * Read from its history alone, every row: the day was chosen by the newest `enrollment_changed` row whose
	 * `graduates_on` change wrote that day (each change of the day writes one, `patch()` refusing a change its row
	 * cannot hold), or that confirmed it (`graduate()` choosing the day already set), and a move is an
	 * `enrollment_moved` row; no other change counts. Rows are ordered by their post IDs, which the database
	 * gives in the order the rows were written, so two changes in one second are never mistaken for each other. A day
	 * no row chose cannot be shown to be unmoved, and counts as moved.
	 *
	 * @param array $record The enrollment, as the store reads it.
	 * @return bool
	 */
	private static function moved_since_chosen( array $record ) {
		$rows = WPCPM_Institution_Audit::entries_for_enrollment( $record['key'], 0 );

		$chosen = 0;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['kind'], $row['id'] ) || WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED !== $row['kind'] ) {
				continue;
			}

			$set       = isset( $row['data']['graduates_on']['to'] ) && $record['graduates_on'] === $row['data']['graduates_on']['to'];
			$confirmed = isset( $row['data']['confirmed'] ) && $record['graduates_on'] === $row['data']['confirmed'];

			if ( $set || $confirmed ) {
				$chosen = max( $chosen, (int) $row['id'] );
			}
		}

		if ( 0 === $chosen ) {
			return true;
		}

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['kind'], $row['id'] ) && WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $row['kind'] && (int) $row['id'] > $chosen ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Drop a graduation day the enrollment was moved after: the day cleared on the `system` ground by nobody, then one
	 * history row saying why. Nothing is moved. The day is cleared first: a sentence that is refused leaves the day
	 * cleared with the store's own "Graduation day changed." row and no reason, where the other order would write the
	 * sentence again every night the clearing is refused.
	 *
	 * @param array $record The enrollment, as the store reads it.
	 * @return true|WP_Error The store's refusal, with the day kept.
	 */
	private static function drop_day( array $record ) {
		$cleared = WPCPM_Enrollments::patch( $record['post_id'], array( 'graduates_on' => '' ), 0, WPCPM_Institution_Audit::GROUND_SYSTEM );

		if ( is_wp_error( $cleared ) ) {
			return $cleared;
		}

		WPCPM_Institution_Audit::record_enrollment(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
				'enrollment' => $record['key'],
				'subject'    => $record['key'],
				'actor'      => 0,
				'ground'     => WPCPM_Institution_Audit::GROUND_SYSTEM,
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => __( 'The graduation day was dropped: the enrollment was moved after the day was chosen.', 'wpcredits-program-manager' ),
				'data'       => array( 'dropped' => $record['graduates_on'] ),
			)
		);

		return true;
	}

	/**
	 * Step 7 of the daily run: book the whole rebuild a minute later, unless one is booked. Called while the event runs
	 * (core takes a single event off the clock before running it), it books a second, which answers busy or rebuilds
	 * again.
	 *
	 * @return string `booked`, or what kept it from booking.
	 */
	private static function book_rebuild() {
		if ( wp_next_scheduled( self::CRON_REBUILD ) ) {
			return 'booked';
		}

		$booked = wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_REBUILD, array(), true );

		if ( is_wp_error( $booked ) ) {
			return $booked->get_error_code();
		}

		return false === $booked ? 'wpcpm_daily_not_booked' : 'booked';
	}

	/**
	 * Step 2 of the daily run: each kept Feedback form 3 send settled, what stops the run asked before each.
	 *
	 * @param string $stop Set to what stopped it.
	 * @return array Outcome => how many.
	 */
	private static function daily_sends( &$stop ) {
		$counts = array();

		foreach ( self::sent_waiting() as $user_id ) {
			$stop = self::stop_reason();

			if ( '' !== $stop ) {
				return $counts;
			}

			$outcome            = self::settle_sent( $user_id );
			$counts[ $outcome ] = ( isset( $counts[ $outcome ] ) ? $counts[ $outcome ] : 0 ) + 1;
		}

		return $counts;
	}

	/**
	 * Step 3 of the daily run: an account for every enrollment at Enrolled that no account holds, what stops the run
	 * asked before each.
	 *
	 * @param string $stop Set to what stopped it.
	 * @return array `asked`, and `given` (how many an account holds now).
	 */
	private static function daily_accounts( &$stop ) {
		$done = array(
			'asked' => 0,
			'given' => 0,
		);

		foreach ( self::held_by_address() as $key ) {
			$stop = self::stop_reason();

			if ( '' !== $stop ) {
				return $done;
			}

			++$done['asked'];

			try {
				$followed = WPCPM_People_Accounts::follow( $key );
			} catch ( \Throwable $fault ) {
				unset( $fault );
				$followed = null;
			}

			if ( is_array( $followed ) && ! empty( $followed['account'] ) ) {
				++$done['given'];
			}
		}

		return $done;
	}

	/**
	 * The keys of the enrollments at Enrolled that no account holds: one query, then their meta in one read, by post ID.
	 *
	 * @return string[]
	 */
	private static function held_by_address() {
		$ids = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => WPCPM_Enrollments::POST_TYPE,
					'post_status'      => WPCPM_Enrollments::READ_STATUSES,
					// An author of 0 filters nothing in a query, so the posts of no account are asked for by author__in.
					'author__in'       => array( 0 ),
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- once a day.
					'meta_key'         => WPCPM_Enrollments::META_STATE,
					'meta_value'       => WPCPM_Enrollment_States::ENROLLED,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			)
		);

		if ( array() !== $ids ) {
			update_meta_cache( 'post', $ids );
		}

		$keys = array();

		// The database compares a meta value without regard to letter case: only the state stored exactly counts.
		foreach ( $ids as $id ) {
			$key = get_post_meta( $id, WPCPM_Enrollments::META_KEY, true );

			if ( WPCPM_Enrollment_States::ENROLLED === get_post_meta( $id, WPCPM_Enrollments::META_STATE, true ) && WPCPM_People_Keys::is_enrollment_key( $key ) ) {
				$keys[] = (string) $key;
			}
		}

		return $keys;
	}

	/**
	 * Whether the record is frozen, asked afresh: a run that began before a freeze must see it begin. The freeze's own
	 * fresh read when it has one, else `holds()`.
	 *
	 * @return bool
	 */
	private static function frozen_now() {
		if ( ! class_exists( 'WPCPM_People_Freeze' ) ) {
			return false;
		}

		return (bool) WPCPM_People_Freeze::holds_fresh();
	}

	/**
	 * Whether the record is frozen for the move.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Whether the site keeps the students' record.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Try an owed status again, at the end of a students sync run, for one owing account.
	 *
	 * - An account the run no longer knows as a student, or whose program status is no longer a track (Graduate, a
	 *   drop-out, Pending graduation already, anything not a track): the debt is cleared, nothing written.
	 * - No Students row joined to it: the debt stays, with the no-row reason.
	 * - Rows the run holds at a track: each is read live and written when it is still on a track and still the
	 *   student's (`attempt()`); a row now at another status settles the debt for that row.
	 *
	 * While the record is frozen it does nothing and answers the freeze's refusal; once the site keeps the record it
	 * does nothing and answers `array()`: nothing is owed to Airtable then.
	 *
	 * @param int        $user_id  The student's account.
	 * @param array      $rows     Students record ID => the status this run read for it, the rows the run joined to it.
	 * @param bool       $known    Whether the run read the account's reports row.
	 * @param float|null $deadline When the sync's retry step runs out (`STEP_BUDGET`), or null for none.
	 * @return string[]|WP_Error The record IDs written, an empty list when nothing was, or why a write is still owed,
	 *                           with the client's own error under `cause` in the data when there was one; or the
	 *                           freeze's refusal, `wpcpm_people_frozen`.
	 */
	public static function retry( $user_id, array $rows, $known, $deadline = null ) {
		if ( self::frozen() ) {
			return WPCPM_People_Freeze::refusal();
		}

		if ( self::on_site() ) {
			return array();
		}

		$user_id = (int) $user_id;
		$owed    = self::owed( $user_id );

		if ( empty( $owed ) ) {
			return array();
		}

		$program = WPCPM_Students_Sync::get_program( $user_id );
		$status  = WPCPM_Students_Sync::status_of( $program );

		// The write landed although its answer timed out, and the records have since copied the Students row's status to
		// the reports row: the program status reads Pending graduation for the debt's own reports record. That is the
		// site's own write, settled with no read and no write, under the debt's track and from the debt's first day.
		if ( null !== $owed['report'] && null !== $owed['track'] && $known && WPCPM_Program::STATUS_PENDING === $status
			&& self::report_of( $program ) === $owed['report'] ) {
			$held = array_fill_keys( array_map( 'strval', array_keys( $rows ) ), $owed['track'] );

			if ( ! self::settled( $user_id, $owed['by'], $owed['as'], $held, array_merge( $program, array( 'program' => $owed['track'] ) ), 'sync', $owed['at'], array_keys( $held ) ) ) {
				self::owe( $user_id, $owed['by'], $owed['as'], self::reason_unmarked(), self::KIND_RETRY );

				return new WP_Error( 'wpcpm_pending_unmarked', self::reason_unmarked() );
			}

			return array();
		}

		// Only for the program it was made for: a debt naming none (round 1's shape, on trial copies only), another
		// reports record or another track is cleared; the student's new program asks its own Form 3. Nor while the site's
		// earlier write for this program stands (`blocks()`), nor for an account the run did not read, nor off a track.
		if ( null === $owed['report'] || null === $owed['track'] || self::report_of( $program ) !== $owed['report'] || $status !== $owed['track']
			|| ! $known || ! WPCPM_Program::is_track( $status ) || self::blocks( $user_id, $program ) ) {
			delete_user_meta( $user_id, self::META_OWED );

			return array();
		}

		// Kept, and not named in the run report: no run can pay it until the row exists, and the card says so.
		if ( empty( $rows ) ) {
			self::owe( $user_id, $owed['by'], $owed['as'], self::reason_no_row(), self::KIND_NO_ROW );

			return array();
		}

		// The rows the run holds at a track, and at Pending graduation: one of those may be the site's own write, which
		// landed although its answer never came.
		$candidates = array();

		foreach ( $rows as $record => $held ) {
			$held = trim( (string) $held );

			if ( WPCPM_Program::is_track( $held ) || WPCPM_Program::STATUS_PENDING === $held ) {
				$candidates[] = (string) $record;
			}
		}

		if ( empty( $candidates ) ) {
			delete_user_meta( $user_id, self::META_OWED );

			return array();
		}

		$result = self::attempt( $program, $candidates, $deadline );

		if ( 'owed' === $result['outcome'] ) {
			self::owe( $user_id, $owed['by'], $owed['as'], $result['reason'], $result['kind'] );

			return new WP_Error( 'wpcpm_pending_owed', $result['reason'], array( 'cause' => $result['error'] ) );
		}

		// A row read now at Pending graduation, for the debt's own program: the site's write, settled as its own.
		$landed = array();

		foreach ( $result['live'] as $record => $live ) {
			if ( WPCPM_Program::STATUS_PENDING === $live ) {
				$landed[ $record ] = $owed['track'];
			}
		}

		$settled = $result['written'] + $landed;

		if ( empty( $settled ) ) {
			delete_user_meta( $user_id, self::META_OWED );

			return array();
		}

		if ( ! self::settled( $user_id, $owed['by'], $owed['as'], $settled, $program, 'sync', $owed['at'], array_keys( $landed ) ) ) {
			self::owe( $user_id, $owed['by'], $owed['as'], self::reason_unmarked(), self::KIND_RETRY );

			return new WP_Error( 'wpcpm_pending_unmarked', self::reason_unmarked() );
		}

		return array_keys( $settled );
	}

	/**
	 * Read each row live and write Pending graduation to the ones still on a track and still the student's.
	 *
	 * Checked before any read: the settings name a Students table and a status column. A row is the student's when the
	 * address on it, read now, is the address the site holds for the student's reports row: the pair the sync's join
	 * matched, never anything typed on a form. With a deadline, each request is given what is left of it, up to
	 * `REQUEST_MAX` seconds, and one with under a second left is not sent: the write is owed and the sync makes it.
	 *
	 * @param array      $program  The student's program row (`WPCPM_Students_Sync::get_program()`).
	 * @param string[]   $records  Students record IDs to read.
	 * @param float|null $deadline When the save's budget runs out, or null for the sync, which has no one waiting.
	 * @return array `outcome` (`set`, `none` or `owed`), `reason` and `kind` (for `owed`), `error` (the client's own
	 *               error, when one stopped it), `written` (record ID => the track it was at), `live` (record ID => the
	 *               status read now).
	 */
	private static function attempt( array $program, array $records, $deadline ) {
		$out      = array(
			'outcome' => 'none',
			'reason'  => '',
			'kind'    => self::KIND_RETRY,
			'error'   => null,
			'written' => array(),
			'live'    => array(),
		);
		$settings = WPCPM_Settings::get();
		$table    = isset( $settings['students_table'] ) ? trim( (string) $settings['students_table'] ) : '';
		$fields   = WPCPM_Mentors_Sync::fields();
		$column   = self::column();
		$address  = isset( $fields['student_email'] ) && is_string( $fields['student_email'] ) ? $fields['student_email'] : '';

		if ( '' === $table || '' === $column ) {
			$out['outcome'] = 'owed';
			$out['reason']  = __( 'The settings name no Students table or status column.', 'wpcredits-program-manager' );
			$out['error']   = new WP_Error( 'wpcpm_pending_no_column', $out['reason'] );

			return $out;
		}

		$airtable = new WPCPM_Airtable( $settings );
		$email    = strtolower( trim( isset( $program['email'] ) && is_scalar( $program['email'] ) ? (string) $program['email'] : '' ) );
		$tracked  = array();
		$other    = false;
		$unknown  = false;

		foreach ( $records as $record ) {
			if ( ! self::room( $airtable, $deadline ) ) {
				$out['outcome'] = 'owed';
				$out['reason']  = self::reason_time();

				return $out;
			}

			$read = $airtable->get_record( $table, $record );

			if ( is_wp_error( $read ) ) {
				$out['outcome'] = 'owed';
				$out['reason']  = $read->get_error_message();
				$out['error']   = $read;

				return $out;
			}

			$live = trim( WPCPM_Airtable::flatten( isset( $read['fields'][ $column ] ) ? $read['fields'][ $column ] : '' ) );

			$out['live'][ $record ] = $live;

			if ( ! WPCPM_Program::is_track( $live ) ) {
				continue;
			}

			$on_row = strtolower( trim( WPCPM_Airtable::flatten( '' !== $address && isset( $read['fields'][ $address ] ) ? $read['fields'][ $address ] : '' ) ) );

			if ( '' === $email ) {
				$unknown = true;
				continue;
			}

			if ( $on_row !== $email ) {
				$other = true;
				continue;
			}

			$tracked[ $record ] = $live;
		}

		if ( empty( $tracked ) ) {
			if ( $unknown ) {
				$out['outcome'] = 'owed';
				$out['reason']  = __( 'The site holds no email address for this student, so their Students row cannot be matched to them and was not written.', 'wpcredits-program-manager' );
				$out['kind']    = self::KIND_NO_ROW;
			} elseif ( $other ) {
				$out['outcome'] = 'owed';
				$out['reason']  = self::reason_other();
				$out['kind']    = self::KIND_OTHER_EMAIL;
			}

			return $out;
		}

		if ( ! self::room( $airtable, $deadline ) ) {
			$out['outcome'] = 'owed';
			$out['reason']  = self::reason_time();

			return $out;
		}

		$cells = array();

		foreach ( array_keys( $tracked ) as $record ) {
			$cells[] = array(
				'id'     => (string) $record,
				'fields' => array( $column => WPCPM_Program::STATUS_PENDING ),
			);
		}

		$result = $airtable->update_records( $table, $cells );

		if ( is_wp_error( $result ) ) {
			$out['outcome'] = 'owed';
			$out['reason']  = $result->get_error_message();
			$out['error']   = $result;

			return $out;
		}

		$out['outcome'] = 'set';
		$out['written'] = $tracked;

		return $out;
	}

	/**
	 * Whether there is room for one more request before the deadline, and give the client what is left of it.
	 *
	 * @param WPCPM_Airtable $airtable The save's client.
	 * @param float|null     $deadline When the budget runs out, or null for no budget.
	 * @return bool
	 */
	private static function room( WPCPM_Airtable $airtable, $deadline ) {
		if ( null === $deadline ) {
			return true;
		}

		$left = (float) $deadline - self::now();

		if ( $left < 1 ) {
			return false;
		}

		$airtable->set_timeout( min( (float) self::REQUEST_MAX, $left ) );

		return true;
	}

	/**
	 * What an account owes, or an empty array.
	 *
	 * @param int $user_id The account.
	 * @return array `at`, `by`, `as`, `reason`, `tried`, `kind`, `report` and `track` (null on a debt naming none).
	 */
	public static function owed( $user_id ) {
		$owed = get_user_meta( (int) $user_id, self::META_OWED, true );

		if ( ! is_array( $owed ) || empty( $owed['at'] ) ) {
			return array();
		}

		return array(
			'at'     => (int) $owed['at'],
			'by'     => isset( $owed['by'] ) ? (int) $owed['by'] : 0,
			'as'     => isset( $owed['as'] ) && self::AS_ADMINISTRATOR === $owed['as'] ? self::AS_ADMINISTRATOR : self::AS_STUDENT,
			'reason' => isset( $owed['reason'] ) ? (string) $owed['reason'] : '',
			'tried'  => isset( $owed['tried'] ) ? (int) $owed['tried'] : 0,
			'kind'   => isset( $owed['kind'] ) && in_array( $owed['kind'], array( self::KIND_NO_ROW, self::KIND_OTHER_EMAIL ), true ) ? (string) $owed['kind'] : self::KIND_RETRY,
			'report' => array_key_exists( 'report', $owed ) && is_scalar( $owed['report'] ) ? (string) $owed['report'] : null,
			'track'  => array_key_exists( 'track', $owed ) && is_scalar( $owed['track'] ) ? (string) $owed['track'] : null,
		);
	}

	/**
	 * Every account that owes a Pending graduation: one query, the accounts' meta primed with it.
	 *
	 * Once the site keeps the record nothing is owed to Airtable, so it is empty and asks nothing; a stamp left from
	 * before the switch is not read. The freeze does not change it: what was owed when the freeze began is still owed.
	 *
	 * @return array<int, array> Account ID => what it owes.
	 */
	public static function owing() {
		if ( self::on_site() ) {
			return array();
		}

		$out = array();

		foreach ( (array) get_users(
			array(
				'meta_key' => self::META_OWED,
				'fields'   => 'all_with_meta',
				'number'   => -1,
			)
		) as $user ) {
			$id   = is_object( $user ) ? (int) $user->ID : (int) $user;
			$owed = $id > 0 ? self::owed( $id ) : array();

			if ( ! empty( $owed ) ) {
				$out[ $id ] = $owed;
			}
		}

		return $out;
	}

	/**
	 * Whether an account's program status, as the students sync last wrote it, is a track.
	 *
	 * Once the site keeps the record: whether the account's current enrollment is Enrolled, read from its state
	 * (`WPCPM_People::enrollments_of()` lists the current ones first).
	 *
	 * @param int $user_id The account.
	 * @return bool
	 */
	public static function on_track( $user_id ) {
		if ( self::on_site() ) {
			foreach ( WPCPM_People::enrollments_of( (int) $user_id ) as $enrollment ) {
				$state = isset( $enrollment['state'] ) && is_string( $enrollment['state'] ) ? $enrollment['state'] : '';

				if ( WPCPM_Enrollment_States::is_current( $state ) ) {
					return WPCPM_Enrollment_States::ENROLLED === $state;
				}
			}

			return false;
		}

		$program = get_user_meta( (int) $user_id, WPCPM_Students_Sync::META_PROGRAM, true );

		return is_array( $program ) && isset( $program['program'] ) && is_scalar( $program['program'] )
			&& WPCPM_Program::is_track( trim( (string) $program['program'] ) );
	}

	/**
	 * The Students rows the roster index joins to an account: every roster the counts name, then the rows that name no
	 * institution. `SPAM` and `Duplicated` rows are no student's.
	 *
	 * A row's key is an enrollment's key, an Airtable ID or the site's own (`WPCPM_People_Keys::is_enrollment_key()`,
	 * read trimmed), so a row the site made in site mode is read as well; the old test is the fallback for a process
	 * that did not load the keys class.
	 *
	 * @param int $user_id The account.
	 * @return array<string, array> Students record ID => `institution` (an Institutions record ID, or '') and `status`.
	 */
	public static function rows_of( $user_id ) {
		$user_id = (int) $user_id;
		$sources = array();
		$out     = array();

		foreach ( array_keys( WPCPM_Roster_Index::counts()['institutions'] ) as $institution ) {
			$sources[ (string) $institution ] = WPCPM_Roster_Index::rows( (string) $institution );
		}

		$sources[''] = WPCPM_Roster_Index::unlinked();
		$keys        = class_exists( 'WPCPM_People_Keys' );

		foreach ( $sources as $institution => $rows ) {
			foreach ( (array) $rows as $record => $row ) {
				$status = is_array( $row ) && isset( $row['status'] ) ? trim( (string) $row['status'] ) : '';
				$keyed  = $keys ? WPCPM_People_Keys::is_enrollment_key( trim( (string) $record ) ) : WPCPM_Mentors_Sync::is_record_id( $record );

				if ( ! is_array( $row ) || $user_id < 1 || (int) ( isset( $row['user_id'] ) ? $row['user_id'] : 0 ) !== $user_id
					|| ! $keyed || in_array( $status, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
					continue;
				}

				$out[ (string) $record ] = array(
					'institution' => (string) $institution,
					'status'      => $status,
				);
			}
		}

		return $out;
	}

	/**
	 * The reason a student with no Students row owes the status.
	 *
	 * @return string
	 */
	public static function reason_no_row() {
		return __( 'The site holds no Students row for this student.', 'wpcredits-program-manager' );
	}

	/**
	 * The reason a row that no longer carries the student's address is not written.
	 *
	 * @return string
	 */
	private static function reason_other() {
		return __( 'The Students row on a track holds an email address other than this student\'s, so it was not written.', 'wpcredits-program-manager' );
	}

	/**
	 * The reason a debt stays after a write that landed, when the site could not keep its own marker of it.
	 *
	 * @return string
	 */
	private static function reason_unmarked() {
		return __( 'The status was set in the program\'s records, but the site could not record that it set it: the next students sync looks again.', 'wpcredits-program-manager' );
	}

	/**
	 * The reason a save with no time left owes the write to the students sync.
	 *
	 * @return string
	 */
	private static function reason_time() {
		return __( 'The program\'s records were slow to answer, so the students sync sets the status instead.', 'wpcredits-program-manager' );
	}

	/**
	 * The Students table's status column, by the name the base gives it.
	 *
	 * @return string
	 */
	private static function column() {
		$fields = WPCPM_Mentors_Sync::fields();

		return isset( $fields['student_status'] ) && is_string( $fields['student_status'] ) ? $fields['student_status'] : '';
	}

	/**
	 * Put a status on the roster index's row now, the way the next students sync would.
	 *
	 * @param string $institution The roster holding the row, or '' for the rows that name no institution.
	 * @param string $record      Students record ID.
	 * @param string $status      The status.
	 */
	private static function index( $institution, $record, $status ) {
		if ( '' === (string) $institution ) {
			WPCPM_Roster_Index::update_unlinked( $record, array( 'status' => $status ) );

			return;
		}

		WPCPM_Roster_Index::update( $institution, $record, array( 'status' => $status ) );
	}

	/**
	 * After a write: record it on the account (`META_SET`), read the marker back, and only then clear what was owed;
	 * then keep the course and the day the form was finished for the card's "Waiting since", and write the audit row.
	 *
	 * The write has landed, so nothing after the marker can make a debt: each later step has its own guard. The marker
	 * is read back because `update_user_meta()` answers false both on a database fault and on an unchanged value.
	 *
	 * @param int    $user_id  The student.
	 * @param int    $by       Who saved the form.
	 * @param string $role     `student` or `administrator`.
	 * @param array  $tracked  Students record ID => the track the records held it at.
	 * @param array  $program  The student's program row: its reports record and the track they finished.
	 * @param string $via      `form` or `sync`.
	 * @param int    $finished When the form was finished.
	 * @param array  $found    The record IDs whose status was found already at Pending graduation rather than written
	 *                         in this request: the site did not see its own write land, and somebody else may have set
	 *                         it, so their audit rows say so.
	 * @return bool Whether the marker holds this program's record and track: false keeps the debt.
	 */
	private static function settled( $user_id, $by, $role, array $tracked, array $program, $via, $finished, array $found = array() ) {
		$finished = (int) $finished;
		$course   = WPCPM_Students_Sync::status_of( $program );
		$report   = self::report_of( $program );

		try {
			update_user_meta(
				$user_id,
				self::META_SET,
				array(
					'at'       => time(),
					'finished' => $finished,
					'by'       => (int) $by,
					'as'       => $role,
					'records'  => array_keys( $tracked ),
					'via'      => $via,
					'report'   => $report,
					'track'    => $course,
				)
			);

			$marker = get_user_meta( $user_id, self::META_SET, true );
		} catch ( \Throwable $fault ) {
			$marker = null;
		}

		if ( ! is_array( $marker ) || ! isset( $marker['report'], $marker['track'] ) || $report !== (string) $marker['report'] || $course !== (string) $marker['track'] ) {
			return false;
		}

		try {
			delete_user_meta( $user_id, self::META_OWED );
		} catch ( \Throwable $fault ) {
			unset( $fault );
		}

		try {
			// The course the card names beside the status, as the students sync keeps it (`META_COURSE`).
			if ( WPCPM_Program::is_track( $course ) ) {
				update_user_meta( $user_id, WPCPM_Students_Sync::META_COURSE, $course );
			}

			// The card's "Waiting since": the day the form was finished, kept by the students sync after.
			$held = get_user_meta( $user_id, WPCPM_Students_Sync::META_PENDING, true );

			if ( ! is_array( $held ) || empty( $held['at'] ) || (int) $held['at'] > $finished ) {
				update_user_meta(
					$user_id,
					WPCPM_Students_Sync::META_PENDING,
					array(
						'at'     => $finished,
						'before' => false,
					)
				);
			}
		} catch ( \Throwable $fault ) {
			unset( $fault );
		}

		if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
			return true;
		}

		foreach ( $tracked as $record => $from ) {
			try {
				WPCPM_Institution_Audit::record_program(
					array(
						'kind'     => self::KIND_LOG,
						'subject'  => (string) $record,
						'actor'    => (int) $by,
						'ground'   => WPCPM_Institution_Audit::GROUND_SYSTEM,
						'evidence' => WPCPM_Institution_Audit::EVIDENCE_LIVE,
						'message'  => in_array( (string) $record, array_map( 'strval', $found ), true )
							? sprintf(
								/* translators: 1: the status before the change, 2: the status after it, which the site found already set rather than wrote. */
								__( 'Status: %1$s to %2$s (found already set in the program\'s records).', 'wpcredits-program-manager' ),
								$from,
								WPCPM_Program::STATUS_PENDING
							)
							: sprintf(
								/* translators: 1: the status before the change, 2: the status after it. */
								__( 'Status: %1$s to %2$s.', 'wpcredits-program-manager' ),
								$from,
								WPCPM_Program::STATUS_PENDING
							),
						'data'     => array(
							'field'           => self::column(),
							'from'            => $from,
							'to'              => WPCPM_Program::STATUS_PENDING,
							'students_record' => (string) $record,
							'as'              => $role,
						),
					)
				);
			} catch ( \Throwable $fault ) {
				unset( $fault );
			}
		}

		return true;
	}

	/**
	 * Stamp what an account owes, keeping the time the form was finished across attempts.
	 *
	 * @param int    $user_id The student.
	 * @param int    $by      Who saved the form.
	 * @param string $role    `student` or `administrator`.
	 * @param string $reason  What the records or the site said.
	 * @param string $kind    Which line the card draws (`KIND_RETRY`, `KIND_NO_ROW`, `KIND_OTHER_EMAIL`).
	 */
	private static function owe( $user_id, $by, $role, $reason, $kind = self::KIND_RETRY ) {
		$held = self::owed( $user_id );

		// What the debt is for: kept from the first stamp, else the program the account is on now.
		if ( ! empty( $held ) && null !== $held['report'] && null !== $held['track'] ) {
			$report = $held['report'];
			$track  = $held['track'];
		} else {
			$program = WPCPM_Students_Sync::get_program( $user_id );
			$report  = self::report_of( $program );
			$track   = WPCPM_Students_Sync::status_of( $program );
		}

		update_user_meta(
			$user_id,
			self::META_OWED,
			array(
				'at'     => ! empty( $held['at'] ) ? (int) $held['at'] : time(),
				'by'     => (int) $by,
				'as'     => $role,
				'reason' => (string) $reason,
				'tried'  => time(),
				'kind'   => (string) $kind,
				'report' => $report,
				'track'  => $track,
			)
		);
	}
}
