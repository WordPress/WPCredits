<?php
/**
 * Students module - Airtable sync.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provisions Student accounts from Airtable and gives each one their own program
 * details plus the mentor assigned to them.
 *
 * Built on the same resumable, budgeted cron machinery as the Mentors sync, for
 * the same reason: several hundred student records, and a WordPress.org profile
 * read for every mentor, is far more than one request can carry.
 *
 * The expensive phase is `mentors`. A mentor's contact details are only partly in
 * Airtable - the Mentors table has a name, an email and a profile URL and nothing
 * else - so their Slack handle, job line, site and teams come from their
 * WordPress.org profile. That is one HTTP request per mentor, so the results are
 * gathered once per run and shared by every student assigned to them.
 *
 * Since the Institutions module the `tutors` phase is also the institution side's one
 * read of the Students table (design spec section 8.1): it builds a row per Students
 * record, `provision` joins each report to those rows by email and stamps the account
 * with its institution's record ID, and `finish()` writes the per-institution roster
 * index through `WPCPM_Roster_Index`. Nothing else pages that table for the roster.
 *
 * The cached rows (`META_PROGRAM`, `META_MENTOR`, a mentor's `META_MENTEES`) are written as
 * slashed copies (`wp_slash()`): user meta unslashes what it is handed, and the base's words,
 * a student's own answers and a row read back are all unslashed, so a backslash in a name or
 * an answer would otherwise be gone from the card.
 */
class WPCPM_Students_Sync {

	/**
	 * The recurring run.
	 *
	 * The hook keeps its old name although the run is no longer daily: the string is what WordPress
	 * stored in the cron array on every site already running this, and renaming it would leave that
	 * event behind with nothing listening to it - a sync that never fires and no error to say so.
	 */
	const CRON_AUTO = 'wpcpm_students_daily';

	const CRON_TICK = 'wpcpm_students_sync_tick';

	/** Our own interval: core offers hourly, twicedaily, daily and weekly, and none of them is this. */
	const EVERY_THREE_HOURS = 'wpcpm_three_hours';

	/**
	 * Minutes into the three-hour cycle this sync runs at.
	 *
	 * Since 1.98.2 every Airtable sync shares the recurrence above, so the offset is the whole of
	 * what keeps two of them out of the same WP-Cron request: this one takes +0:30, the mentors
	 * sync +1:00 and the institutions sync +1:30. Minutes rather than hours because +0:30 and
	 * +1:30 are not whole numbers of hours and an hours constant could not say so.
	 *
	 * Not a constant expression on `MINUTE_IN_SECONDS`: that is evaluated the first time the
	 * class is touched, and a test that loads it before defining the time constants would fatal
	 * there rather than in the method that uses it.
	 */
	const SCHEDULE_OFFSET_MINUTES = 30;

	const OPT_STATE  = 'wpcpm_students_state';
	const OPT_REPORT = 'wpcpm_students_report';
	const OPT_LAST   = 'wpcpm_students_last_sync';
	const OPT_ERROR  = 'wpcpm_students_last_error';
	const OPT_LOCK   = 'wpcpm_students_lock';

	/** User meta. */
	const META_RECORD_ID = 'wpcpm_student_record_id';
	const META_ACTIVE    = 'wpcpm_student_active';
	const META_PROGRAM   = 'wpcpm_student_program';
	const META_MENTOR    = 'wpcpm_student_mentor';
	const META_UPDATED   = 'wpcpm_student_updated';

	/**
	 * The last course status this sync saw on the student's report, kept while they wait to graduate.
	 *
	 * Pending graduation is a state on no track, and the report's Status is the only place the base
	 * keeps a track: graduating, pausing or waiting overwrites it, and `META_PROGRAM` is replaced
	 * whole on every run. So the course is kept here, written whenever the report names one and left
	 * alone while it names none, which is what lets a pending student's card go on naming the course
	 * they took (`WPCPM_Program::course_status()` reads it).
	 *
	 * **A course is any current status that is not one of the two states**, as the base spells it,
	 * whether or not a track on this site holds it yet. A student moved onto a course the site does
	 * not run is no longer on the one before, so that one must not come back when they finish: the
	 * new status is kept, and `course_status()` names it only once a track holds it, so until then
	 * the card says Pending graduation alone, and the day the track is published it names the course.
	 *
	 * **Its presence is the sync's word that it looked.** An account a pending student holds and the
	 * key was never written on is one the site knows no course for, and is seeded once from the
	 * student's Feedback row (`seed_courses()`). The seed writes the row's Course as it reads it, and
	 * an empty value where the row names none, so the question is asked once and not on every run
	 * after it.
	 */
	const META_COURSE = 'wpcpm_student_course';

	/**
	 * When this sync first saw the student's Students-table status at Pending graduation (1.123.93), for the
	 * Administrator Dashboard's card of the students waiting to graduate: `at`, a Unix time, and `before`, true when
	 * the student was already pending on the first run that kept these stamps, so the true moment is unknown and the
	 * card says "Before" that run's date.
	 *
	 * The Students table's status, the one each roster row carries, because that is the one the program's records set
	 * together with their email about a student pending graduation; the reports row's copy can lag behind it. Written
	 * by `phase_provision()`, in the pass that already holds both the account and its joined Students rows, and only
	 * when it changes: kept while the status stays pending, deleted when the run reads any other status, written again
	 * on a second pending spell. An account whose Students row this run did not read (no row by its address, or one
	 * address under two institutions) keeps what it had, and so does every account a run that stopped half way did
	 * not reach. Every stamp one run writes carries the same moment (`pending_at` on the run's state), so stamps of
	 * one run order by the end date and the name after it.
	 */
	const META_PENDING = 'wpcpm_student_pending_since';

	/**
	 * When the stamps of `META_PENDING` began: the moment of the first run that stamped every account it reached and
	 * finished. Until it is written, every student a run finds pending is stamped as already pending (`before`).
	 */
	const OPT_PENDING_FROM = 'wpcpm_students_pending_from';

	/**
	 * The Institutions record ID the student belongs to, on its own key (design decision 1).
	 *
	 * A record ID and never a name: `resolve_stored()` returns '' for an ID the lookups map
	 * does not know, and a fence built on name equality would match every unresolved
	 * student against every unresolved institution. **Deleted rather than written empty**:
	 * `meta_value => ''` with the default compare matches every row holding an empty
	 * string, so an empty stamp is a fence that fails open. Whose word the stamp is on is
	 * `institution_source` inside `META_PROGRAM`, and it has three values: `students` when
	 * the Students table answered, `reports` when that table has no row for the address at
	 * all and the reports-side link stood in, and `''` when duplicate rows disagreed. The key
	 * is written on every account the sync reaches, whichever way it went, **including the
	 * runs that delete the stamp**: `students` with no stamp means the authority was asked
	 * and said the student belongs to no institution. So the key's presence is the sync's
	 * word that it looked, and its absence is the only state that means an account was never
	 * described - which is what the manager screen counts as a broken sync.
	 */
	const META_INSTITUTION = 'wpcpm_student_institution';

	/**
	 * How many students one read of the Feedback table seeds a course for, and how many such reads
	 * one run makes at most.
	 *
	 * One formula naming twenty addresses stays far below the length Airtable takes in a query, and
	 * three of them seed sixty students a run: the program has about thirty waiting to graduate at
	 * any one time, so a run seeds them all, and a backlog is worked through over a few runs rather
	 * than in one tick that waits on a dozen reads.
	 */
	const COURSE_SEED_BATCH   = 20;
	const COURSE_SEED_BATCHES = 3;

	const BUDGET       = 18;
	const BUDGET_AJAX  = 8;
	const LOCK_TIMEOUT = 120;

	/**
	 * The token of the tick lock this request holds, or '' when it holds none (1.123.58).
	 *
	 * @var string
	 */
	private static $lock_token = '';

	/**
	 * Seconds before a tick that a transient read failure stopped is tried again.
	 *
	 * Thirty seconds is what an Airtable 429 means and is the client's own default backoff.
	 * The run's schedule states the number for itself because it also covers failures the
	 * client never saw - a timeout is answered by WordPress's HTTP layer, not by Airtable -
	 * and a 429 that asks for longer is honored over it (`retry_delay()`).
	 */
	const RETRY_DELAY = 30;

	/**
	 * How many students whose two tables disagree on status the reconciliation keeps by name.
	 *
	 * The count (`status_disagreements`) is always whole; the list beside it is the first of them by
	 * name, so the option that holds it stays a page of names however many the base grows to, and the
	 * manager screen says how many the list stops short of.
	 */
	const DISAGREEMENT_ROWS_MAX = 50;

	/**
	 * Phases, in order. See WPCPM_Mentors_Sync::phases() for how the weights are
	 * used; `mentors` is weighted heavily because it is the only phase that leaves
	 * the site.
	 *
	 * `record` (Students and mentors off Airtable, release 1) follows `provision` only while
	 * `people_shadow` is on and the site does not keep the record yet (`site_mode()`): otherwise the list is the four it
	 * always was.
	 *
	 * @return array<string, array{label: string, weight: int, steps: int}>
	 */
	public static function phases() {
		$phases = array(
			'reports'   => array(
				'label'  => __( 'Reading student records', 'wpcredits-program-manager' ),
				'weight' => 25,
				'steps'  => 6,
			),
			'mentors'   => array(
				'label'  => __( 'Reading mentor contact details', 'wpcredits-program-manager' ),
				'weight' => 40,
				'steps'  => 20,
			),
			// The key stays `tutors` although the phase now reads the whole table: a run in
			// flight resumes from a stored phase name, and a renamed key would strand it.
			'tutors'    => array(
				'label'  => __( 'Reading the Students table', 'wpcredits-program-manager' ),
				'weight' => 15,
				'steps'  => 6,
			),
			'provision' => array(
				'label'  => __( 'Creating and updating student accounts', 'wpcredits-program-manager' ),
				'weight' => 20,
				'steps'  => 10,
			),
		);

		if ( self::shadow_on() && ! self::site_mode() ) {
			$phases['record'] = array(
				'label'  => __( 'Filling the site\'s record', 'wpcredits-program-manager' ),
				'weight' => 15,
				'steps'  => 40,
			);
		}

		return $phases;
	}

	/**
	 * Whether `people_shadow` is on: each run then fills the site's own record of students and mentors after
	 * provisioning, and writes its outputs before it. Read afresh at each call, so a run follows the setting as it
	 * changes between ticks.
	 *
	 * @return bool
	 */
	private static function shadow_on() {
		return ! empty( WPCPM_Settings::get_value( 'people_shadow', false ) );
	}

	/**
	 * Register cron hooks.
	 */
	public static function register_cron() {
		// Before `schedule()`, and on every request rather than only when scheduling: cron reads
		// the interval back when it decides what to run next, and an event on a schedule WordPress
		// cannot find is silently dropped from the queue.
		self::register_interval();

		add_action( self::CRON_AUTO, array( __CLASS__, 'cron_auto' ) );
		add_action( self::CRON_TICK, array( __CLASS__, 'run_tick' ) );

		self::schedule();
	}

	/**
	 * Put the three-hour interval on the `cron_schedules` filter.
	 *
	 * **Every `schedule()` in the plugin calls this before it schedules**, this one included, and
	 * not only `register_cron()`. `wp_schedule_event()` refuses a recurrence `wp_get_schedules()`
	 * cannot name, and the activation request is the one where nothing has named it:
	 * `register_activation_hook()` fires after `plugins_loaded`, so `wpcpm_bootstrap()` has not
	 * run and no filter is registered. Until 1.98.2 this gap was this sync's alone - the other
	 * three used core's `daily` at activation and scheduled fine, and this one came up with no
	 * event, healed on the next page load and said nothing in the meantime. Now all four are on
	 * the recurrence, so all four would come up with nothing.
	 *
	 * Calling it twice is one registration, not two: `add_filter()` keys a callback by its own
	 * identity, so the same static method added again replaces itself.
	 */
	public static function register_interval() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_interval' ) );
	}

	/**
	 * Add the three-hour interval.
	 *
	 * Its name is translated from `init` on and plain before it: scheduling on `plugins_loaded`
	 * (`WPCPM_Tutor::init()`) reads every interval, and a translation that early is a core notice.
	 *
	 * @param array $schedules Registered schedules.
	 * @return array
	 */
	public static function cron_interval( $schedules ) {
		$schedules = is_array( $schedules ) ? $schedules : array();

		$schedules[ self::EVERY_THREE_HOURS ] = array(
			'interval' => 3 * HOUR_IN_SECONDS,
			'display'  => did_action( 'init' ) ? __( 'Every three hours', 'wpcredits-program-manager' ) : 'Every three hours',
		);

		return $schedules;
	}

	/**
	 * Ensure the recurring event exists, on the interval this version wants.
	 *
	 * **The recurrence is checked, not just the existence.** An event already in the cron array
	 * keeps whatever schedule it was created with - so a site that has been running the daily sync
	 * would have gone on running it daily forever, with the code here saying three hours and no
	 * sign of the disagreement anywhere.
	 */
	public static function schedule() {
		self::register_interval();

		$event = wp_get_scheduled_event( self::CRON_AUTO );

		if ( $event && isset( $event->schedule ) && self::EVERY_THREE_HOURS === $event->schedule ) {
			return;
		}

		if ( $event ) {
			wp_clear_scheduled_hook( self::CRON_AUTO );
		}

		// Offset from the other syncs so no two of them contend for the same Airtable rate limit
		// or the same PHP worker. This run is what the others measure their own offsets from, so
		// scheduling it from now is what starts the cycle; `cycle_start()` reads it back.
		wp_schedule_event( time() + ( self::SCHEDULE_OFFSET_MINUTES * MINUTE_IN_SECONDS ), self::EVERY_THREE_HOURS, self::CRON_AUTO );
	}

	/**
	 * The moment the three-hour cycle every sync is staggered inside is measured from.
	 *
	 * The syncs need one origin between them, or each would place itself against whichever
	 * neighbor happened to be on the clock and a missing event would silently move the rest.
	 * This sync's next run is that origin: it is scheduled first (the Students module boots
	 * before the others), and subtracting its own offset from it gives the cycle's start. A site
	 * where it is not on the clock yet falls back to now, which is where `schedule()` is about to
	 * put it anyway.
	 *
	 * **Never earlier than now.** On a site whose WP-Cron has not fired for hours,
	 * `wp_next_scheduled()` answers with a moment already gone: the cycle it names is over, and
	 * every offset measured into it is overdue with it, so the catch-up request that finally
	 * arrives runs two syncs at once - the single thing the offsets exist to prevent. Clamping
	 * costs the first cycle its exact alignment with this run and buys back the stagger; the
	 * offsets are still four different minutes because every sync scheduled in one request reads
	 * the same `time()`.
	 *
	 * @return int Unix time the cycle is measured from.
	 */
	public static function cycle_start() {
		$next  = (int) wp_next_scheduled( self::CRON_AUTO );
		$start = $next > 0 ? $next - ( self::SCHEDULE_OFFSET_MINUTES * MINUTE_IN_SECONDS ) : time();

		return max( $start, time() );
	}

	/**
	 * Drop all scheduled work.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_AUTO );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	/**
	 * Recurring entry point.
	 */
	public static function cron_auto() {
		// Once the site keeps the record, and while it is frozen for the move, nothing starts, and a run going ends here
		// (`meets_site_mode()`, `meets_freeze()`). The schedule stays, so going back needs no rescheduling.
		if ( self::meets_site_mode() || self::meets_freeze() ) {
			return;
		}

		if ( ! WPCPM_Settings::get_value( 'auto_sync' ) ) {
			return;
		}

		// A run the count check stopped waits for an Administrator: starting again would read the same
		// short base and stop again, and Run anyway is theirs to press (1.123.58).
		if ( self::is_stopped() ) {
			return;
		}

		// **A run in progress is left alone.** `start()` wipes the state and begins again, which was
		// harmless while this fired once a day and a run finished in minutes - at three hours it is
		// not: a slow run would be restarted from the top by the next tick, and a site whose runs
		// take longer than the gap would sync forever without ever finishing one.
		//
		// Unless it has stalled: a run whose ticks stopped is not going to finish on its own, and
		// refusing to start on account of it would be worse than the restart it is avoiding.
		$progress = self::progress();

		if ( ! empty( $progress['running'] ) && empty( $progress['stalled'] ) ) {
			return;
		}

		self::start();
	}

	/**
	 * Begin a run.
	 *
	 * A run the count check stopped is replaced like any other: the fresh run reads the base again,
	 * and stops again while it is still short (`WPCPM_Sync_Guard`).
	 *
	 * **One run at a time** (1.123.58): a run that is going and has not stalled is refused, and its
	 * state and its tick lock are left as they were, as `WPCPM_Mentors_Sync::start()` refuses one. A
	 * restart starts from the beginning and lets go of the lock.
	 *
	 * @param bool $run_first_tick Process one slice before returning, for WP-CLI.
	 * @param bool $accept         Start the run with its counts accepted, so the count check lets it
	 *                             take roles whatever it reads. The acceptance is this run's alone.
	 * @param bool $restart        Start again from the beginning even while a run is going.
	 * @return true|WP_Error `wpcpm_sync_site_mode` once the site keeps the record, and `wpcpm_people_frozen` while the
	 *                       record is frozen for the move, each before anything is read or written;
	 *                       `wpcpm_sync_running` while a run is going and not restarted.
	 */
	public static function start( $run_first_tick = false, $accept = false, $restart = false ) {
		if ( self::site_mode() ) {
			return new WP_Error( 'wpcpm_sync_site_mode', self::site_line() );
		}

		if ( self::frozen() ) {
			return new WP_Error( 'wpcpm_people_frozen', WPCPM_People_Freeze::sync_line() );
		}

		if ( ! $restart && self::is_going() ) {
			return new WP_Error( 'wpcpm_sync_running', __( 'A sync is already running.', 'wpcredits-program-manager' ) );
		}

		if ( ! WPCPM_Settings::is_connected() ) {
			$error = new WP_Error( 'wpcpm_not_connected', __( 'Add an Airtable Personal Access Token and Base ID before syncing.', 'wpcredits-program-manager' ) );
			update_option( self::OPT_ERROR, $error->get_error_message(), false );

			return $error;
		}

		// Refused before any state is written, like the missing token: with no current status
		// to filter by, `phase_reports()` would read every row of the table as a student, and
		// `revoke_departed()` would then treat every current student as gone.
		$error = WPCPM_Mentors_Sync::empty_statuses_error( WPCPM_Settings::get() );

		if ( is_wp_error( $error ) ) {
			update_option( self::OPT_ERROR, $error->get_error_message(), false );

			return $error;
		}

		if ( $restart ) {
			delete_option( self::OPT_LOCK );
		}

		$state = array(
			'phase'    => 'reports',
			'offset'   => null,
			'cursor'   => 0,
			'started'  => time(),
			'touched'  => time(),
			'steps'    => array(),
			'students' => array(),
			'mentors'  => array(),
			'pending'  => array(),
			// Three email-keyed maps from one pass over the Students table; listed together
			// so a later reader does not have to work out why only one of them was declared.
			'tutors'   => array(),
			'study'    => array(),
			'access'   => array(),
			// The roster: one row per Students record, keyed by its record ID, in the
			// shape `WPCPM_Roster_Index` stores. Roughly doubles the state option, which
			// is why the row holds only what the index needs.
			'rows'     => array(),
			'stats'    => self::empty_stats(),
			'notices'  => array(),
		);

		if ( $accept ) {
			$state['accepted'] = true;
		}

		// A run left at its record phase and started over lets go of its fill first (People R1, A16b): its staging,
		// and the fill's lock when it holds it. A state without `record` (every run with the setting off) asks nothing.
		$old = get_option( self::OPT_STATE );

		if ( is_array( $old ) && isset( $old['record'] ) ) {
			self::let_go_of_fill( $old );
		}

		update_option( self::OPT_STATE, $state, false );

		delete_option( self::OPT_ERROR );

		if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
			wp_schedule_single_event( time() + 10, self::CRON_TICK );
		}

		if ( $run_first_tick ) {
			self::run_tick();
		}

		return true;
	}

	/**
	 * Whether a run is in progress: a run the count check stopped is not, since nothing moves it on
	 * until an Administrator does (`is_stopped()`).
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = get_option( self::OPT_STATE );

		return is_array( $state ) && ! empty( $state['phase'] ) && 'done' !== $state['phase'] && empty( $state['guard'] );
	}

	/**
	 * Whether the count check stopped the run before its revoke step (1.123.58): the state holds the
	 * two counts (`guard`) until Run anyway, Sync now or Cancel replaces it.
	 *
	 * @return bool
	 */
	public static function is_stopped() {
		$state = get_option( self::OPT_STATE );

		return is_array( $state ) && ! empty( $state['guard'] );
	}

	/**
	 * Run anyway: let the run the count check stopped go on from where it stopped, with the counts it
	 * read (1.123.58). The acceptance is the run's, written on its state, so the next run is checked
	 * again. The stop's error goes, and the tick that carries the run on is booked.
	 *
	 * Once the site keeps the record, and while it is frozen for the move, it answers false and writes nothing: a
	 * stopped run is not running, and once its guard was cleared it would read as running with no tick to move it,
	 * holding the switch's guard for good.
	 *
	 * @return bool False when no stopped run was there to accept, or the site keeps the record, or it is frozen.
	 */
	public static function accept() {
		if ( self::site_mode() || self::frozen() ) {
			return false;
		}

		$state = get_option( self::OPT_STATE );

		if ( ! is_array( $state ) || empty( $state['guard'] ) ) {
			return false;
		}

		unset( $state['guard'] );
		$state['accepted'] = true;
		$state['touched']  = time();

		update_option( self::OPT_STATE, $state, false );
		delete_option( self::OPT_ERROR );

		if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
			wp_schedule_single_event( time() + 10, self::CRON_TICK );
		}

		return true;
	}

	/**
	 * How many accounts are linked to a student's record and marked active: what the count check
	 * holds a run's read against. One query, for its total alone.
	 *
	 * @return int
	 */
	public static function linked_active() {
		$query = new WP_User_Query(
			array(
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
				'meta_query'  => array(
					'relation' => 'AND',
					array(
						'key'     => self::META_RECORD_ID,
						'compare' => 'EXISTS',
					),
					array(
						'key'   => self::META_ACTIVE,
						'value' => '1',
					),
				),
			)
		);

		return (int) $query->get_total();
	}

	/**
	 * Whether a run is going and has not stalled (1.123.58): running, and moved on within
	 * `LOCK_TIMEOUT`, the rule `cron_auto()` leaves a run alone by.
	 *
	 * @return bool
	 */
	private static function is_going() {
		$progress = self::progress();

		return ! empty( $progress['running'] ) && empty( $progress['stalled'] );
	}

	/**
	 * Abandon a run.
	 */
	public static function cancel() {
		$state = get_option( self::OPT_STATE );

		// The deliberate end of the run, so its last error goes with it: left, a stop's sentence would
		// still ask for Run anyway with no run to press it on (1.123.58).
		delete_option( self::OPT_STATE );
		delete_option( self::OPT_ERROR );
		delete_option( self::OPT_LOCK );
		wp_clear_scheduled_hook( self::CRON_TICK );

		// A run canceled in its record phase leaves no staged page or plan behind (they hold students' answers), and
		// lets go of the fill's lock when it holds it (People R1, A16b). A state without `record` asks nothing.
		if ( is_array( $state ) && isset( $state['record'] ) ) {
			self::let_go_of_fill( $state );
		}
	}

	/**
	 * Whether the students' and mentors' record is frozen for the move (`WPCPM_People_Freeze`): nothing of a run reads
	 * or writes while it is. False when the freeze is not loaded, for the suites that load this file on its own.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * `frozen()`, read from the freeze's row itself (`WPCPM_People_Freeze::holds_fresh()`): a cron request runs several
	 * events in a row, and one that read "not frozen" before the freeze began would otherwise go on being told so. Asked
	 * where a run begins a tick or writes its outputs.
	 *
	 * @return bool
	 */
	private static function frozen_fresh() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds_fresh();
	}

	/**
	 * Asked at the top of the tick and the recurring start: while the record is frozen, a run that is going ends
	 * itself as a cancel ends it, so a run that started in the moment the freeze was written is not left "running"
	 * for good (the freeze never begins over a running sync, and the switch waits for none). A run the count check
	 * stopped is left as it is: it is not running, and it waits for an Administrator after the move.
	 *
	 * Asked afresh, from the freeze's row. After a lift behind a request that had read "frozen", the start that follows
	 * in that request still reads the request's copy (`frozen()`), and waits for the next event.
	 *
	 * @return bool Whether the record is frozen, so the caller does nothing more.
	 */
	private static function meets_freeze() {
		if ( ! self::frozen_fresh() ) {
			return false;
		}

		if ( self::is_running() ) {
			self::cancel();
		}

		return true;
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`, release 2): neither sync then
	 * reads Airtable at any entry, and the Sync tabs, the command and the fill say so. False when the reader is not
	 * loaded, for the suites that load this file on its own.
	 *
	 * @return bool
	 */
	public static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Asked at the top of the tick and the recurring start, before the freeze, in the freeze's manner: once the site
	 * keeps the record a run that is going ends itself as a cancel ends it, and a run the count check stopped is left as
	 * it is, for the way back.
	 *
	 * @return bool Whether the site keeps the record, so the caller does nothing more.
	 */
	private static function meets_site_mode() {
		if ( ! self::site_mode() ) {
			return false;
		}

		if ( self::is_running() ) {
			self::cancel();
		}

		return true;
	}

	/**
	 * The Sync tabs' line once the site keeps the record, and the sentence both syncs' `start()` answer then.
	 *
	 * @return string
	 */
	public static function site_line() {
		return sprintf(
			/* translators: %s: when the site began keeping the record, as "Monday 28 December, 02:05 UTC", or "the switch". */
			__( 'The site keeps the students\' and mentors\' record since %s, so this sync reads nothing.', 'wpcredits-program-manager' ),
			self::site_since()
		);
	}

	/**
	 * What `wp wpcredits sync_mentors` and `wp wpcredits people_fill` answer once the site keeps the record.
	 *
	 * @return string
	 */
	public static function site_read_line() {
		return sprintf(
			/* translators: %s: when the site began keeping the record, as "Monday 28 December, 02:05 UTC", or "the switch". */
			__( 'The site keeps the students\' and mentors\' record since %s. Nothing was read.', 'wpcredits-program-manager' ),
			self::site_since()
		);
	}

	/**
	 * When the site began keeping the record: the switch's seventh step, in the UTC form, which has one home
	 * (`WPCPM_People_Move_Card::utc()`); "the switch" while no step is stamped, and where that class is not loaded.
	 *
	 * @return string
	 */
	private static function site_since() {
		$at = class_exists( 'WPCPM_People_Switch' ) ? WPCPM_People_Switch::switched_at() : 0;

		if ( $at <= 0 || ! class_exists( 'WPCPM_People_Move_Card' ) ) {
			return __( 'the switch', 'wpcredits-program-manager' );
		}

		return WPCPM_People_Move_Card::utc( $at );
	}

	/**
	 * The end of a run's fill that never reached its own end (canceled, started over, or `people_shadow` turned off at
	 * `record`): the students' staging cleared, and the fill's lock let go when the run's state holds its token.
	 * `WPCPM_Lock::release()` deletes only the row that still holds that token, so it never frees another fill's lock.
	 * Nothing when the fill is not loaded.
	 *
	 * Such a fill gets no run row: being canceled, started over or switched off is not an outcome of the fill, and the
	 * Watch card reads the fill's own ends only.
	 *
	 * @param array $state The run's state.
	 */
	private static function let_go_of_fill( array $state ) {
		if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
			return;
		}

		WPCPM_People_Fill::clear_stage( 'students' );

		$token = isset( $state['record']['lock'] ) && is_string( $state['record']['lock'] ) ? $state['record']['lock'] : '';

		if ( '' !== $token ) {
			WPCPM_Lock::release( WPCPM_People_Fill::LOCK, $token );
		}
	}

	/**
	 * Progress for the admin screen and the AJAX poll.
	 *
	 * @return array
	 */
	public static function progress() {
		$state   = get_option( self::OPT_STATE );
		$state   = is_array( $state ) ? $state : array();
		$phase   = isset( $state['phase'] ) ? (string) $state['phase'] : '';
		$phases  = self::phases();
		$stats   = isset( $state['stats'] ) && is_array( $state['stats'] ) ? $state['stats'] : self::empty_stats();
		$running = self::is_running();

		$order = array_keys( $phases );
		// A run left at `record` once `people_shadow` was turned off ends at its next tick: until then it shows as the
		// last listed phase, finishing (`percent()` gives it 99), not as the first at nothing.
		$shown = ( 'record' === $phase && ! isset( $phases[ $phase ] ) ) ? (string) end( $order ) : $phase;
		$index = array_search( $shown, $order, true );
		$index = ( false === $index ) ? 0 : (int) $index;

		$started = isset( $state['started'] ) ? (int) $state['started'] : 0;
		$touched = isset( $state['touched'] ) ? (int) $state['touched'] : $started;

		return array(
			'running'    => $running,
			'phase'      => $phase,
			'label'      => isset( $phases[ $shown ]['label'] ) ? $phases[ $shown ]['label'] . '…' : '',
			'detail'     => self::phase_detail( $shown, $stats, $state ),
			'percent'    => self::percent( $state ),
			'step'       => $running ? $index + 1 : count( $order ),
			'step_total' => count( $order ),
			/* translators: 1: current phase number, 2: total number of phases. */
			'step_label' => $running ? sprintf( __( 'Step %1$d of %2$d', 'wpcredits-program-manager' ), $index + 1, count( $order ) ) : '',
			'stats'      => $stats,
			'elapsed'    => $started ? max( 0, time() - $started ) : 0,
			'idle'       => $touched ? max( 0, time() - $touched ) : 0,
			'error'      => (string) get_option( self::OPT_ERROR, '' ),
			// A run at record whose slice holds the tick lock, or whose fill waits, is not stalled (item 161).
			'stalled'    => $running && $touched && ( time() - $touched ) > self::LOCK_TIMEOUT && ! self::record_going( $state ),
			// A run the count check stopped (1.123.58): both counts and the stop's sentence, for the
			// Sync tab and the command line.
			'stopped'    => self::is_stopped(),
			'guard'      => WPCPM_Sync_Guard::stop_in( $state, 'students' ),
		);
	}

	/**
	 * Estimated completion percentage: the weights of the phases before this one and this phase's share
	 * of its own, out of the weights of the phases `phases()` lists at this moment. With `people_shadow`
	 * off they add up to 100, so the percent is the sum itself, as it always was; with it on, `record`
	 * adds its weight, and the bar reaches 99 only at the end of `record`. A run left at `record` once the
	 * setting was turned off is finishing: 99.
	 *
	 * @param array $state Sync state.
	 * @return int
	 */
	private static function percent( array $state ) {
		$phase = isset( $state['phase'] ) ? (string) $state['phase'] : '';

		if ( '' === $phase || 'done' === $phase ) {
			return 100;
		}

		$phases = self::phases();

		if ( ! isset( $phases[ $phase ] ) ) {
			return 'record' === $phase ? 99 : 0;
		}

		$total = max( 1, array_sum( array_column( $phases, 'weight' ) ) );
		$done  = 0;
		foreach ( $phases as $slug => $config ) {
			if ( $slug === $phase ) {
				break;
			}
			$done += $config['weight'];
		}

		$steps    = max( 1, (int) $phases[ $phase ]['steps'] );
		$complete = isset( $state['steps'][ $phase ] ) ? (int) $state['steps'][ $phase ] : 0;

		return (int) min( 99, round( ( $done + ( $phases[ $phase ]['weight'] * min( 0.9, $complete / $steps ) ) ) * 100 / $total ) );
	}

	/**
	 * A live summary of the current phase.
	 *
	 * @param string $phase Phase.
	 * @param array  $stats Statistics.
	 * @param array  $state The run's state, for the record phase's progress (`$state['record']`).
	 * @return string
	 */
	private static function phase_detail( $phase, array $stats, array $state = array() ) {
		$get = static function ( $key ) use ( $stats ) {
			return isset( $stats[ $key ] ) ? (int) $stats[ $key ] : 0;
		};

		switch ( $phase ) {
			case 'reports':
				return sprintf(
					/* translators: %s: number of student records read. */
					__( '%s student records read', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'students_seen' ) )
				);

			case 'mentors':
				return sprintf(
					/* translators: 1: mentors read, 2: how many had a readable profile. */
					__( '%1$s mentors · %2$s WordPress.org profiles read', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'mentors_seen' ) ),
					number_format_i18n( $get( 'profiles_read' ) )
				);

			case 'tutors':
				return sprintf(
					/* translators: %s: number of Students table rows read. */
					__( '%s Students rows read', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'rows_read' ) )
				);

			case 'provision':
				return sprintf(
					/* translators: 1: accounts created, 2: accounts linked or refreshed. */
					__( '%1$s created · %2$s linked', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'created' ) ),
					number_format_i18n( $get( 'linked' ) + $get( 'updated' ) )
				);

			case 'record':
				$fill = isset( $state['record'] ) && is_array( $state['record'] ) ? $state['record'] : array();
				$step = isset( $fill['step'] ) ? (string) $fill['step'] : '';

				if ( 'read' === $step ) {
					$names = array(
						'students' => __( 'Students', 'wpcredits-program-manager' ),
						'reports'  => __( 'Students Reports', 'wpcredits-program-manager' ),
						'feedback' => __( 'Feedback', 'wpcredits-program-manager' ),
					);
					$table = isset( $fill['table'] ) ? (string) $fill['table'] : '';

					return sprintf(
						/* translators: 1: the Airtable table being read, 2: the page number. */
						__( 'Reading %1$s, page %2$s', 'wpcredits-program-manager' ),
						isset( $names[ $table ] ) ? $names[ $table ] : $table,
						number_format_i18n( ( isset( $fill['page'] ) ? (int) $fill['page'] : 0 ) + 1 )
					);
				}

				if ( 'apply' === $step ) {
					$counts = isset( $fill['counts'] ) && is_array( $fill['counts'] ) ? $fill['counts'] : array();

					return sprintf(
						/* translators: %s: how many records the fill has written so far. */
						__( 'Writing the record: %s written', 'wpcredits-program-manager' ),
						number_format_i18n( ( isset( $counts['written'] ) ? (int) $counts['written'] : 0 ) + ( isset( $counts['mentors_written'] ) ? (int) $counts['mentors_written'] : 0 ) )
					);
				}

				return '';
		}

		return '';
	}

	/**
	 * Claim the right to run a tick (1.123.58: on the atomic lock).
	 *
	 * Both the browser poll and cron drive a run, and two ticks at once would process the same
	 * Airtable page and double-count. `WPCPM_Lock::take()` decides who holds the row in one statement
	 * the database answers by its unique key, so of two ticks taking it a moment apart one is refused;
	 * the token it answers is kept for `hold_lock()` and `release_lock()`. A lock left by a tick that
	 * died runs out after `LOCK_TIMEOUT`, and the next tick takes it over.
	 *
	 * @return bool
	 */
	private static function acquire_lock() {
		$token = (string) WPCPM_Lock::take( self::OPT_LOCK, self::LOCK_TIMEOUT );

		if ( '' === $token ) {
			return false;
		}

		self::$lock_token = $token;

		return true;
	}

	/**
	 * Hold the tick lock for one more `LOCK_TIMEOUT`, after a page of a long read (1.123.58).
	 *
	 * The budget is checked only between slices, and one slice of a long read can outlast the lock,
	 * which would let a second tick take it over and read the same pages beside this one. So every
	 * phase that pages through Airtable calls this after each page. False means the lock ran out and
	 * another tick took it: this tick stops at once, as one that lost its lock, and writes nothing.
	 *
	 * @return bool Whether this tick still holds the lock.
	 */
	private static function hold_lock() {
		self::$lock_token = (string) WPCPM_Lock::extend( self::OPT_LOCK, self::$lock_token, self::LOCK_TIMEOUT );

		return '' !== self::$lock_token;
	}

	/**
	 * Hold the tick lock through a record slice (section 11, item 161): for the fill's closing time and one
	 * `LOCK_TIMEOUT` more, since the plan step and the closing slice, with the report's build over the whole record,
	 * can outlast the lock's 120 seconds; and the run's `touched` stored, so the run reads as moving. Asked only at
	 * the record phase, so a run with `people_shadow` off makes the lock statements it made.
	 *
	 * @param array $state Sync state, by reference.
	 * @return bool Whether this tick still holds the lock.
	 */
	private static function hold_lock_for_record( array &$state ) {
		// The fill's closing time; a fill that names none (a suite's stand-in) holds the lock its ordinary time.
		$ttl = self::LOCK_TIMEOUT + ( defined( 'WPCPM_People_Fill::CLOSE_TTL' ) ? (int) constant( 'WPCPM_People_Fill::CLOSE_TTL' ) : 0 );

		self::$lock_token = (string) WPCPM_Lock::extend( self::OPT_LOCK, self::$lock_token, $ttl );

		if ( '' === self::$lock_token ) {
			return false;
		}

		$state['touched'] = time();

		update_option( self::OPT_STATE, $state, false );

		return true;
	}

	/**
	 * After a record slice whose tick lost its lock (section 11, item 160): when the state stored holds no record phase
	 * any more (the run canceled, or started over as a new run), the slice's own fill is let go of, its staging cleared
	 * and the fill's lock it holds released, since what it staged after the cancel is nobody else's to clear. A run
	 * still at record (another tick of it took the lock) keeps its staging.
	 *
	 * @param array $state The state of the slice that lost its lock.
	 */
	private static function let_go_of_lost_record( array $state ) {
		$now = get_option( self::OPT_STATE );

		if ( is_array( $now ) && isset( $now['phase'] ) && 'record' === $now['phase'] ) {
			return;
		}

		self::let_go_of_fill( $state );
	}

	/**
	 * Whether a run at its record phase is going though its `touched` is old (section 11, item 161): its tick lock is
	 * live (a record slice holds it for the closing time) or its fill waits. Only a state at `record` is asked, so a
	 * run with `people_shadow` off reads no lock.
	 *
	 * @param array $state Sync state.
	 * @return bool
	 */
	private static function record_going( array $state ) {
		if ( ! isset( $state['phase'] ) || 'record' !== $state['phase'] ) {
			return false;
		}

		if ( (int) WPCPM_Lock::until( self::OPT_LOCK ) > time() ) {
			return true;
		}

		return class_exists( 'WPCPM_People_Fill' ) && WPCPM_People_Fill::waiting( $state ) > 0;
	}

	/**
	 * Release the tick lock: only the row this tick took, so a tick whose lock ran out and was taken
	 * over never lets go of its successor's.
	 */
	private static function release_lock() {
		WPCPM_Lock::release( self::OPT_LOCK, self::$lock_token );

		self::$lock_token = '';
	}

	/**
	 * Process one slice of work.
	 *
	 * @param int|null $budget Seconds of work to attempt.
	 */
	public static function run_tick( $budget = null ) {
		// Once the site keeps the record, and while it is frozen, no slice runs, and a run going ends here
		// (`meets_site_mode()`, `meets_freeze()`).
		if ( self::meets_site_mode() || self::meets_freeze() ) {
			return;
		}

		$state = get_option( self::OPT_STATE );

		// A run the count check stopped waits for Run anyway, Sync now or Cancel, untouched.
		if ( ! is_array( $state ) || empty( $state['phase'] ) || 'done' === $state['phase'] || ! empty( $state['guard'] ) ) {
			return;
		}

		if ( ! self::acquire_lock() ) {
			return;
		}

		$budget   = ( null === $budget ) ? self::BUDGET : max( 1, (int) $budget );
		$deadline = microtime( true ) + $budget;
		$airtable = new WPCPM_Airtable();
		$settings = WPCPM_Settings::get();

		while ( microtime( true ) < $deadline && 'done' !== $state['phase'] ) {
			$before = $state['phase'];

			switch ( $state['phase'] ) {
				case 'reports':
					$result = self::phase_reports( $state, $airtable, $settings );
					break;
				case 'mentors':
					$result = self::phase_mentors( $state, $airtable, $settings );
					break;
				case 'tutors':
					$result = self::phase_tutors( $state, $airtable, $settings );
					break;
				case 'provision':
					$result = self::phase_provision( $state, $settings, $airtable );
					break;
				case 'record':
					// Section 11, item 161: a record slice holds the tick lock for the closing time, the run's touched
					// stored first, so no start reads the run as stalled while the slice runs.
					if ( ! self::hold_lock_for_record( $state ) ) {
						return;
					}

					$result = self::phase_record( $state, $airtable, $deadline );
					break;
				default:
					$state['phase'] = 'done';
					$result         = true;
					break;
			}

			// Every slice holds the lock longer before its state is written (`hold_lock()`), whatever its
			// phase: a tick whose lock was taken over, by a restart or by a tick that found it run out,
			// or lost under a long read, stops at once, since another tick holds the run now and a state
			// written here would be written over its work.
			if ( ! self::hold_lock() ) {
				// Section 11, item 160: a record slice in flight when the run was canceled or started over staged
				// after the staging was cleared; with no record phase stored any more, nobody else clears it.
				if ( 'record' === $before ) {
					self::let_go_of_lost_record( $state );
				}

				return;
			}

			if ( ! isset( $state['steps'][ $before ] ) ) {
				$state['steps'][ $before ] = 0;
			}
			++$state['steps'][ $before ];
			$state['touched'] = time();

			if ( is_wp_error( $result ) ) {
				update_option( self::OPT_ERROR, $result->get_error_message(), false );

				$delay = self::retry_delay( $result );

				// A refusal the base will take back - its own half-minute backoff, a server
				// error, a timeout - used to end the tick with the state saved and nothing
				// scheduled to pick it up: `cron_auto()` leaves a running run alone until it
				// has been idle past LOCK_TIMEOUT and then starts over from the first page,
				// so one 429 cost up to three hours of a stale index and re-read every page
				// already read. The stored offset is resumed instead, once the wait is over.
				// A credential or configuration error is not going to take itself back, so
				// the run still stops on it and the screen says why.
				if ( $delay > 0 ) {
					if ( empty( $state['retried'] ) ) {
						$state['notices'][] = sprintf(
							/* translators: %s: the error message Airtable, or the HTTP client, returned. */
							__( 'A read was refused during this run (%s). The run waited and carried on from where it stopped.', 'wpcredits-program-manager' ),
							$result->get_error_message()
						);
					}

					$state['retried'] = ( isset( $state['retried'] ) ? (int) $state['retried'] : 0 ) + 1;
				}

				update_option( self::OPT_STATE, $state, false );
				self::release_lock();

				if ( $delay > 0 && ! wp_next_scheduled( self::CRON_TICK ) ) {
					wp_schedule_single_event( time() + $delay, self::CRON_TICK );
				}

				return;
			}

			update_option( self::OPT_STATE, $state, false );

			// A fill waiting out a refused read (People R1, A16b): the tick ends, its state stored, and the next is
			// scheduled for the time the fill resumes. The fill's wait is its own: no error, no notice.
			$wait = 'record' === $state['phase'] && class_exists( 'WPCPM_People_Fill' ) ? WPCPM_People_Fill::waiting( $state ) : 0;

			if ( $wait > 0 ) {
				self::release_lock();

				if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
					wp_schedule_single_event( $wait, self::CRON_TICK );
				}

				return;
			}
		}

		self::release_lock();

		if ( 'done' === $state['phase'] ) {
			self::finish( $state );

			return;
		}

		if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_TICK );
		}
	}

	/**
	 * The record phase (People R1, A16b): with `people_shadow` on, one slice of the fill of the site's record of
	 * enrollments, `WPCPM_People_Fill::tick()`, its progress in `$state['record']`; the run's outputs were written at
	 * the end of provision, so nothing of the sync waits for the fill.
	 *
	 * The phase is `done` once the fill says it is over (`$state['record']['step']` is `done`) or the tick answers
	 * false (another fill held its lock: the fill wrote a skipped run row). The fill's failure stays the fill's: the
	 * tick never answers a `WP_Error`, so this phase never writes `OPT_ERROR` for it. With the setting turned off at
	 * `record`, the fill's staging is cleared, its lock let go when the run holds it, and the run ends.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param float          $deadline The tick's deadline, a `microtime( true )`.
	 * @return true
	 */
	private static function phase_record( array &$state, WPCPM_Airtable $airtable, $deadline ) {
		if ( ! self::shadow_on() || ! class_exists( 'WPCPM_People_Fill' ) ) {
			self::let_go_of_fill( $state );

			$state['phase'] = 'done';

			return true;
		}

		$going = WPCPM_People_Fill::tick( 'students', $state, $airtable, $deadline );

		if ( ! $going || ( isset( $state['record']['step'] ) && 'done' === $state['record']['step'] ) ) {
			$state['phase'] = 'done';
		}

		return true;
	}

	/**
	 * How long to wait before the tick that resumes a run a read failure stopped; 0 to stop for good.
	 *
	 * A rate limit carries its own answer, and never less than `RETRY_DELAY`, since that is
	 * how long the client itself will refuse to send anything. A server error, a body that
	 * would not decode and a transport failure (WordPress's own HTTP codes, the ones without
	 * the plugin's prefix) get the default: none of them is this site's doing and every one
	 * of them is usually gone half a minute later. A 4xx from Airtable - the token, its
	 * scopes, a table or a record the base does not have - and a missing token or base ID
	 * are not going to change on their own, and a tick that retried them every half minute
	 * would send the base the same refused request until somebody noticed.
	 *
	 * Neither are the count check's two stops (1.123.58): the counts stay as they are until
	 * somebody looks, so a stop waits for Run anyway. Nor a read past the page cap, which reads
	 * the same hundred pages again however long it waits, nor the institutions sync's own refusal
	 * of a read that came back with no names, which a setting puts right.
	 *
	 * Public since 1.123.58, so the mentors and institutions syncs wait out the same refusals.
	 *
	 * @param WP_Error $error What stopped the phase.
	 * @return int Seconds, or 0.
	 */
	public static function retry_delay( WP_Error $error ) {
		if ( WPCPM_Sync_Guard::is_stop( $error ) ) {
			return 0;
		}

		$code   = (string) $error->get_error_code();
		$data   = $error->get_error_data();
		$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 0;

		if ( 'wpcpm_airtable_rate_limited' === $code ) {
			return max( self::RETRY_DELAY, ( is_array( $data ) && isset( $data['retry_after'] ) ) ? (int) $data['retry_after'] : 0 );
		}

		if ( 'wpcpm_airtable_error' === $code ) {
			return $status >= 500 ? self::RETRY_DELAY : 0;
		}

		if ( in_array( $code, array( 'wpcpm_airtable_closed', 'wpcpm_no_token', 'wpcpm_no_base', 'wpcpm_no_table', 'wpcpm_not_connected', 'wpcpm_airtable_capped', 'wpcpm_institutions_no_fields', 'wpcpm_countries_no_table', 'wpcpm_institutions_empty_index' ), true ) ) {
			return 0;
		}

		return self::RETRY_DELAY;
	}

	/**
	 * Phase 1 - page through the student records in scope.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return bool|WP_Error False when the tick lost its lock (`hold_lock()`).
	 */
	private static function phase_reports( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$fields   = WPCPM_Mentors_Sync::fields();
		$statuses = WPCPM_Mentors_Sync::tracked_statuses( $settings );

		$page = $airtable->fetch_page(
			$settings['reports_table'],
			array(
				'formula' => $airtable->formula_in( $fields['report_status'], $statuses['all'] ),
				// `array_merge()`, not `+`: both lists are numerically keyed, and a union would
				// keep the left's keys and silently drop every column the right names.
				'fields'  => array_merge(
					array(
						$fields['report_name'],
						$fields['report_email'],
						$fields['report_status'],
						$fields['report_mentor'],
						$fields['report_instituton'],
						$fields['report_profile'],
						$fields['report_slack'],
						$fields['report_team'],
						$fields['report_website'],
						$fields['report_start'],
						$fields['report_end'],
						// Asked for by name, like every other column here: Airtable returns only
						// the fields a request lists, so a column left out of this list arrives as
						// an absent cell rather than as an error, and the roster would print
						// "Not recorded" for a student whose hours the base has been holding.
						$fields['report_hours'],
						$fields['report_link'],
						$fields['report_link_50h'],
						$fields['report_link_dev'],
						// The time Airtable last saw the student's report edited; read into user meta
						// when the account is provisioned (WPCPM_Student_Activity::META_EDITED).
						$fields['report_edited'],
					),
					// The Designer Track's screenshot columns. Airtable returns only the fields
					// a request lists, so a column left out arrives as an absent cell rather
					// than as an error, and every card would say the base holds nothing.
					WPCPM_Student_Report_Form::image_columns()
				),
				'offset'  => $state['offset'],
			)
		);

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		if ( ! self::hold_lock() ) {
			return false;
		}

		foreach ( $page['records'] as $record ) {
			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();

			$read = static function ( $key ) use ( $cells, $fields ) {
				return WPCPM_Airtable::flatten( isset( $cells[ $fields[ $key ] ] ) ? $cells[ $fields[ $key ] ] : '' );
			};

			$status  = $read( 'report_status' );
			$track   = WPCPM_Program::track( $status );
			$email   = $read( 'report_email' );
			$profile = $read( 'report_profile' );

			$mentor_ids      = WPCPM_Airtable::link_ids( isset( $cells[ $fields['report_mentor'] ] ) ? $cells[ $fields['report_mentor'] ] : array() );
			$institution_ids = WPCPM_Airtable::link_ids( isset( $cells[ $fields['report_instituton'] ] ) ? $cells[ $fields['report_instituton'] ] : array() );

			$state['students'][] = array(
				'record_id'      => isset( $record['id'] ) ? (string) $record['id'] : '',
				'name'           => trim( $read( 'report_name' ) ),
				'email'          => $email,
				'email_key'      => strtolower( trim( $email ) ),
				// The track is the program: there is no separate Program column in
				// Airtable, and the status is also what decides which reporting form
				// applies.
				'program'        => $status,
				'is_past'        => in_array( $status, $statuses['past'], true ),
				// A past student whose status reads as graduated, completed, finished or passed.
				'is_graduate'    => in_array( $status, $statuses['past'], true ) && WPCPM_Program::is_graduation( $status ),
				'start'          => $read( 'report_start' ),
				'end'            => $read( 'report_end' ),
				'institution'    => WPCPM_Mentors_Sync::resolve_stored(
					WPCPM_Airtable::flatten( isset( $cells[ $fields['report_instituton'] ] ) ? $cells[ $fields['report_instituton'] ] : '' ),
					'institutions'
				),
				'profile'        => $profile,
				'username'       => WPCPM_Mentors_Sync::wporg_username( $profile ),
				'slack'          => $read( 'report_slack' ),
				'team'           => WPCPM_Mentors_Sync::resolve_stored(
					WPCPM_Airtable::flatten( isset( $cells[ $fields['report_team'] ] ) ? $cells[ $fields['report_team'] ] : '' ),
					'teams'
				),
				'website'        => $read( 'report_website' ),
				// The string the base sends, undivided: `WPCPM_Program::hours_target()` has the
				// denominator and the Developer Track's is 0, so a number formatted here would
				// have to invent one. It reaches `wpcpm_student_program` with the rest of this
				// row, which is what stops the next sync from wiping the value `apply_report()`
				// wrote there when a student saved their own report between runs.
				'hours'          => $read( 'report_hours' ),
				// All three formula fields are always populated, so the track is what decides
				// which one is this student's real link. Unknown track falls back to the
				// 150-hour link rather than to nothing: a finished student keeps a working
				// link to the form they filled in.
				'link'           => $read( WPCPM_Mentors_Sync::link_field( $track ) ),
				// Filled by the email-keyed pass over the Students table, below. Declared here so
				// the row's shape is the same whether or not that pass found anything.
				'tutor'          => '',
				'field_of_study' => '',
				'accessibility'  => '',
				'mentor_id'      => ! empty( $mentor_ids ) ? $mentor_ids[0] : '',
				// The reports-side institution link kept as an ID beside the resolved name:
				// the stamp of last resort for an account whose Students row the email join
				// cannot find. Stripped before the row becomes `wpcpm_student_program`.
				'institution_id' => ( ! empty( $institution_ids ) && WPCPM_Mentors_Sync::is_record_id( $institution_ids[0] ) ) ? (string) $institution_ids[0] : '',
				// When Airtable created the row, as the API sends it with every record (ISO
				// 8601, UTC). Read by `choose_report()` when one address has several report
				// rows: the most recently created active one is the row the account follows.
				// Stripped before the row becomes `wpcpm_student_program`, like `mentor_id`
				// and `institution_id` above it.
				'created'        => isset( $record['createdTime'] ) ? (string) $record['createdTime'] : '',
				// The "Student report last edited" cell (ISO 8601, UTC). Written to user meta by the
				// provision step and stripped before the row becomes `wpcpm_student_program`.
				'report_edited'  => $read( 'report_edited' ),
				// How many files each screenshot column holds, and nothing else about them.
				// The Student Report Card shows this site's own copy of a screenshot and says
				// "1 file on record in Airtable" when it has none; the base's own attachment
				// URLs are signed and expire within hours, so a row that carried one would be
				// a broken picture by the afternoon (design spec of 7 September 2026,
				// section 5). Kept here rather than read live because the card is drawn from
				// this row and never from the record.
				'report_files'   => self::attachment_counts( $cells ),
			);

			++$state['stats']['students_seen'];

			// Collect the mentors whose profiles the next phase has to read.
			if ( ! empty( $mentor_ids ) && ! in_array( $mentor_ids[0], $state['pending'], true ) ) {
				$state['pending'][] = $mentor_ids[0];
			}
		}

		$state['offset'] = $page['offset'];

		if ( empty( $page['offset'] ) ) {
			$state['phase']  = 'mentors';
			$state['offset'] = null;
			$state['cursor'] = 0;
		}

		return true;
	}

	/**
	 * How many files each screenshot column of one record holds.
	 *
	 * Only the columns that hold something: ten zeroes on every student of every track would be
	 * a row of nothing written to user meta for all of them, and an absent key reads as none.
	 *
	 * @param array $cells The record's fields, as Airtable sent them.
	 * @return array<string, int> Airtable field name => file count.
	 */
	private static function attachment_counts( array $cells ) {
		$counts = array();

		foreach ( WPCPM_Student_Report_Form::image_columns() as $column ) {
			$held = ( isset( $cells[ $column ] ) && is_array( $cells[ $column ] ) ) ? count( $cells[ $column ] ) : 0;

			if ( $held > 0 ) {
				$counts[ $column ] = $held;
			}
		}

		return $counts;
	}

	/**
	 * Phase 2 - build each mentor's contact card.
	 *
	 * Airtable gives a name, an email and a profile URL. Everything else a student
	 * would use to reach their mentor - Slack handle, job line, site, teams - comes
	 * from the WordPress.org profile, one request each. A handful per slice keeps
	 * any single tick short.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return bool|WP_Error False when the tick lost its lock (`hold_lock()`).
	 */
	private static function phase_mentors( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$pending = isset( $state['pending'] ) ? array_values( (array) $state['pending'] ) : array();

		if ( empty( $pending ) ) {
			$state['phase']  = 'tutors';
			$state['offset'] = null;

			return true;
		}

		$fields = WPCPM_Mentors_Sync::fields();
		$batch  = array_splice( $pending, 0, 4 );

		foreach ( $batch as $record_id ) {
			$record = $airtable->get_record( $settings['mentors_table'], $record_id );

			// One read of a record is this phase's page: the lock is held longer after each.
			if ( ! self::hold_lock() ) {
				return false;
			}

			if ( is_wp_error( $record ) ) {
				// Only a refusal about this one record is this one mentor's problem, and then
				// the students who have them keep everything else and lose only the contact
				// card. A rate limit, a credential refusal, a server error or a transport
				// failure is about the run: treated as one unreadable mentor it burned through
				// the whole pending list in one tick, wrote an empty mentor card onto every
				// student and reported a clean run. Returned instead, so the tick stops where
				// the paging phases stop and `run_tick()` decides whether to come back to it.
				if ( ! self::about_one_record( $record ) ) {
					return $record;
				}

				$state['notices'][] = sprintf(
					/* translators: 1: Airtable record ID, 2: error message. */
					__( 'Could not read mentor %1$s: %2$s', 'wpcredits-program-manager' ),
					$record_id,
					$record->get_error_message()
				);
				continue;
			}

			$cells = isset( $record['fields'] ) ? (array) $record['fields'] : array();

			$name    = trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['mentor_name'] ] ) ? $cells[ $fields['mentor_name'] ] : '' ) );
			$email   = trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['mentor_email'] ] ) ? $cells[ $fields['mentor_email'] ] : '' ) );
			$profile = trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['mentor_profile'] ] ) ? $cells[ $fields['mentor_profile'] ] : '' ) );
			$user    = WPCPM_Mentors_Sync::wporg_username( $profile );

			$card = array(
				'record_id'     => $record_id,
				'name'          => $name,
				'email'         => $email,
				'username'      => $user,
				'profile'       => '' !== $user ? 'https://profiles.wordpress.org/' . rawurlencode( $user ) . '/' : $profile,
				'slack'         => '',
				'jobline'       => '',
				'location'      => '',
				'website'       => '',
				'website_label' => '',
				'github'        => '',
				'teams'         => array(),
				'avatar'        => '',
			);

			$read = ( '' !== $user ) ? WPCPM_WPorg_Profile::get( $user ) : null;

			if ( is_array( $read ) ) {
				++$state['stats']['profiles_read'];

				// Airtable is authoritative for name and email - a program manager
				// maintains those. The profile only fills what Airtable has no column
				// for, and never overwrites a value already present.
				$card['name']          = '' !== $card['name'] ? $card['name'] : $read['name'];
				$card['slack']         = $read['slack'];
				$card['jobline']       = $read['jobline'];
				$card['location']      = $read['location'];
				$card['website']       = $read['website'];
				$card['website_label'] = $read['website_label'];
				$card['github']        = $read['github'];
				$card['teams']         = $read['teams'];
				$card['avatar']        = $read['avatar'];
			} elseif ( '' !== $user ) {
				$state['notices'][] = sprintf(
					/* translators: %s: WordPress.org username. */
					__( 'No readable WordPress.org profile for mentor @%s, so their Slack handle and site are missing.', 'wpcredits-program-manager' ),
					$user
				);
			}

			$state['mentors'][ $record_id ] = $card;
			++$state['stats']['mentors_seen'];
		}

		$state['pending'] = $pending;

		if ( empty( $pending ) ) {
			$state['phase']  = 'tutors';
			$state['offset'] = null;
		}

		return true;
	}

	/**
	 * Whether a failed record read says something about that record rather than about the run.
	 *
	 * The client answers a plain HTTP failure with `wpcpm_airtable_error` and the status in
	 * the error data. A 404 is a record that is gone and a 400 or 422 a record ID the base
	 * would not take: both are about the one row asked for. A 401 or 403 is the token, a 429
	 * is the whole base for the next half minute (the client answers those with its own code,
	 * and the status is checked as well so the answer does not depend on which it sends), and
	 * every 5xx and every code that is not the client's own - a timeout, a missing token - is
	 * about every request the tick would make next.
	 *
	 * @param WP_Error $error What the client returned.
	 * @return bool
	 */
	private static function about_one_record( WP_Error $error ) {
		if ( 'wpcpm_airtable_error' !== $error->get_error_code() ) {
			return false;
		}

		$data   = $error->get_error_data();
		$status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 0;

		return $status >= 400 && $status < 500 && ! in_array( $status, array( 401, 403, 429 ), true );
	}

	/**
	 * Phase 3 - the Students table, read once, for two things at once.
	 *
	 * The three email-keyed maps that give each account its tutor, field of study and
	 * accessibility needs, exactly as the Mentors sync builds them; and, since the
	 * Institutions module, the roster: one row per Students record, keyed by its record
	 * ID, in the shape `WPCPM_Roster_Index` stores (design spec section 8.1). One pass,
	 * because a second phase paging the same 800 rows at a second cadence with a second
	 * date rule is how two surfaces come to disagree about the same student.
	 *
	 * The row holds no free text and never the accessibility disclosure: that was told to
	 * the program, not to the school, and the index is what an institution reads.
	 * `Accessibility needs` still feeds the map behind `wpcpm_student_program`, as before.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return bool|WP_Error False when the tick lost its lock (`hold_lock()`).
	 */
	private static function phase_tutors( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$fields = WPCPM_Mentors_Sync::fields();

		$page = $airtable->fetch_page(
			$settings['students_table'],
			array(
				'fields' => array(
					$fields['student_record_name'],
					$fields['student_email'],
					$fields['student_status'],
					$fields['student_institution'],
					$fields['student_start'],
					$fields['student_end'],
					$fields['student_mentor'],
					$fields['student_profile'],
					$fields['student_tutor'],
					$fields['student_tutors'],
					$fields['student_study'],
					$fields['student_access'],
					$fields['student_import_key'],
				),
				'offset' => $state['offset'],
			)
		);

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		if ( ! self::hold_lock() ) {
			return false;
		}

		// A run already in flight when this shipped has no `rows`; it gets an empty set here
		// and `finish()` treats a missing key, not an empty one, as "leave the index alone".
		if ( ! isset( $state['rows'] ) || ! is_array( $state['rows'] ) ) {
			$state['rows'] = array();
		}

		foreach ( $page['records'] as $record ) {
			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();

			$read = static function ( $key ) use ( $cells, $fields ) {
				return trim( WPCPM_Airtable::flatten( isset( $cells[ $fields[ $key ] ] ) ? $cells[ $fields[ $key ] ] : '' ) );
			};

			$email     = $read( 'student_email' );
			$email_key = strtolower( $email );
			$tutor     = $read( 'student_tutor' );

			if ( '' === $tutor ) {
				$tutor = $read( 'student_tutors' );
			}

			// Both live only in the Students table, so this email-keyed pass is the only
			// place they can be picked up. Parallel maps, so a run already in flight when
			// this shipped keeps working - a missing key reads as absent.
			$study  = $read( 'student_study' );
			$access = $read( 'student_access' );

			if ( '' !== $email_key ) {
				if ( '' !== $tutor ) {
					$state['tutors'][ $email_key ] = $tutor;
				}

				if ( '' !== $study ) {
					$state['study'][ $email_key ] = $study;
				}

				if ( '' !== $access ) {
					$state['access'][ $email_key ] = $access;
				}
			}

			$record_id = isset( $record['id'] ) ? trim( (string) $record['id'] ) : '';

			if ( ! WPCPM_People_Keys::is_enrollment_key( $record_id ) ) {
				continue;
			}

			// The first ID of the link and nothing else: 797 of 800 rows link to exactly one
			// institution and none to more, so a second ID would be a data error to surface,
			// not a second school to file the student under.
			$links       = WPCPM_Airtable::link_ids( isset( $cells[ $fields['student_institution'] ] ) ? $cells[ $fields['student_institution'] ] : array() );
			$institution = ( ! empty( $links ) && WPCPM_Mentors_Sync::is_record_id( $links[0] ) ) ? trim( (string) $links[0] ) : '';
			$mentors     = WPCPM_Airtable::link_ids( isset( $cells[ $fields['student_mentor'] ] ) ? $cells[ $fields['student_mentor'] ] : array() );

			$state['rows'][ $record_id ] = array(
				'record_id'      => $record_id,
				'name'           => $read( 'student_record_name' ),
				'email'          => $email,
				'email_key'      => $email_key,
				'status'         => $read( 'student_status' ),
				'institution'    => $institution,
				// Stored as read. `WPCPM_Cohort::key()` files anything that is not a plain
				// date under "no start date", so a field type change in the base surfaces
				// as an empty cohort rather than being papered over here.
				'start'          => $read( 'student_start' ),
				'end'            => $read( 'student_end' ),
				'has_mentor'     => ! empty( $mentors ),
				'username'       => WPCPM_Mentors_Sync::wporg_username( $read( 'student_profile' ) ),
				'field_of_study' => $study,
				'tutor'          => $tutor,
				'import_key'     => $read( 'student_import_key' ),
				// Filled by `phase_provision()` from the reports row this student joins to,
				// which is the only place any of these four exists. Declared here so every row
				// has the same shape whether or not that join finds anything.
				'mentor_name'    => '',
				'team'           => '',
				'website'        => '',
				'hours'          => '',
				// Both filled by `phase_provision()`, which is where the reports and the
				// accounts are; declared here so every row has the same shape.
				'reports'        => array(),
				'user_id'        => 0,
				// Never written on this site: the sync's own rows carry 0, and `WPCPM_Roster_Index`
				// stamps the key on the rows an import or an edit writes between runs, which is
				// how `write_all()` tells those apart from the copy this pass read.
				'touched'        => 0,
			);

			// Not `++`: a run that started under the previous version has no such key yet.
			$state['stats']['rows_read'] = ( isset( $state['stats']['rows_read'] ) ? (int) $state['stats']['rows_read'] : 0 ) + 1;
		}

		$state['offset'] = $page['offset'];

		if ( empty( $page['offset'] ) ) {
			$state['phase']  = 'provision';
			$state['offset'] = null;
			$state['cursor'] = 0;
		}

		return true;
	}

	/**
	 * Phase 4 - create or update each student's account and write their details.
	 *
	 * Resumable by index: creating a few hundred users is well past one request,
	 * and a tick that runs out mid-list must carry on where it stopped rather than
	 * start again.
	 *
	 * Which report row an account follows is settled before the first slice, once per run,
	 * for every address the run fetched more than one row for (`governing_reports()`), and
	 * kept in the state: the choice reads the accounts' stamps, which the slices move, and a
	 * choice re-made each tick would log itself each tick.
	 *
	 * The last slice, the one with nobody left in it, seeds the course of the pending students the
	 * site knows none for (`seed_courses()`), before the departed lose their access.
	 *
	 * **With `people_shadow` on, the run's outputs are written here, before the record phase**
	 * (`write_outputs()`), so the fill never delays the rosters, the report or the cleared error. The
	 * last slice then marks them due (`outputs_at`, the moment they are stamped with) and ends; the
	 * slice after it writes them, marks them written (`outputs`) and moves the run to `record`. Two
	 * slices, so a tick that dies on the way never repeats the revoke to reach them: resumed with the
	 * mark due and not written, the run writes them all again from the state as stored, with the same
	 * moment, so each is written with the value it had, unless the site changed it in between: the
	 * roster index keeps the rows touched since the read, the reconciliation reads the test
	 * institutions, and the first pending run's moment is written only while it is absent. Once
	 * written, `finish()` leaves them. With the setting off the last slice ends at `done` and
	 * `finish()` writes them, as it always did.
	 *
	 * **That slice asks the count check first** (1.123.58, `WPCPM_Sync_Guard`): a run that read no
	 * current student, or under half as many as there are accounts linked to a record and marked
	 * active, takes nobody's role. The two counts go on the state (`guard`), the phase stays where it
	 * is, and the guard's error is answered, which `run_tick()` stores as the last error with the
	 * state kept. A past student is read but is not current, so is not counted.
	 *
	 * @param array               $state    Sync state, by reference.
	 * @param array               $settings Plugin settings.
	 * @param WPCPM_Airtable|null $airtable Client, for the course seed; none seeds nothing.
	 * @return true|WP_Error
	 */
	private static function phase_provision( array &$state, array $settings, $airtable = null ) {
		$students = isset( $state['students'] ) ? (array) $state['students'] : array();
		$cursor   = isset( $state['cursor'] ) ? (int) $state['cursor'] : 0;
		$slice    = array_slice( $students, $cursor, 15, true );

		if ( empty( $slice ) ) {
			// The outputs the last slice marked due: written now, whether the setting is still on or not.
			if ( ! empty( $state['outputs_at'] ) ) {
				// Refused while the record is frozen: the run was ended, its lock let go, so the tick stops at its next
				// hold of the lock and writes nothing.
				if ( ! self::write_outputs( $state ) ) {
					return true;
				}

				$state['phase'] = self::shadow_on() ? 'record' : 'done';

				return true;
			}

			$check = WPCPM_Sync_Guard::check( 'students', self::current_read( $students ), self::linked_active(), ! empty( $state['accepted'] ) );

			if ( is_wp_error( $check ) ) {
				$counts         = (array) $check->get_error_data();
				$state['guard'] = array(
					'read'   => (int) $counts['read'],
					'linked' => (int) $counts['linked'],
				);

				return $check;
			}

			self::seed_courses( $state, $settings, $airtable );
			self::settle_owed( $state );
			self::revoke_departed( $state, $settings );

			if ( self::shadow_on() ) {
				$state['outputs_at'] = time();

				return true;
			}

			$state['phase'] = 'done';

			return true;
		}

		$by_email = self::rows_by_email( $state );
		$fetched  = self::reports_by_record( $state );

		if ( ! isset( $state['governing'] ) || ! is_array( $state['governing'] ) ) {
			$state['governing'] = self::governing_reports( $state );
		}

		// One moment for every stamp of the students waiting to graduate this run writes (`META_PENDING`), and whether
		// they are first sights: not while no run that stamped from its first slice has finished. Where the step began,
		// too: a run already in flight at the deploy, whose first slices stamped nobody, must not end the marking.
		if ( ! isset( $state['pending_at'] ) ) {
			$state['pending_at']     = time();
			$state['pending_before'] = false === get_option( self::OPT_PENDING_FROM, false );
			$state['pending_cursor'] = $cursor;
		}

		foreach ( $slice as $index => $student ) {
			$state['cursor'] = $index + 1;

			if ( '' === $student['record_id'] ) {
				continue;
			}

			// The Students rows behind this report, by email, resolved before the account:
			// a row's `reports` list is about the record in Airtable and is filled whether
			// or not an account exists, because a graduate with no account is still a
			// finished student on the roster.
			$join = self::join_students_rows( $state, $student, $by_email );

			// Past students keep the account they already have but are not newly
			// provisioned: an account is for someone who needs to sign in.
			$user_id = self::provision_student( $student, $state, $fetched, ! $student['is_past'] );

			if ( ! $user_id ) {
				continue;
			}

			// The three answers that live on the Students row alone. A conflict copies none of them: the
			// row is not this account's for sure, so the account keeps what it had.
			if ( ! empty( $join['conflict'] ) ) {
				$held = get_user_meta( $user_id, self::META_PROGRAM, true );

				foreach ( array( 'tutor', 'field_of_study', 'accessibility' ) as $own ) {
					if ( is_array( $held ) && isset( $held[ $own ] ) ) {
						$student[ $own ] = $held[ $own ];
					}
				}
			} else {
				if ( isset( $state['tutors'][ $student['email_key'] ] ) ) {
					$student['tutor'] = $state['tutors'][ $student['email_key'] ];
				}

				if ( isset( $state['study'][ $student['email_key'] ] ) ) {
					$student['field_of_study'] = $state['study'][ $student['email_key'] ];
				}

				if ( isset( $state['access'][ $student['email_key'] ] ) ) {
					$student['accessibility'] = $state['access'][ $student['email_key'] ];
				}
			}

			$mentor = ( '' !== $student['mentor_id'] && isset( $state['mentors'][ $student['mentor_id'] ] ) )
				? $state['mentors'][ $student['mentor_id'] ]
				: array();

			if ( empty( $mentor ) ) {
				++$state['stats']['no_mentor'];
			}

			$program = $student;
			unset( $program['email_key'], $program['mentor_id'], $program['institution_id'], $program['created'], $program['report_edited'], $program['is_graduate'] );

			// Whose word the stamp below is on, beside the resolved name the cards print.
			$program['institution_source'] = $join['source'];

			// The row about to be replaced, read while it is still there: it names the track the
			// student was on at the last run, which is the one thing the new row may no longer say.
			$replaced = get_user_meta( $user_id, self::META_PROGRAM, true );

			update_user_meta( $user_id, self::META_RECORD_ID, $student['record_id'] );
			update_user_meta( $user_id, self::META_ACTIVE, $student['is_past'] ? 0 : 1 );
			update_user_meta( $user_id, self::META_PROGRAM, wp_slash( $program ) );

			// Students edit their report through outside forms too, so Airtable's own edit time is
			// activity the site could not otherwise see. A cell that does not parse leaves the meta as it was,
			// and so does a row read by a run that began before the column was asked for (one crossing
			// the deploy carries rows with no such key).
			$cell   = isset( $student['report_edited'] ) ? (string) $student['report_edited'] : '';
			$edited = '' === $cell ? false : strtotime( $cell );

			if ( false !== $edited && $edited > 0 ) {
				update_user_meta( $user_id, WPCPM_Student_Activity::META_EDITED, $edited );
			}

			self::remember_course( $user_id, $student['program'], ! empty( $student['is_past'] ), $replaced );

			// A student waiting to graduate whose course the site has never known: their Feedback
			// row is read for it once, at the end of the run, with everyone else in the same state.
			if ( WPCPM_Program::STATUS_PENDING === trim( (string) $student['program'] )
				&& ! metadata_exists( 'user', $user_id, self::META_COURSE ) ) {
				self::queue_course_seed( $state, $user_id, $student, $join['institution'] );
			}
			update_user_meta( $user_id, self::META_MENTOR, wp_slash( $mentor ) );
			update_user_meta( $user_id, self::META_UPDATED, time() );

			// The stamp the institution fence reads. Deleted, never written empty: see the
			// constant. Counted only where the reports side stood in for an address the
			// Students table has no row for at all, so the manager screen can say how many
			// records that table still lacks. A row that exists and names no institution is
			// not one of those: it leaves the fence closed and is counted on the
			// reconciliation card, under the rows with no institution.
			if ( WPCPM_Mentors_Sync::is_record_id( $join['institution'] ) ) {
				update_user_meta( $user_id, self::META_INSTITUTION, $join['institution'] );

				if ( 'reports' === $join['source'] ) {
					$state['stats']['stamped_from_reports'] = ( isset( $state['stats']['stamped_from_reports'] ) ? (int) $state['stats']['stamped_from_reports'] : 0 ) + 1;
				}
			} else {
				delete_user_meta( $user_id, self::META_INSTITUTION );
			}

			foreach ( $join['rows'] as $record_id ) {
				$state['rows'][ $record_id ]['user_id'] = (int) $user_id;
			}

			self::stamp_pending( $user_id, $join['rows'], $state );

			// A student whose pairing has settled on a new mentor leaves the old mentor's upcoming
			// group sessions, with the mail that takes each out of their calendar: nothing else took
			// them off, and they kept a series' reminders for as long as it ran (the deep check of
			// 1.109.1, SESSIONS-7). After the card is written, since the card is one of the two sides
			// that have to agree. Guarded, so the sync still runs where that module is not loaded.
			// What it answers (group sessions left plus one-to-one calls canceled) is counted, so the
			// report says what the run took off moved students; `isset()`, since a run in flight when
			// this count was added began without the key.
			if ( class_exists( 'WPCPM_Group_Sessions' ) ) {
				$moved_off = (int) WPCPM_Group_Sessions::leave_former( $user_id );

				$state['stats']['moved_off'] = ( isset( $state['stats']['moved_off'] ) ? (int) $state['stats']['moved_off'] : 0 ) + $moved_off;
			}

			++$state['stats']['assigned'];
		}

		return true;
	}

	/**
	 * At the end of a run, look at every account that owes a Pending graduation for a Feedback form 3 finished on the
	 * site (1.123.95, `WPCPM_Student_Graduation::retry()`), not only the ones this run provisioned.
	 *
	 * Each is given the Students rows this run joined to it, as the run read them, and whether the run read its reports
	 * row at all. A row written is marked Pending graduation in the run's own rows, so the roster `finish()` writes says
	 * so from this run.
	 *
	 * **It never stalls the run.** Each account is tried inside its own catch: a fault is that account's debt, kept
	 * with its words, and one notice. The step has `STEP_BUDGET` seconds and each read or write five at most; the first
	 * time the base does not answer (anything but a refusal of one row), or the second time running it gives the same
	 * refusal (status and error type), the step stops. What is left is left for the
	 * next run, in one notice. Nothing here stops the run: its revoke and its end are always reached, so nothing may
	 * throw out of this method (`settle_owed_step()` holds the work, and this the last catch).
	 *
	 * @param array $state Sync state, by reference.
	 */
	private static function settle_owed( array &$state ) {
		if ( ! class_exists( 'WPCPM_Student_Graduation' ) ) {
			return;
		}

		try {
			self::settle_owed_step( $state );
		} catch ( \Throwable $fault ) {
			$state['notices'][] = $fault->getMessage();
		}
	}

	/**
	 * The work of `settle_owed()`, every account in its own catch. The freeze, asked afresh before each account
	 * (`WPCPM_People_Freeze::holds_fresh()`), or its refusal stops it at once, with no notice, every debt left as it was.
	 *
	 * @param array $state Sync state, by reference.
	 */
	private static function settle_owed_step( array &$state ) {
		$owing = WPCPM_Student_Graduation::owing();

		if ( empty( $owing ) ) {
			return;
		}

		$deadline = WPCPM_Student_Graduation::now() + WPCPM_Student_Graduation::STEP_BUDGET;
		$known    = array();

		foreach ( (array) $state['students'] as $student ) {
			if ( ! empty( $student['record_id'] ) ) {
				$known[ (string) $student['record_id'] ] = isset( $student['name'] ) ? (string) $student['name'] : '';
			}
		}

		$rows = array();

		foreach ( isset( $state['rows'] ) ? (array) $state['rows'] : array() as $record_id => $row ) {
			$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
			$status  = isset( $row['status'] ) ? trim( (string) $row['status'] ) : '';

			if ( $user_id > 0 && ! in_array( $status, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
				$rows[ $user_id ][ (string) $record_id ] = $status;
			}
		}

		// Oldest attempt first (a debt never tried first, ties by account), so the accounts a stopped step did not reach
		// go first in the next run; every account tried is stamped `tried` now by its outcome.
		uksort(
			$owing,
			static function ( $a, $b ) use ( $owing ) {
				return array( (int) $owing[ $a ]['tried'], (int) $a ) <=> array( (int) $owing[ $b ]['tried'], (int) $b );
			}
		);

		$ids  = array_keys( $owing );
		$left = 0;
		// The last account's refusal, as status and error type: the same one twice running is met by every row.
		$last = '';

		foreach ( $ids as $n => $user_id ) {
			// The record frozen for the move since the run's last ask: this request's copy of the freeze's option would
			// still say "not frozen", so it is read afresh before each account, and the step stops at the first frozen
			// answer with no notice, the debts left owed for the first run after the freeze.
			if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds_fresh() ) {
				return;
			}

			// Under a second of the step left: this account and every one after it wait for the next run.
			if ( $deadline - WPCPM_Student_Graduation::now() < 1 ) {
				$left = count( $ids ) - $n;
				break;
			}

			$name = (string) $user_id;

			try {
				$report  = trim( (string) get_user_meta( $user_id, self::META_RECORD_ID, true ) );
				$name    = '' !== $report && ! empty( $known[ $report ] ) ? $known[ $report ] : ( '' !== $report ? $report : $name );
				$written = WPCPM_Student_Graduation::retry( $user_id, isset( $rows[ $user_id ] ) ? $rows[ $user_id ] : array(), '' !== $report && isset( $known[ $report ] ), $deadline );
			} catch ( \Throwable $fault ) {
				$written = new WP_Error( 'wpcpm_pending_fault', $fault->getMessage() );

				// The debt is kept with the fault's words; a fault while keeping it leaves the debt as it was.
				try {
					WPCPM_Student_Graduation::keep_owed( $user_id, $fault->getMessage() );
				} catch ( \Throwable $also ) {
					$written = new WP_Error( 'wpcpm_pending_fault', $fault->getMessage() . ' ' . $also->getMessage() );
				}
			}

			// The record frozen for the move meanwhile: every account would get the same answer, and a run that meets the
			// freeze ends itself at its outputs and writes no report, so the step stops here with no notice. The debts
			// stay owed, untouched, for the first run after the freeze.
			if ( is_wp_error( $written ) && 'wpcpm_people_frozen' === $written->get_error_code() ) {
				return;
			}

			if ( ! is_wp_error( $written ) ) {
				foreach ( $written as $record_id ) {
					$state['rows'][ $record_id ]['status'] = WPCPM_Program::STATUS_PENDING;
				}

				$last = '';

				continue;
			}

			$state['notices'][] = sprintf(
				/* translators: 1: student name, 2: the error message the program's records, or the HTTP client, returned. */
				__( '%1$s finished Feedback form 3 on this site, and their status could not be set to Pending graduation in the program\'s records (%2$s). The next run tries again.', 'wpcredits-program-manager' ),
				$name,
				$written->get_error_message()
			);

			$data  = $written->get_error_data();
			$cause = is_array( $data ) && isset( $data['cause'] ) && $data['cause'] instanceof WP_Error ? $data['cause'] : null;

			// The base not answering, as against a refusal of one row: the others would wait on it too.
			if ( $cause && ! self::refuses_one( $cause ) ) {
				$left = count( $ids ) - $n - 1;
				break;
			}

			// The same refusal as the account before (a missing table, a column or a value the base refuses): one every
			// row meets, so the step stops. One row's own refusal lets the next account go.
			$refusal = $cause ? self::refusal_of( $cause ) : '';

			if ( '' !== $refusal && $refusal === $last ) {
				$left = count( $ids ) - $n - 1;
				break;
			}

			$last = $refusal;
		}

		if ( $left > 0 ) {
			$state['notices'][] = sprintf(
				/* translators: %s: how many students still owe their status. */
				_n( '%s student still owes their status: the next run goes on.', '%s students still owe their status: the next run goes on.', $left, 'wpcredits-program-manager' ),
				number_format_i18n( $left )
			);
		}
	}

	/**
	 * A refusal's signature, its status and the error type the records gave, for telling a repeat.
	 *
	 * @param WP_Error $error The client's error.
	 * @return string
	 */
	private static function refusal_of( WP_Error $error ) {
		$data = $error->get_error_data();

		return ( is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0 ) . '|' . ( is_array( $data ) && isset( $data['error_type'] ) ? (string) $data['error_type'] : '' );
	}

	/**
	 * Whether an error is the base refusing one record (a 4xx other than 401, 403 and a rate limit), as against an error
	 * every row would meet alike: a timeout, a server error, a rate limit, a broken connection, a token the base refuses
	 * (401, 403: a missing scope refuses every row) or a missing setting (`WPCPM_Student_Graduation` answers one with
	 * its own error, `wpcpm_pending_no_column`).
	 *
	 * @param WP_Error $error The client's error.
	 * @return bool
	 */
	private static function refuses_one( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

		return 'wpcpm_airtable_error' === $error->get_error_code() && $status >= 400 && $status < 500 && ! in_array( $status, array( 401, 403, 429 ), true );
	}

	/**
	 * Stamp, keep or clear when the account was first seen waiting to graduate (`META_PENDING`), from the Students rows
	 * this run read for it: pending when one of them says Pending graduation. No row, no word: the stamp is left as it
	 * was. Read from the account's meta: usually from the cache the program row's read above filled, and at most one
	 * read of the account's meta where a write just before it emptied that cache. Written only when it changes, so a
	 * run costs, per account, at most that one read and a write for each student who became pending or stopped being so.
	 *
	 * @param int      $user_id The student's account.
	 * @param string[] $rows    The Students record IDs this run joined to the account.
	 * @param array    $state   Sync state: `rows`, `pending_at`, `pending_before`.
	 */
	private static function stamp_pending( $user_id, array $rows, array $state ) {
		if ( empty( $rows ) ) {
			return;
		}

		$pending = false;

		foreach ( $rows as $record_id ) {
			if ( isset( $state['rows'][ $record_id ]['status'] ) && WPCPM_Program::STATUS_PENDING === trim( (string) $state['rows'][ $record_id ]['status'] ) ) {
				$pending = true;
				break;
			}
		}

		$held = get_user_meta( $user_id, self::META_PENDING, true );

		// The site set the status after this run began (1.123.95, `WPCPM_Student_Graduation::META_SET`): the run read the
		// row before that write, and its word is older than the stamp's.
		if ( ! $pending && class_exists( 'WPCPM_Student_Graduation' ) ) {
			$set = get_user_meta( $user_id, WPCPM_Student_Graduation::META_SET, true );

			if ( is_array( $set ) && isset( $set['at'] ) && (int) $set['at'] >= ( isset( $state['started'] ) ? (int) $state['started'] : PHP_INT_MAX ) ) {
				return;
			}
		}

		if ( ! $pending ) {
			if ( '' !== $held && false !== $held ) {
				delete_user_meta( $user_id, self::META_PENDING );
			}

			return;
		}

		if ( is_array( $held ) && ! empty( $held['at'] ) ) {
			return;
		}

		update_user_meta(
			$user_id,
			self::META_PENDING,
			array(
				'at'     => isset( $state['pending_at'] ) ? (int) $state['pending_at'] : time(),
				'before' => ! empty( $state['pending_before'] ),
			)
		);
	}

	/**
	 * Keep the last course status the sync saw on an account, across the statuses that name none.
	 *
	 * A course is a status the report names that is neither one of the two states on no track
	 * (`WPCPM_Program::states()`: Paused and Pending graduation) nor a past one (a graduate's, a
	 * leaver's), written as the base spells it whether or not a track on this site holds it yet: a
	 * student moved onto a track the site does not run is no longer on the one before, and keeping
	 * the old one would name it again the day they finish. `WPCPM_Program::course_status()` asks
	 * `is_track()` when it reads the key, so a status no track holds names no course until one does.
	 *
	 * Written whenever the report names a course and left alone while it names none, so the key is
	 * always the course the student is on or was last on. A student on a course again has it written
	 * in place of the old one, which is the only way the key changes once written.
	 *
	 * An account the key was never written on, on the first run after this shipped, keeps the course
	 * its replaced row named, by the same rule, so a student whose status moved on between the update
	 * and that run keeps their course as well.
	 *
	 * @param int    $user_id  The student's account.
	 * @param string $status   The report's status, as this run read it.
	 * @param bool   $is_past  Whether this run reads that status as past.
	 * @param mixed  $replaced The program row this run replaced, or '' for an account that had none.
	 */
	private static function remember_course( $user_id, $status, $is_past, $replaced ) {
		$status = trim( (string) $status );

		if ( self::is_course( $status, $is_past ) ) {
			update_user_meta( $user_id, self::META_COURSE, $status );

			return;
		}

		if ( metadata_exists( 'user', $user_id, self::META_COURSE ) ) {
			return;
		}

		$last = ( is_array( $replaced ) && isset( $replaced['program'] ) && is_scalar( $replaced['program'] ) ) ? trim( (string) $replaced['program'] ) : '';

		if ( self::is_course( $last, is_array( $replaced ) && ! empty( $replaced['is_past'] ) ) ) {
			update_user_meta( $user_id, self::META_COURSE, $last );
		}
	}

	/**
	 * Whether a report status names a course the student is on: not empty, not one of the two
	 * states on no track, and not past.
	 *
	 * @param string $status  The status, trimmed.
	 * @param bool   $is_past Whether the run reads it as past.
	 * @return bool
	 */
	private static function is_course( $status, $is_past ) {
		return '' !== $status && ! $is_past && ! isset( WPCPM_Program::states()[ $status ] );
	}

	/**
	 * Put one pending student on the list the Feedback table is read for at the end of the run.
	 *
	 * The address is the report row's, or the account's own where the row has none, which is the
	 * order `WPCPM_Student_Feedback::record_for()` asks them in. The row the surveys already trust
	 * travels with it (`WPCPM_Student_Feedback::trusted_record()`), so the course is read off the row
	 * the student's own answers are on. A student with no address at all can never be matched, so
	 * they are not listed, and cost no request.
	 *
	 * @param array  $state       Sync state, by reference.
	 * @param int    $user_id     The student's account.
	 * @param array  $student     The report row this run read.
	 * @param string $institution The Institutions record ID the run places them at, or ''.
	 */
	private static function queue_course_seed( array &$state, $user_id, array $student, $institution ) {
		$email = trim( (string) $student['email'] );

		if ( '' === $email ) {
			$user  = get_user_by( 'id', (int) $user_id );
			$email = $user instanceof WP_User ? trim( (string) $user->user_email ) : '';
		}

		if ( '' === $email ) {
			return;
		}

		$institution = WPCPM_Mentors_Sync::is_record_id( $institution ) ? (string) $institution : '';

		$state['course_seed'][ (int) $user_id ] = array(
			'email'       => $email,
			'institution' => $institution,
			'record'      => class_exists( 'WPCPM_Student_Feedback' ) ? WPCPM_Student_Feedback::trusted_record( (int) $user_id, $institution ) : '',
		);
	}

	/**
	 * Seed the course of the pending students the site knows none for, from their Feedback rows.
	 *
	 * For the students who were already waiting to graduate before the site remembered a track: their
	 * report says Pending graduation, and nothing on the site says what they took. Their Feedback row's
	 * `Course` does, the column that row is filed under, so it is read once for each of them, a batch
	 * of addresses to a request, matched the way the surveys match a student to their row.
	 *
	 * **Every student asked is answered**, so nobody is asked twice: the row's Course as it reads it,
	 * including a choice no track on this site holds, which `WPCPM_Program::course_status()` names
	 * only once a track holds it, and an empty value where the row names none or there is no row.
	 * The key is then present, and only a student it was never written for is asked at all, so once
	 * everyone waiting has been answered the seed costs nothing. A course is never seeded over one
	 * the sync saw for itself.
	 *
	 * **A refused read is noted and forgotten, never the run's to stop on.** The course is what a card
	 * names beside a status; a run that stopped here would leave every card and the roster unwritten.
	 * The students it did not reach keep no key, and the next run asks again.
	 *
	 * @param array               $state    Sync state, by reference.
	 * @param array               $settings Plugin settings.
	 * @param WPCPM_Airtable|null $airtable Client.
	 */
	private static function seed_courses( array &$state, array $settings, $airtable ) {
		$wanted = ( isset( $state['course_seed'] ) && is_array( $state['course_seed'] ) ) ? $state['course_seed'] : array();

		unset( $state['course_seed'] );

		// Guarded, so the sync still runs where the surveys are not loaded.
		if ( empty( $wanted ) || ! $airtable instanceof WPCPM_Airtable || empty( $settings['feedback_table'] ) || ! class_exists( 'WPCPM_Student_Feedback' ) ) {
			return;
		}

		$batches = array_slice( array_chunk( $wanted, self::COURSE_SEED_BATCH, true ), 0, self::COURSE_SEED_BATCHES );

		foreach ( $batches as $batch ) {
			$courses = WPCPM_Student_Feedback::courses( $batch, $airtable, (string) $settings['feedback_table'] );

			if ( is_wp_error( $courses ) ) {
				$state['notices'][] = sprintf(
					/* translators: 1: number of students, 2: the error message Airtable, or the HTTP client, returned. */
					_n(
						'The course of %1$s student waiting to graduate could not be read from the Feedback table (%2$s). The next run asks again.',
						'The course of %1$s students waiting to graduate could not be read from the Feedback table (%2$s). The next run asks again.',
						count( $batch ),
						'wpcredits-program-manager'
					),
					number_format_i18n( count( $batch ) ),
					$courses->get_error_message()
				);

				return;
			}

			foreach ( $courses as $user_id => $course ) {
				// Kept as the row spells it: the Course column spells each track as the report's
				// Status does, so the program map, asked when the key is read, is the whole mapping.
				update_user_meta( (int) $user_id, self::META_COURSE, trim( (string) $course ) );
			}
		}
	}

	/**
	 * Every report record the run fetched, by record ID, with the address it was fetched under.
	 *
	 * Built once per tick, for `may_follow()`: whether an account's stamped record is still
	 * among the tracked records at all, and under which address, is what decides whether
	 * another row may take the account over.
	 *
	 * @param array $state Sync state.
	 * @return array<string, string> Record ID to email key.
	 */
	private static function reports_by_record( array $state ) {
		$fetched = array();

		foreach ( (array) $state['students'] as $student ) {
			if ( ! empty( $student['record_id'] ) ) {
				$fetched[ (string) $student['record_id'] ] = isset( $student['email_key'] ) ? (string) $student['email_key'] : '';
			}
		}

		return $fetched;
	}

	/**
	 * Which report row governs each address the run fetched more than one row for.
	 *
	 * @param array $state Sync state, by reference, for the notices `choose_report()` writes.
	 * @return array<string, string> Email key to the governing record ID; an address with one row is absent.
	 */
	private static function governing_reports( array &$state ) {
		$by_address = array();

		foreach ( (array) $state['students'] as $student ) {
			$key = isset( $student['email_key'] ) ? (string) $student['email_key'] : '';

			if ( '' === $key || empty( $student['record_id'] ) ) {
				continue;
			}

			$by_address[ $key ][] = $student;
		}

		$governing = array();

		foreach ( $by_address as $key => $rows ) {
			if ( count( $rows ) > 1 ) {
				$governing[ $key ] = self::choose_report( $rows, $state );
			}
		}

		return $governing;
	}

	/**
	 * The report row an address's account follows, when the run fetched more than one.
	 *
	 * Twenty-three students today have two Students Reports rows for one address: a
	 * re-enrollment whose first row now says Dropped out, a pair an automation created twice.
	 * Until this the account went to whichever row Airtable returned first and every other
	 * row for the address was a conflict on every run, so a re-enrolled student stayed bound
	 * to last term's row - inactive, with no mentor and no Student role - while the active
	 * row was reported as a conflict, and a fresh pair got a mentor or not depending on the
	 * order the page came back in. The choice is made here, once per run and per address:
	 *
	 * 1. The row the account is already stamped with, when it is one of these and still
	 *    active, or when none of them is. An account does not move between two live rows
	 *    because one was created a minute after the other.
	 * 2. Otherwise the most recently created active row, by Airtable's `createdTime`, the
	 *    one date every row carries (the base has no last-modified column the sync reads).
	 *    When nothing is active, the most recently created row of all, which only decides
	 *    which past row a graduate's account keeps. Two rows created in the same millisecond
	 *    are ordered by record ID, so nothing here depends on arrival order.
	 *
	 * The choice is logged once per run: a manager reading the run report should be able to
	 * see which record a student's account is following and why, and the second row is a
	 * data fault somebody may want to mark Duplicated.
	 *
	 * @param array $rows  The fetched report rows for one address, in arrival order, at least two.
	 * @param array $state Sync state, by reference: the choice is appended to `notices`.
	 * @return string The record ID of the governing row.
	 */
	private static function choose_report( array $rows, array &$state ) {
		$account = null;

		foreach ( $rows as $row ) {
			$account = self::find_by_record_id( $row['record_id'] );

			if ( $account instanceof WP_User ) {
				break;
			}
		}

		$email = sanitize_email( $rows[0]['email'] );

		if ( ! $account instanceof WP_User && is_email( $email ) ) {
			$found   = get_user_by( 'email', $email );
			$account = ( $found instanceof WP_User ) ? $found : null;
		}

		$stamped = ( $account instanceof WP_User ) ? (string) get_user_meta( $account->ID, self::META_RECORD_ID, true ) : '';
		$by_id   = array();
		$active  = array();

		foreach ( $rows as $row ) {
			$by_id[ (string) $row['record_id'] ] = $row;

			if ( empty( $row['is_past'] ) ) {
				$active[ (string) $row['record_id'] ] = $row;
			}
		}

		if ( isset( $by_id[ $stamped ] ) && ( isset( $active[ $stamped ] ) || empty( $active ) ) ) {
			$chosen = $stamped;
			$why    = __( 'the record the account was already linked to', 'wpcredits-program-manager' );
		} elseif ( ! empty( $active ) ) {
			$chosen = self::newest( $active );
			$why    = __( 'the most recently created one with a current status', 'wpcredits-program-manager' );
		} else {
			$chosen = self::newest( $by_id );
			$why    = __( 'the most recently created one', 'wpcredits-program-manager' );
		}

		$state['notices'][] = sprintf(
			/* translators: 1: student name, 2: number of report records, 3: Airtable record ID, 4: why that record was chosen. */
			__( '%1$s has %2$d report records with the same address. The account follows %3$s, %4$s; the others were left as they are.', 'wpcredits-program-manager' ),
			$by_id[ $chosen ]['name'] ? $by_id[ $chosen ]['name'] : $chosen,
			count( $rows ),
			$chosen,
			$why
		);

		return $chosen;
	}

	/**
	 * The record ID of the most recently created row; by record ID when the times tie.
	 *
	 * `createdTime` is ISO 8601 in UTC with a fixed width, so the strings order as the
	 * moments do. A row without one (a run already in flight when this shipped) sorts first.
	 *
	 * @param array $rows Report rows keyed by record ID.
	 * @return string
	 */
	private static function newest( array $rows ) {
		$chosen  = '';
		$created = '';

		foreach ( $rows as $record_id => $row ) {
			$when = isset( $row['created'] ) ? (string) $row['created'] : '';
			$cmp  = strcmp( $when, $created );

			if ( '' === $chosen || $cmp > 0 || ( 0 === $cmp && strcmp( (string) $record_id, $chosen ) > 0 ) ) {
				$chosen  = (string) $record_id;
				$created = $when;
			}
		}

		return $chosen;
	}

	/**
	 * Whether this report row is the one its address's account follows.
	 *
	 * True for every row of an address the run fetched once; for the rest, the answer
	 * `governing_reports()` settled for the run, the same whichever row Airtable returned first.
	 *
	 * @param array $student The reports row.
	 * @param array $state   Sync state.
	 * @return bool
	 */
	private static function governs( array $student, array $state ) {
		$key = isset( $student['email_key'] ) ? (string) $student['email_key'] : '';

		if ( '' === $key || ! isset( $state['governing'][ $key ] ) ) {
			return true;
		}

		return $state['governing'][ $key ] === (string) $student['record_id'];
	}

	/**
	 * Whether an account stamped with another report record may follow this one.
	 *
	 * It may when the stamped record is not among the records this run fetched at all - it
	 * was deleted, marked Duplicated or moved to a status the settings do not track, and an
	 * account bound to it was a conflict on every run and inactive by the end of each - and
	 * when the stamped record is another fetched record with this row's address, because this
	 * row is then the one `governing_reports()` chose for the address (a row it did not choose
	 * never gets this far). A stamped record fetched under another address is one account
	 * claimed by two people's rows, or by one person's under two addresses, and nobody here
	 * can say which; that stays the conflict it always was.
	 *
	 * @param string $claimed The record ID the account is stamped with.
	 * @param array  $student The reports row asking.
	 * @param array  $fetched Every fetched record ID, with its email key.
	 * @return bool
	 */
	private static function may_follow( $claimed, array $student, array $fetched ) {
		if ( ! isset( $fetched[ $claimed ] ) ) {
			return true;
		}

		$key = isset( $student['email_key'] ) ? (string) $student['email_key'] : '';

		return '' !== $key && $fetched[ $claimed ] === $key;
	}

	/**
	 * The Students rows' record IDs by email key, built once per tick.
	 *
	 * @param array $state Sync state.
	 * @return array<string, string[]>
	 */
	private static function rows_by_email( array $state ) {
		$by_email = array();
		$rows     = isset( $state['rows'] ) && is_array( $state['rows'] ) ? $state['rows'] : array();

		foreach ( $rows as $record_id => $row ) {
			$key = isset( $row['email_key'] ) ? (string) $row['email_key'] : '';

			if ( '' === $key ) {
				continue;
			}

			$by_email[ $key ][] = (string) $record_id;
		}

		return $by_email;
	}

	/**
	 * Which institution a report's student belongs to, and on whose word.
	 *
	 * The Students table is the authority (design decision 2), reached by email because
	 * `Students.Students Reports` is empty on every row of both tables. Exactly one row, or
	 * several that agree on the institution, is the Students side's answer. No row at all is
	 * the seven reports-only accounts the first spec dropped from the fence while their
	 * mentors still saw them: the reports-side link stands in, marked `reports` so the
	 * dashboard can say a program manager needs to complete the record. Several rows that
	 * disagree are one address filed under two schools; nobody here can say which, so the
	 * stamp goes and the conflict is counted, and neither row is given the account or the
	 * report, because a disputed identity on both rosters is worse than on neither. One Students
	 * row naming one school and the address's report row naming another is the same dispute, and
	 * answered the same way: no stamp, the conflict counted and named, and nothing lent from the
	 * report row to the Students row; so is the same report row beside several Students rows that
	 * agree with each other on a school of their own. The rows are noted in `split_rows` for the
	 * reconciliation card. A report row that names no school, or a Students row that names none
	 * (below), is no dispute.
	 *
	 * A Students row that exists and names no institution is not the same case, and must not
	 * be read as one: the authority answered, and its answer is blank. The stamp is deleted
	 * rather than written empty (design decision 1) and the source stays `students`, because
	 * the stamp is the fence key, and opening the fence for an institution the Students table
	 * does not name is the failure decision 1 exists to prevent. The row is still joined to
	 * its report and its account, and is counted once, as an institution-less row on the
	 * reconciliation card and on the manager's `wpcpm_roster_unlinked` list.
	 *
	 * @param array $state    Sync state, by reference: `reports` is appended on the matched rows.
	 * @param array $student  The reports row.
	 * @param array $by_email Students record IDs by email key.
	 * @return array{institution: string, source: string, rows: string[]}
	 */
	private static function join_students_rows( array &$state, array $student, array $by_email ) {
		$email_key    = isset( $student['email_key'] ) ? (string) $student['email_key'] : '';
		$matches      = ( '' !== $email_key && isset( $by_email[ $email_key ] ) ) ? $by_email[ $email_key ] : array();
		$from_reports = ( isset( $student['institution_id'] ) && WPCPM_Mentors_Sync::is_record_id( $student['institution_id'] ) ) ? (string) $student['institution_id'] : '';

		if ( empty( $matches ) ) {
			return array(
				'institution' => $from_reports,
				'source'      => 'reports',
				'rows'        => array(),
				'conflict'    => false,
			);
		}

		$institutions = array();

		foreach ( $matches as $record_id ) {
			$institutions[] = isset( $state['rows'][ $record_id ]['institution'] ) ? (string) $state['rows'][ $record_id ]['institution'] : '';
		}

		$institutions = array_values( array_unique( $institutions ) );

		if ( count( $institutions ) > 1 ) {
			$state['notices'][] = sprintf(
				/* translators: %s: student name. */
				__( 'No institution recorded for %s: duplicate email in the Students table, filed under more than one institution.', 'wpcredits-program-manager' ),
				$student['name'] ? $student['name'] : $student['record_id']
			);
			++$state['stats']['conflicts'];

			return array(
				'institution' => '',
				'source'      => '',
				'rows'        => array(),
				'conflict'    => true,
			);
		}

		// The Students rows of an address, agreeing on one school, and its report row naming another
		// are the same dispute: the stamp goes, the conflict is counted, and no row is lent anything.
		// The address is kept, once, for the reconciliation card's list of such addresses, and its rows
		// are kept off the card's list of mentored rows the join missed.
		if ( WPCPM_Mentors_Sync::is_record_id( $institutions[0] ) && '' !== $from_reports && $institutions[0] !== $from_reports ) {
			foreach ( $matches as $record_id ) {
				$state['split_rows'][ $record_id ] = true;
			}

			$first = isset( $state['rows'][ $matches[0] ] ) ? (array) $state['rows'][ $matches[0] ] : array();
			$named = isset( $first['name'] ) ? trim( (string) $first['name'] ) : '';

			if ( ! isset( $state['split'][ $email_key ] ) ) {
				$state['split'][ $email_key ] = array(
					'name'                => '' !== $named ? $named : trim( (string) $student['name'] ),
					'institution'         => $institutions[0],
					'status'              => isset( $first['status'] ) ? trim( (string) $first['status'] ) : '',
					'students_record'     => (string) $matches[0],
					'reports_record'      => (string) $student['record_id'],
					'reports_institution' => $from_reports,
				);
			}

			$state['notices'][] = sprintf(
				/* translators: %s: student name. */
				__( 'No institution recorded for %s: the Students table and the Students Reports table name different institutions for the same email.', 'wpcredits-program-manager' ),
				$student['name'] ? $student['name'] : $student['record_id']
			);
			++$state['stats']['conflicts'];

			return array(
				'institution' => '',
				'source'      => '',
				'rows'        => array(),
				'conflict'    => true,
			);
		}

		foreach ( $matches as $record_id ) {
			$reports = isset( $state['rows'][ $record_id ]['reports'] ) ? (array) $state['rows'][ $record_id ]['reports'] : array();

			if ( ! in_array( $student['record_id'], $reports, true ) ) {
				$reports[] = $student['record_id'];
			}

			$state['rows'][ $record_id ]['reports'] = $reports;

			// **The profile lives on the reports row, not on the Students row.** Measured on
			// the live base: at one partner university the Students table's `WP Profile`
			// column is empty for all fifteen of their students, while the Students Reports
			// row carries one for eleven of the same fifteen. The index was reading only the
			// Students column, so every institution's roster showed no WordPress.org profile at
			// all and read as though nobody in the program had one - which is the opposite of
			// true, the profile being the first step of onboarding.
			//
			// Filled only when the Students side gave nothing, so a school that does populate
			// its own column keeps what it wrote there. This is the point in the sync where the
			// two rows are already joined by address, so it costs no read.
			if ( '' === (string) $state['rows'][ $record_id ]['username'] && ! empty( $student['username'] ) ) {
				$state['rows'][ $record_id ]['username'] = (string) $student['username'];
			}

			// **Everything else this row can lend, in one list.** All of these are Students
			// Reports columns, and the roster used to read every one of them off the student's
			// WordPress account, which most students on a school's roster do not have. They
			// were found and fixed one at a time, over three reports from the same roster, so
			// they are a list now: a sixth column is a line here rather than a fourth round of
			// somebody noticing a blank cell.
			//
			// **Both sides are compared against '' rather than tested with `empty()`**, because
			// `empty( '0' )` is true and `hours` is the first column on this list whose real
			// value can be "0". A student who has logged nothing is not a student nobody has
			// logged for; lending on emptiness would file the first under the second and the
			// roster would print "Not recorded" for both. Each side is read through `isset()`
			// as well, so a run already in flight when this shipped - whose rows and whose
			// reports rows were built without an `hours` key - lends what it has instead of
			// warning on the key it does not.
			foreach ( array( 'team', 'website', 'hours' ) as $lend ) {
				$held = isset( $state['rows'][ $record_id ][ $lend ] ) ? (string) $state['rows'][ $record_id ][ $lend ] : '';
				$lent = isset( $student[ $lend ] ) ? (string) $student[ $lend ] : '';

				if ( '' === $held && '' !== $lent ) {
					$state['rows'][ $record_id ][ $lend ] = $lent;
				}
			}

			// The mentor's name, through the catalog the mentors phase built. That phase runs
			// before this one, so the map is complete by now; a mentor the run could not read
			// leaves the name empty, and the roster says a mentor is assigned without naming
			// them rather than inventing a reason there is none.
			$mentor_id = isset( $student['mentor_id'] ) ? (string) $student['mentor_id'] : '';

			if ( '' === (string) $state['rows'][ $record_id ]['mentor_name'] && '' !== $mentor_id ) {
				$mentor = isset( $state['mentors'][ $mentor_id ] ) ? $state['mentors'][ $mentor_id ] : array();

				if ( ! empty( $mentor['name'] ) ) {
					$state['rows'][ $record_id ]['mentor_name'] = (string) $mentor['name'];
				}
			}
		}

		// '' when the row names no institution, and `phase_provision()` deletes the stamp on
		// it: the Students side has spoken either way, so the source is its word either way.
		return array(
			'institution' => $institutions[0],
			'source'      => 'students',
			'rows'        => $matches,
			'conflict'    => false,
		);
	}

	/**
	 * Create or link the WordPress account for one student.
	 *
	 * **An account found by email is adopted only when it is nobody else's.** A record ID is
	 * the sync's own word about whose account it is; an address is only what somebody typed
	 * into a form, and since the institutions module the somebody is an institution choosing
	 * what to import (design spec 7.6). Assigning a mentor is routine manager work, so a
	 * mentor's or a colleague's address imported as a student would, on the next sync, turn
	 * that person's account into a student on that institution's roster.
	 *
	 * So an email match carrying another module's stamp or a role this program did not give
	 * it is a conflict rather than a match: counted, named, and left exactly as it was. Real
	 * students never reach that test, because their own stamp finds them first.
	 *
	 * **An account stamped with another report record is not, by itself, a conflict.** It was:
	 * the first row to claim an address kept the account for good, and a second row for the
	 * same person - the re-enrollment, the pair an automation made twice - was refused on every
	 * run while the account followed the stale row into inactivity. Now a row the address's
	 * account should follow (`governs()`) takes the account over when the stamped record has
	 * left the tracked set or is a same-address row that lost the choice (`may_follow()`), and
	 * the move is named once in the run report. The stamp, the program row and the mentor card
	 * are then rewritten from this row by `phase_provision()`, as for any account.
	 *
	 * @param array $student    Student row.
	 * @param array $state      Sync state, by reference.
	 * @param array $fetched    Every report record the run fetched, from `reports_by_record()`.
	 * @param bool  $may_create Whether a missing account may be created.
	 * @return int User ID, or 0.
	 */
	private static function provision_student( array $student, array &$state, array $fetched, $may_create = true ) {
		$email = sanitize_email( $student['email'] );

		// A second report row for an address whose account another fetched row governs was
		// joined to its Students rows before this call and is given nothing else: no
		// account, no stamp, and no conflict notice each run. Which row governs was settled
		// once for the run, so the answer is the same whichever row Airtable returned first.
		if ( ! self::governs( $student, $state ) ) {
			return 0;
		}

		// Identify by the record we stored, then by email. Never by login: student
		// logins are derived from an email address when there is no WordPress.org
		// profile, which is far too weak a signal to claim an existing account on.
		$user     = self::find_by_record_id( $student['record_id'] );
		$adopting = false;

		if ( ! $user && is_email( $email ) ) {
			$user = get_user_by( 'email', $email );

			// Which way the account was found is what decides how much it has to prove
			// below, so it is remembered here rather than guessed at afterwards.
			$adopting = ( $user instanceof WP_User );
		}

		if ( $user instanceof WP_User ) {
			$claimed = (string) get_user_meta( $user->ID, self::META_RECORD_ID, true );

			if ( '' !== $claimed && $claimed !== $student['record_id'] ) {
				if ( ! self::may_follow( $claimed, $student, $fetched ) ) {
					$state['notices'][] = sprintf(
						/* translators: 1: student name, 2: WordPress username. */
						__( 'Skipped %1$s: the account "%2$s" is already linked to a different student record.', 'wpcredits-program-manager' ),
						$student['name'] ? $student['name'] : $student['record_id'],
						$user->user_login
					);
					++$state['stats']['conflicts'];

					return 0;
				}

				$state['notices'][] = isset( $fetched[ $claimed ] )
					? sprintf(
						/* translators: 1: student name, 2: WordPress username, 3: Airtable record ID now followed, 4: Airtable record ID followed before. */
						__( '%1$s: the account "%2$s" now follows report record %3$s rather than %4$s, a record with the same address and a past status.', 'wpcredits-program-manager' ),
						$student['name'] ? $student['name'] : $student['record_id'],
						$user->user_login,
						$student['record_id'],
						$claimed
					)
					: sprintf(
						/* translators: 1: student name, 2: WordPress username, 3: Airtable record ID followed before, 4: Airtable record ID now followed. */
						__( '%1$s: the account "%2$s" was linked to report record %3$s, which is no longer among the tracked records, so it now follows %4$s.', 'wpcredits-program-manager' ),
						$student['name'] ? $student['name'] : $student['record_id'],
						$user->user_login,
						$claimed,
						$student['record_id']
					);
			}

			$block = $adopting ? self::adoption_block( $user ) : '';

			if ( '' !== $block ) {
				$state['notices'][] = sprintf(
					/* translators: 1: student name, 2: WordPress username, 3: what that account already is, such as "is a mentor's account". */
					__( 'Skipped %1$s: the address belongs to the account "%2$s", which %3$s. That is a conflict and not a match, so the account was left as it is.', 'wpcredits-program-manager' ),
					$student['name'] ? $student['name'] : $student['record_id'],
					$user->user_login,
					$block
				);
				++$state['stats']['conflicts'];

				return 0;
			}

			$was_linked = ( '' !== $claimed );

			// add_role(), and never on an administrator: the same rule the Mentors
			// sync follows, for the same reason. Only for a row that is not past: a graduate
			// keeps a role they hold (`revoke_departed()` leaves it), but one who had already lost
			// it is not given it back, since the rule is for new graduates only (the product
			// owner, 13 November 2026).
			if ( ! in_array( WPCPM_Roles::ROLE_ADMIN, (array) $user->roles, true )
				&& ! in_array( WPCPM_Roles::ROLE_STUDENT, (array) $user->roles, true )
				&& ! $student['is_past'] ) {
				$user->add_role( WPCPM_Roles::ROLE_STUDENT );
			}

			if ( $was_linked ) {
				++$state['stats']['updated'];
			} else {
				++$state['stats']['linked'];
			}

			return $user->ID;
		}

		if ( ! $may_create ) {
			return 0;
		}

		if ( ! is_email( $email ) ) {
			$state['notices'][] = sprintf(
				/* translators: %s: student name. */
				__( 'Skipped %s: Airtable has no valid email address, and WordPress cannot create an account without one.', 'wpcredits-program-manager' ),
				$student['name'] ? $student['name'] : $student['record_id']
			);
			++$state['stats']['skipped'];

			return 0;
		}

		$login   = self::unique_login( $student );
		$user_id = WPCPM_Roles::insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'display_name' => $student['name'] ? $student['name'] : $login,
				'nickname'     => $student['name'] ? $student['name'] : $login,
				'user_url'     => esc_url_raw( $student['profile'] ),
				'role'         => WPCPM_Roles::ROLE_STUDENT,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			$state['notices'][] = sprintf(
				/* translators: 1: WordPress username, 2: error message. */
				__( 'Could not create the account "%1$s": %2$s', 'wpcredits-program-manager' ),
				$login,
				$user_id->get_error_message()
			);
			++$state['stats']['skipped'];

			return 0;
		}

		++$state['stats']['created'];

		if ( WPCPM_Settings::get_value( 'send_welcome_email' ) ) {
			// Queued, not sent. A first sync creates around ninety accounts inside one
			// request, and ninety sends from there means a timeout or a host's hourly mail
			// limit somewhere in the middle with no way to know how far it got.
			WPCPM_Mail::queue_invite( $user_id );
			++$state['stats']['invited'];
		}

		return (int) $user_id;
	}

	/**
	 * The roles an account may already hold and still be adopted as a student's.
	 *
	 * Subscriber is the account a person made for themselves here and Student is the one
	 * this sync gives them; every other role on the site was granted to somebody by
	 * somebody, and that grant is the fact that makes the account not a student's to take.
	 * Subscriber is a literal because it is WordPress's own role rather than one of ours,
	 * which is how `WPCPM_Roles` writes it too.
	 */
	const ADOPTABLE_ROLES = array( WPCPM_Roles::ROLE_STUDENT, 'subscriber' );

	/**
	 * Why the account behind this address may not be adopted as this student's, or ''.
	 *
	 * **Only the email path asks.** An account found by its own student stamp is one this
	 * sync created and may carry anything at all; this is about an address, which is a value
	 * an institution types into an import form.
	 *
	 * The `_was` stamp counts for the same reason `WPCPM_Institutions_Sync::provision_block()`
	 * refuses a former member: a membership that has ended is still why that account exists,
	 * and the person is still a school's colleague rather than its student. The cost is that
	 * a genuine student who used to act for their institution is refused here every run until
	 * a program manager settles it by hand, which is the trade the spec asks for: a repeated
	 * line on the reconciliation card is cheaper than one silent wrong roster row.
	 *
	 * @param WP_User $user The account the address belongs to.
	 * @return string What the account already is, in the words the run report prints, or ''.
	 */
	public static function adoption_block( WP_User $user ) {
		foreach ( self::foreign_stamps() as $key => $what ) {
			if ( '' !== trim( (string) get_user_meta( $user->ID, $key, true ) ) ) {
				return $what;
			}
		}

		foreach ( (array) $user->roles as $role ) {
			if ( in_array( $role, self::ADOPTABLE_ROLES, true ) ) {
				continue;
			}

			return sprintf(
				/* translators: %s: a WordPress role slug, such as administrator. */
				__( 'holds the "%s" role', 'wpcredits-program-manager' ),
				$role
			);
		}

		return '';
	}

	/**
	 * The stamps other modules write on an account, and what each one says about it.
	 *
	 * The student stamp is not among them: `provision_student()` has already compared it,
	 * and an account carrying this student's own record is the one being refreshed.
	 *
	 * Named through the classes that write them rather than repeated as literals, so
	 * `bin/check-references.php` fails on a rename instead of this fence quietly reading a
	 * key nothing writes any more. The institutions module is asked for only when it is
	 * loaded: the plugin loader requires every module, so on a running site the answer is
	 * always yes, and the guard is for the CLI suites, which load one module at a time and
	 * would otherwise fatal on the constant rather than run their own subject.
	 *
	 * @return array<string, string> Meta key, and what an account carrying it already is.
	 */
	public static function foreign_stamps() {
		$stamps = array(
			WPCPM_Mentors_Sync::META_RECORD_ID => __( "is a mentor's account", 'wpcredits-program-manager' ),
		);

		if ( class_exists( 'WPCPM_Institution_Members' ) ) {
			$stamps[ WPCPM_Institution_Members::META_RECORD_ID ]     = __( 'acts for an institution', 'wpcredits-program-manager' );
			$stamps[ WPCPM_Institution_Members::META_RECORD_ID_WAS ] = __( 'acted for an institution before', 'wpcredits-program-manager' );
		}

		return $stamps;
	}

	/**
	 * A free username for a student.
	 *
	 * Their WordPress.org handle when they have one, since that is the name they
	 * already use in the project; otherwise the local part of their email. Only
	 * ~7 in 10 students have a profile recorded, so the fallback is the common case
	 * rather than an edge one.
	 *
	 * @param array $student Student row.
	 * @return string
	 */
	private static function unique_login( array $student ) {
		$base = $student['username'];

		if ( '' === $base ) {
			$base = strtolower( (string) strstr( $student['email'], '@', true ) );
			$base = preg_replace( '/[^a-z0-9._\-]/', '', $base );
		}

		$base = sanitize_user( $base, true );

		if ( '' === $base ) {
			$base = 'student';
		}

		$login = $base;
		$n     = 1;

		while ( username_exists( $login ) ) {
			++$n;
			$login = $base . $n;
		}

		return $login;
	}

	/**
	 * How many current students a run read, as the count check counts them: every record read that
	 * is not past, which is what `revoke_departed()` keeps.
	 *
	 * @param array $students The run's students.
	 * @return int
	 */
	private static function current_read( array $students ) {
		$read = 0;

		foreach ( $students as $student ) {
			if ( ! empty( $student['record_id'] ) && empty( $student['is_past'] ) ) {
				++$read;
			}
		}

		return $read;
	}

	/**
	 * Take the Student role away from anyone no longer in the synced set.
	 *
	 * The account is kept - it is a person, not plugin state - but their access to
	 * Student-level content is not.
	 *
	 * @param array $state    Sync state, by reference.
	 * @param array $settings Plugin settings.
	 */
	private static function revoke_departed( array &$state, array $settings ) {
		$known     = array();
		$synced    = array();
		$graduates = array();

		foreach ( (array) $state['students'] as $student ) {
			if ( empty( $student['record_id'] ) ) {
				continue;
			}

			// Everyone this run read, finished or not: a graduate keeps their institution
			// stamp, because their school's semester report is about them. Only a record
			// the run did not see at all has left.
			$synced[] = $student['record_id'];

			if ( empty( $student['is_past'] ) ) {
				$known[] = $student['record_id'];
				continue;
			}

			// A run that read its rows before this release and finishes after it holds rows with no
			// `is_graduate`: the answer is worked out from the status the row does hold, or that one
			// run would take the role from every graduate, and no later run gives a role back.
			$graduate = array_key_exists( 'is_graduate', $student )
				? ! empty( $student['is_graduate'] )
				: WPCPM_Program::is_graduation( isset( $student['program'] ) ? (string) $student['program'] : '' );

			if ( $graduate ) {
				$graduates[] = $student['record_id'];
			}
		}

		$linked = get_users(
			array(
				'number'     => -1,
				'fields'     => 'ID',
				'meta_query' => array(
					array(
						'key'     => self::META_RECORD_ID,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		foreach ( $linked as $row ) {
			// An `'ID'` query answers `stdClass` rows on this program's site, and cast straight to an
			// int each became 1, with a warning, so nobody who had left was ever found (the deep
			// check of 1.109.1, SURFACES-3).
			$user_id = WPCPM_Roles::id_of( $row );

			if ( $user_id <= 0 ) {
				continue;
			}

			$record = (string) get_user_meta( $user_id, self::META_RECORD_ID, true );

			if ( '' === $record || in_array( $record, $known, true ) ) {
				continue;
			}

			// An account changed on the site after the move, stamped by the way back, is kept whole until its stamp is
			// cleared: its active flag, its institution stamp and its role stay, and one notice names it.
			if ( self::kept_on_way_back( $user_id, $state ) ) {
				continue;
			}

			// An identity that outlives the link is a fence that fails open (design decision
			// 1), so this goes whatever `student_on_inactive` says about the role.
			if ( ! in_array( $record, $synced, true ) ) {
				delete_user_meta( $user_id, self::META_INSTITUTION );
			}

			update_user_meta( $user_id, self::META_ACTIVE, 0 );

			// A graduate keeps the Student role, and so the Student Report Card, whatever the
			// setting says: it is inactive, not departed.
			if ( 'revoke' !== $settings['student_on_inactive'] || in_array( $record, $graduates, true ) ) {
				continue;
			}

			$user = new WP_User( $user_id );

			if ( in_array( WPCPM_Roles::ROLE_ADMIN, (array) $user->roles, true )
				|| ! in_array( WPCPM_Roles::ROLE_STUDENT, (array) $user->roles, true ) ) {
				continue;
			}

			$user->remove_role( WPCPM_Roles::ROLE_STUDENT );

			if ( empty( $user->roles ) ) {
				$user->set_role( 'subscriber' );
			}

			++$state['stats']['revoked'];
		}
	}

	/**
	 * Whether the way back stamped an account as changed on the site after the move (`WPCPM_People_Switch::META_KEPT`):
	 * then this run leaves it whole, and says so in one notice, by its login. No count is added to the report. When
	 * the switch's class is not loaded, no account is kept.
	 *
	 * @param int   $user_id The account.
	 * @param array $state   Sync state, by reference: its notices.
	 * @return bool
	 */
	private static function kept_on_way_back( $user_id, array &$state ) {
		if ( ! class_exists( 'WPCPM_People_Switch' ) || '' === (string) get_user_meta( $user_id, WPCPM_People_Switch::META_KEPT, true ) ) {
			return false;
		}

		$user = new WP_User( $user_id );

		$state['notices'][] = sprintf(
			/* translators: %s: the account's login. */
			__( '"%s" kept: changed on the site after the move.', 'wpcredits-program-manager' ),
			'' !== (string) $user->user_login ? (string) $user->user_login : (string) $user_id
		);

		return true;
	}

	/**
	 * The account behind an Airtable student record, if there is one.
	 *
	 * Public because the mentor's page needs it: a mentee row carries the record ID, and
	 * offering to open that student's report form means resolving it to an account first.
	 *
	 * A door to the one reader (`WPCPM_People::user_for_key()`) when it is loaded; the copy reader
	 * `record_copy_user()` otherwise, for the suites that load this file on its own.
	 *
	 * @param string $record_id Airtable record ID.
	 * @return WP_User|null
	 */
	public static function user_for_record( $record_id ) {
		return class_exists( 'WPCPM_People' ) ? WPCPM_People::user_for_key( $record_id ) : self::record_copy_user( $record_id );
	}

	/**
	 * The account behind an Airtable student record, as the copies hold it: the account whose record ID meta
	 * equals the ID given, trimmed. `user_for_record()`'s body as it was before the door, unchanged, so
	 * `WPCPM_People`'s copies branch never calls a door.
	 *
	 * @param string $record_id Airtable record ID.
	 * @return WP_User|null
	 */
	public static function record_copy_user( $record_id ) {
		$record_id = is_string( $record_id ) ? trim( $record_id ) : '';

		return '' === $record_id ? null : self::find_by_record_id( $record_id );
	}

	/**
	 * The account already linked to a student record.
	 *
	 * @param string $record_id Airtable record ID.
	 * @return WP_User|null
	 */
	private static function find_by_record_id( $record_id ) {
		$users = get_users(
			array(
				'meta_key'   => self::META_RECORD_ID,
				'meta_value' => $record_id,
				'number'     => 1,
			)
		);

		return ! empty( $users[0] ) ? $users[0] : null;
	}

	/**
	 * End the run: its outputs written, unless the end of provision wrote them already (`people_shadow` on,
	 * `$state['outputs']`), then the working state cleared.
	 *
	 * @param array $state Final state.
	 */
	private static function finish( array $state ) {
		// A run the freeze or the site mode ended at its outputs has nothing left to clear.
		if ( empty( $state['outputs'] ) && ! self::write_outputs( $state ) ) {
			return;
		}

		delete_option( self::OPT_STATE );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	/**
	 * Write what a run leaves for everyone else to read: the run summary, the roster index and its
	 * reconciliation, the cleared last error, the first pending run's moment and the last-run time.
	 * Once per run, whichever reaches it first: the end of provision with `people_shadow` on, else
	 * `finish()`. `$state['outputs']` marks that it ran, and is all it changes on the state: the rest
	 * is read from a copy, so a run resumed before its state was stored writes them again from the
	 * same state.
	 * The summary's end and the last-run time are the moment the outputs were marked due
	 * (`outputs_at`) where the end of provision marked one, else the clock read at each write, as
	 * they always were.
	 *
	 * **Why the mark is stored a slice before the writes** (`phase_provision()`): a run that dies
	 * between the mark and the writes, or in the middle of them, is resumed with the mark and no
	 * `outputs`, so it writes them once more, whole, with the mark's moment and from the state as
	 * stored, which gives every output the value it had, unless the site changed it in between (the
	 * roster index keeps the rows touched since the read, the reconciliation reads the test
	 * institutions, and the first pending run's moment is written only while it is absent); and it
	 * never runs the guard, the course seed, the debts or the revoke a second time to reach them.
	 *
	 * **While the record is frozen, or once the site keeps it, they are not written**: a run that reaches them then
	 * started past the check at the top of its entries, and it ends itself here as a cancel ends it.
	 *
	 * @param array $state Sync state, by reference.
	 * @return bool False when the record is frozen or the site keeps it, and the run was ended with nothing written.
	 */
	private static function write_outputs( array &$state ) {
		if ( self::site_mode() || self::frozen_fresh() ) {
			self::cancel();

			return false;
		}

		self::write_outputs_of( $state, ! empty( $state['outputs_at'] ) ? (int) $state['outputs_at'] : null );

		$state['outputs'] = true;

		return true;
	}

	/**
	 * The writes of `write_outputs()`, as `finish()` made them before they moved.
	 *
	 * @param array    $state A copy of the state.
	 * @param int|null $now   The moment the summary ends and the run was last run; null reads the clock at each.
	 */
	private static function write_outputs_of( array $state, $now ) {
		$reconciliation = ( isset( $state['rows'] ) && is_array( $state['rows'] ) ) ? self::reconciliation( $state ) : null;

		// First in the list, not last: the report keeps a hundred notices and this one is the
		// summary a manager reads before any of them.
		if ( null !== $reconciliation && ! empty( $reconciliation['mentored_without_reports'] ) ) {
			$missed = count( $reconciliation['mentored_without_reports'] );

			if ( ! isset( $state['notices'] ) || ! is_array( $state['notices'] ) ) {
				$state['notices'] = array();
			}

			array_unshift(
				$state['notices'],
				sprintf(
					/* translators: %s: number of students. */
					_n(
						'%s student has a mentor but no report record under their address. The Reconciliation card on the Institutions screen\'s Sync and storage tab names the row and the address to fix.',
						'%s students have a mentor but no report record under their address. The Reconciliation card on the Institutions screen\'s Sync and storage tab names each row and the address to fix.',
						$missed,
						'wpcredits-program-manager'
					),
					number_format_i18n( $missed )
				)
			);
		}

		update_option(
			self::OPT_REPORT,
			array(
				'stats'    => isset( $state['stats'] ) ? $state['stats'] : self::empty_stats(),
				'notices'  => isset( $state['notices'] ) ? array_slice( (array) $state['notices'], 0, 100 ) : array(),
				'started'  => isset( $state['started'] ) ? (int) $state['started'] : 0,
				'finished' => null === $now ? time() : $now,
			),
			false
		);

		// The roster index, from the rows the Students-table pass built. Only here, so a
		// run that fails part-way leaves last run's options in place. A state with no
		// `rows` key at all is a run that started under the previous version and finished
		// under this one; it leaves the index alone rather than writing an empty one.
		if ( null !== $reconciliation ) {
			self::write_roster( $state, $reconciliation );
		}

		// A run that got here got past whatever `run_tick()` recorded and waited out on the
		// way: the notice in the report says a read was refused, and "last error" is for a
		// run that stopped. Left in place, the screen would show a half-minute 429 from the
		// middle of a run as the state of a sync that finished.
		delete_option( self::OPT_ERROR );

		// The first run that stamped the students waiting to graduate from its first slice, finished: from now on a
		// student found pending is a first sight (`META_PENDING`).
		if ( isset( $state['pending_at'] ) && 0 === (int) ( isset( $state['pending_cursor'] ) ? $state['pending_cursor'] : -1 ) && false === get_option( self::OPT_PENDING_FROM, false ) ) {
			update_option( self::OPT_PENDING_FROM, (int) $state['pending_at'], false );
		}

		update_option( self::OPT_LAST, null === $now ? time() : $now, false );
	}

	/**
	 * Group the rows by institution and write the index, the counts and the reconciliation.
	 *
	 * The counts come from `WPCPM_Cohort::participation()` per institution per cohort key,
	 * the same function the comparison strip and the semester report read, so the three
	 * can only disagree about when the table was read, and each prints that.
	 *
	 * @param array $state          Final state.
	 * @param array $reconciliation What `reconciliation()` read off it, computed once in `finish()`.
	 */
	private static function write_roster( array $state, array $reconciliation ) {
		$by_institution = array();
		$unlinked       = array();

		foreach ( $state['rows'] as $record_id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$institution = isset( $row['institution'] ) ? (string) $row['institution'] : '';

			if ( WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
				$by_institution[ $institution ][ $record_id ] = $row;
			} else {
				$unlinked[ $record_id ] = $row;
			}
		}

		$counts = array();

		foreach ( $by_institution as $institution => $rows ) {
			$keys = array();

			foreach ( $rows as $row ) {
				$keys[ WPCPM_Cohort::key( isset( $row['start'] ) ? $row['start'] : '' ) ] = true;
			}

			$keys = array_keys( $keys );
			usort( $keys, array( 'WPCPM_Cohort', 'compare' ) );

			$counts[ $institution ] = array();

			foreach ( $keys as $key ) {
				$counts[ $institution ][ $key ] = WPCPM_Cohort::participation( $rows, $key );
			}
		}

		WPCPM_Roster_Index::write_all(
			$by_institution,
			$unlinked,
			$counts,
			$reconciliation,
			isset( $state['started'] ) ? (int) $state['started'] : time()
		);
	}

	/**
	 * The manager's reconciliation card, counted once from what both passes read.
	 *
	 * Every number is a row a program manager may need to touch, counted rather than
	 * listed: the card says "31 Students rows have no report", and the grid is where the
	 * rows are. Reports rows are the ones the run fetched, which is the tracked statuses
	 * only, so a disagreement with a status the sync never asks for cannot be seen here.
	 *
	 * **The status disagreements are kept as a list as well as a count**, as the mentored
	 * students the address join missed are (`mentored_without_reports()`), because a number
	 * does not say which student a mentor saw wrongly. Each entry keeps the Students row's
	 * name, the two statuses and the two records the card links to, and whether the student's
	 * institution is a test one (`test`, which the count leaves out), and nothing else of the
	 * student; the list stops at `DISAGREEMENT_ROWS_MAX`, by name, and the count stays whole.
	 *
	 * @param array $state Final state.
	 * @return array{students_without_reports: array, reports_without_students: array, status_disagreements: int, status_disagreement_rows: array, duplicate_emails: array, no_institution: int, no_start_date: array, mentored_without_reports: array, split_addresses: array}
	 */
	private static function reconciliation( array $state ) {
		$rows     = $state['rows'];
		$reports  = isset( $state['students'] ) ? (array) $state['students'] : array();
		$by_email = self::rows_by_email( $state );
		// Read once: a Students row of a test institution is tallied in none of the numbers below
		// and is still listed (`status_disagreement_rows`, `mentored_without_reports`).
		$tests = array_fill_keys( WPCPM_Test_Institutions::test_ids(), true );

		$out = array(
			'students_without_reports' => array(),
			'reports_without_students' => array(),
			'status_disagreements'     => 0,
			'status_disagreement_rows' => array(),
			'duplicate_emails'         => array(),
			'no_institution'           => 0,
			'no_start_date'            => array(),
			'mentored_without_reports' => self::mentored_without_reports( $state ),
			'split_addresses'          => self::split_addresses( $state ),
		);

		$report_emails = array();

		foreach ( $reports as $report ) {
			$key = isset( $report['email_key'] ) ? (string) $report['email_key'] : '';

			if ( '' !== $key ) {
				$report_emails[ $key ] = true;
			}
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			if ( isset( $row['institution'] ) && is_string( $row['institution'] ) && isset( $tests[ trim( $row['institution'] ) ] ) ) {
				continue;
			}

			$status = isset( $row['status'] ) ? (string) $row['status'] : '';
			$key    = isset( $row['email_key'] ) ? (string) $row['email_key'] : '';

			// A row with no address has no report either: email is the only join.
			if ( '' === $key || ! isset( $report_emails[ $key ] ) ) {
				self::tally( $out['students_without_reports'], $status );
			}

			if ( ! WPCPM_Mentors_Sync::is_record_id( isset( $row['institution'] ) ? $row['institution'] : '' ) ) {
				++$out['no_institution'];
			}

			if ( '' === trim( (string) ( isset( $row['start'] ) ? $row['start'] : '' ) ) ) {
				self::tally( $out['no_start_date'], $status );
			}
		}

		foreach ( $reports as $report ) {
			$key    = isset( $report['email_key'] ) ? (string) $report['email_key'] : '';
			$status = isset( $report['program'] ) ? trim( (string) $report['program'] ) : '';

			if ( '' === $key || ! isset( $by_email[ $key ] ) ) {
				// A test institution's report row with no Students row is left out of the tally too.
				if ( ! ( isset( $report['institution_id'] ) && is_string( $report['institution_id'] ) && isset( $tests[ trim( $report['institution_id'] ) ] ) ) ) {
					self::tally( $out['reports_without_students'], $status );
				}

				continue;
			}

			// One disagreement per report row, however many Students rows share its address. The real
			// rows are read first, so a test row on the same address neither hides a real row's
			// disagreement nor counts for one; a test row's own is listed and tallied in nothing.
			// A stable partition: the real rows in their order, then the test rows in theirs.
			$ordered   = array();
			$test_rows = array();

			foreach ( $by_email[ $key ] as $candidate ) {
				if ( isset( $rows[ $candidate ]['institution'] ) && is_string( $rows[ $candidate ]['institution'] ) && isset( $tests[ trim( $rows[ $candidate ]['institution'] ) ] ) ) {
					$test_rows[] = $candidate;
				} else {
					$ordered[] = $candidate;
				}
			}

			$ordered = array_merge( $ordered, $test_rows );

			foreach ( $ordered as $record_id ) {
				$theirs = isset( $rows[ $record_id ]['status'] ) ? trim( (string) $rows[ $record_id ]['status'] ) : '';

				if ( $theirs !== $status ) {
					$theirs_institution = isset( $rows[ $record_id ]['institution'] ) && is_string( $rows[ $record_id ]['institution'] ) ? trim( $rows[ $record_id ]['institution'] ) : '';

					if ( ! isset( $tests[ $theirs_institution ] ) ) {
						++$out['status_disagreements'];
					}

					// The Students row's name, the report's where that row has none.
					$mine = isset( $rows[ $record_id ]['name'] ) ? trim( (string) $rows[ $record_id ]['name'] ) : '';
					$name = '' !== $mine ? $mine : ( isset( $report['name'] ) ? trim( (string) $report['name'] ) : '' );

					$out['status_disagreement_rows'][] = array(
						'name'            => $name,
						'test'            => isset( $tests[ $theirs_institution ] ),
						'students_record' => (string) $record_id,
						'reports_record'  => isset( $report['record_id'] ) ? (string) $report['record_id'] : '',
						'students_status' => $theirs,
						'reports_status'  => $status,
					);

					break;
				}
			}
		}

		usort( $out['status_disagreement_rows'], array( __CLASS__, 'compare_disagreements' ) );

		$out['status_disagreement_rows'] = array_slice( $out['status_disagreement_rows'], 0, self::DISAGREEMENT_ROWS_MAX );

		// An address on more than one row, counted once per institution it is filed under:
		// the base's nine are all inside one school, and a pair split across two shows up
		// on both, which is where it needs to be seen.
		foreach ( $by_email as $record_ids ) {
			// Real rows only: a test row on a real row's address is no duplicate of it.
			$record_ids = array_values(
				array_filter(
					$record_ids,
					static function ( $record_id ) use ( $rows, $tests ) {
						return ! ( isset( $rows[ $record_id ]['institution'] ) && is_string( $rows[ $record_id ]['institution'] ) && isset( $tests[ trim( $rows[ $record_id ]['institution'] ) ] ) );
					}
				)
			);

			if ( count( $record_ids ) < 2 ) {
				continue;
			}

			$institutions = array();

			foreach ( $record_ids as $record_id ) {
				$institutions[ isset( $rows[ $record_id ]['institution'] ) ? (string) $rows[ $record_id ]['institution'] : '' ] = true;
			}

			foreach ( array_keys( $institutions ) as $institution ) {
				self::tally( $out['duplicate_emails'], $institution );
			}
		}

		return $out;
	}

	/**
	 * Two disagreeing students in the order the Institutions screen lists them: by name in the
	 * order the Viewing as switchers list names in (`WPCPM_Dashboards::compare_names()`), as a
	 * person counts (Student 2 before Student 10) and without regard to accents or to case in any
	 * script, so an Alvaro with an accent is among the A's and is not the first cut at the cap; then
	 * by Students record, so two of one name keep a stable place from one run to the next.
	 *
	 * @param array $a One entry of `status_disagreement_rows`.
	 * @param array $b The other.
	 * @return int
	 */
	private static function compare_disagreements( array $a, array $b ) {
		$order = WPCPM_Dashboards::compare_names( $a['name'], $b['name'] );

		return 0 !== $order ? $order : strcmp( $a['students_record'], $b['students_record'] );
	}

	/**
	 * The addresses whose Students rows and report row name different institutions, once each, in the
	 * order `compare_disagreements()` gives names.
	 *
	 * @param array $state Final state.
	 * @return array[] Each with `name`, `institution` (the Students side's), `status`, `students_record`,
	 *                 `reports_record` and `reports_institution` (the report row's).
	 */
	private static function split_addresses( array $state ) {
		$out = isset( $state['split'] ) && is_array( $state['split'] ) ? array_values( $state['split'] ) : array();

		usort( $out, array( __CLASS__, 'compare_disagreements' ) );

		return $out;
	}

	/**
	 * The mentored students whose report record the address join missed, each paired by
	 * name with the report row it most likely belongs to.
	 *
	 * A Students row with a tracked current status and a mentor link, and no report row
	 * under its address: since 1.117.4 the roster calls her Current, and her hours, team,
	 * website and mentor's name never arrive, because they ride on the join. Measured on
	 * the live base: five such rows at five institutions, four of them a report row that
	 * matched nothing, one a report row on a second Students row filed under another
	 * school. **The name pairing is a pointer for a program manager, never a join**: a
	 * report read into a school's roster on a name match could be the wrong student's, so
	 * this list is written beside the reconciliation counts and read in wp-admin only.
	 *
	 * @param array $state Final state: `rows` joined, `students` (the reports rows) read.
	 * @return array[] One entry per row, in the Students table's order, every key present:
	 *                 `students_record`, `name`, `email`, `institution`, `status`,
	 *                 `outcome` (`unmatched`, `elsewhere` or `none`), `reports_record`,
	 *                 `reports_email`, `joined_to`, `joined_to_institution`.
	 */
	private static function mentored_without_reports( array $state ) {
		$rows     = isset( $state['rows'] ) && is_array( $state['rows'] ) ? $state['rows'] : array();
		$reports  = isset( $state['students'] ) ? (array) $state['students'] : array();
		$by_email = self::rows_by_email( $state );
		$tracked  = WPCPM_Mentors_Sync::tracked_statuses();
		$active   = isset( $tracked['active'] ) ? (array) $tracked['active'] : array();
		$by_name  = array();

		foreach ( $reports as $report ) {
			$key = self::name_key( isset( $report['name'] ) ? $report['name'] : '' );

			if ( '' !== $key ) {
				$by_name[ $key ][] = $report;
			}
		}

		$out = array();

		foreach ( $rows as $record_id => $row ) {
			// A row of an address whose two rows name two schools is listed once, on the card's own list of
			// those addresses (`split_addresses`), and not here.
			if ( ! is_array( $row ) || empty( $row['has_mentor'] ) || ! empty( $row['reports'] ) || isset( $state['split_rows'][ $record_id ] ) ) {
				continue;
			}

			$status = trim( (string) ( isset( $row['status'] ) ? $row['status'] : '' ) );

			if ( ! in_array( $status, $active, true ) ) {
				continue;
			}

			$institution = isset( $row['institution'] ) ? (string) $row['institution'] : '';
			$entry       = array(
				'students_record'       => (string) $record_id,
				'name'                  => isset( $row['name'] ) ? (string) $row['name'] : '',
				'email'                 => isset( $row['email'] ) ? (string) $row['email'] : '',
				'institution'           => $institution,
				'status'                => $status,
				'outcome'               => 'none',
				'reports_record'        => '',
				'reports_email'         => '',
				'joined_to'             => '',
				'joined_to_institution' => '',
			);

			$key        = self::name_key( $entry['name'] );
			$candidates = ( '' !== $key && isset( $by_name[ $key ] ) ) ? $by_name[ $key ] : array();
			$here       = null;
			$away       = null;
			$elsewhere  = null;

			// A report row that matched nothing at this institution wins over one elsewhere,
			// and either wins over a report row that sits on another Students row's address.
			foreach ( $candidates as $report ) {
				$email_key = isset( $report['email_key'] ) ? (string) $report['email_key'] : '';
				$matches   = ( '' !== $email_key && isset( $by_email[ $email_key ] ) ) ? $by_email[ $email_key ] : array();

				if ( empty( $matches ) ) {
					$same = isset( $report['institution_id'] ) && (string) $report['institution_id'] === $institution;

					if ( $same && null === $here ) {
						$here = $report;
					} elseif ( ! $same && null === $away ) {
						$away = $report;
					}
				} elseif ( null === $elsewhere ) {
					foreach ( $matches as $other ) {
						if ( (string) $other !== (string) $record_id ) {
							$elsewhere = array( $report, (string) $other );
							break;
						}
					}
				}
			}

			$report = null !== $here ? $here : $away;

			if ( null !== $report ) {
				$entry['outcome']        = 'unmatched';
				$entry['reports_record'] = isset( $report['record_id'] ) ? (string) $report['record_id'] : '';
				$entry['reports_email']  = isset( $report['email'] ) ? (string) $report['email'] : '';
			} elseif ( null !== $elsewhere ) {
				list( $report, $other )         = $elsewhere;
				$entry['outcome']               = 'elsewhere';
				$entry['reports_record']        = isset( $report['record_id'] ) ? (string) $report['record_id'] : '';
				$entry['reports_email']         = isset( $report['email'] ) ? (string) $report['email'] : '';
				$entry['joined_to']             = $other;
				$entry['joined_to_institution'] = isset( $rows[ $other ]['institution'] ) ? (string) $rows[ $other ]['institution'] : '';
			}

			$out[] = $entry;
		}

		return $out;
	}

	/**
	 * A name reduced to its letters and digits, lowercased: the institution import's rule.
	 *
	 * @param string $name A name.
	 * @return string
	 */
	private static function name_key( $name ) {
		$key = preg_replace( '/[^\p{L}\p{N}]+/u', '', (string) $name );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $key ) : strtolower( (string) $key );
	}

	/**
	 * Count one more under a key, creating the key on first sight.
	 *
	 * @param array  $bucket Counts by key, by reference.
	 * @param string $key    The key; '' is a key like any other, for the empty status.
	 */
	private static function tally( array &$bucket, $key ) {
		$key = (string) $key;

		$bucket[ $key ] = isset( $bucket[ $key ] ) ? (int) $bucket[ $key ] + 1 : 1;
	}

	/**
	 * A zeroed statistics array.
	 *
	 * @return array<string, int>
	 */
	public static function empty_stats() {
		return array(
			'students_seen'        => 0,
			'mentors_seen'         => 0,
			'profiles_read'        => 0,
			'created'              => 0,
			'linked'               => 0,
			'updated'              => 0,
			'invited'              => 0,
			'assigned'             => 0,
			'revoked'              => 0,
			'skipped'              => 0,
			'conflicts'            => 0,
			'no_mentor'            => 0,
			// The Students-table pass: rows read, and accounts whose institution had to
			// come from the reports side because the Students table has no row for the
			// address. A row that exists and names no institution is not one of these.
			'rows_read'            => 0,
			'stamped_from_reports' => 0,
			// Group sessions left and one-to-one calls canceled for students whose mentor changed.
			'moved_off'            => 0,
		);
	}

	/**
	 * A student's own program details.
	 *
	 * A door to the one reader (`WPCPM_People::program_row()`) when it is loaded; the copy reader
	 * `program_copy()` otherwise, for the suites that load this file on its own.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	public static function get_program( $user_id ) {
		return class_exists( 'WPCPM_People' ) ? WPCPM_People::program_row( $user_id ) : self::program_copy( $user_id );
	}

	/**
	 * A student's own program details, as the copies hold them: the program row the sync wrote, its blanks
	 * filled from the mentor's copy (`heal()`). `get_program()`'s body as it was before the door, unchanged.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	public static function program_copy( $user_id ) {
		$user_id = (int) $user_id;
		$program = get_user_meta( $user_id, self::META_PROGRAM, true );
		$program = is_array( $program ) ? $program : array();

		return self::heal( $program, $user_id );
	}

	/**
	 * A student's status, as the Students screen's filter and the invitations card compare it: the
	 * program row's `program` value, trimmed, every run of spaces, tabs and line breaks inside it
	 * collapsed to one space, the way `sanitize_text_field()` reads the status a filter asks for.
	 *
	 * The one reading the list's roster and `WPCPM_Mail::only_status()` both take a status by, so the
	 * picker's option, the summary's chip, the list and the card agree on who holds a status, and a
	 * status with a double space in it can be chosen: the value in the address has been collapsed on
	 * its way in, and a value compared as stored would never equal it.
	 *
	 * @param array $program A student's program row (`get_program()`).
	 * @return string The status, or '' where the row holds none.
	 */
	public static function status_of( array $program ) {
		if ( ! isset( $program['program'] ) || ! is_scalar( $program['program'] ) ) {
			return '';
		}

		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', (string) $program['program'] ) );
	}

	/**
	 * Fields the mentor's copy of a student can supply when this student's own row lacks them.
	 *
	 * **Two syncs write two caches of the same student, and they are not run together.** The
	 * mentors sync fills `wpcpm_mentees` on the mentor; this one fills `wpcpm_student_program` on
	 * the student. Whenever a field is added to both, whichever sync has not been run since is a
	 * page showing "Not set" for data that is sitting in the other cache - which is how *Field of
	 * study* came to be missing from every one of 301 student rows while 546 of 558 mentor rows
	 * had it.
	 *
	 * So rather than telling people to run a sync, the value is borrowed at render time. This is
	 * the same self-healing `resolve_stored()` already gives institutions and teams, and the third
	 * time this trap has produced a page that looked broken while the code was correct.
	 */
	const HEALABLE = array( 'field_of_study', 'accessibility' );

	/**
	 * Fill blanks in a student's own row from the mentor's copy of the same student.
	 *
	 * Only ever fills what is missing or empty, so a value this sync wrote always wins, and it
	 * costs nothing on a row that is already complete - the common case returns before looking
	 * anything up.
	 *
	 * @param array $program The student's stored row.
	 * @param int   $user_id Student user ID.
	 * @return array
	 */
	private static function heal( array $program, $user_id ) {
		$missing = array();

		foreach ( self::HEALABLE as $key ) {
			if ( '' === trim( (string) ( isset( $program[ $key ] ) ? $program[ $key ] : '' ) ) ) {
				$missing[] = $key;
			}
		}

		if ( empty( $missing ) ) {
			return $program;
		}

		$row = self::mentor_side_row( $user_id );

		foreach ( $missing as $key ) {
			if ( isset( $row[ $key ] ) && '' !== trim( (string) $row[ $key ] ) ) {
				$program[ $key ] = $row[ $key ];
			}
		}

		return $program;
	}

	/**
	 * The mentor's copy of one student's row, or an empty array.
	 *
	 * Memoized per request, including the "there is none" answer: a student whose mentor has no
	 * account would otherwise pay for the lookup on every call.
	 *
	 * @param int $user_id Student user ID.
	 * @return array
	 */
	private static function mentor_side_row( $user_id ) {
		static $cache = array();

		if ( isset( $cache[ $user_id ] ) ) {
			return $cache[ $user_id ];
		}

		$cache[ $user_id ] = array();

		$record    = trim( (string) get_user_meta( $user_id, self::META_RECORD_ID, true ) );
		$mentor_id = self::mentor_user_id( $user_id );

		if ( '' === $record || ! $mentor_id ) {
			return $cache[ $user_id ];
		}

		$rows = get_user_meta( $mentor_id, WPCPM_Mentors_Sync::META_MENTEES, true );

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && isset( $row['record_id'] ) && $row['record_id'] === $record ) {
				$cache[ $user_id ] = $row;
				break;
			}
		}

		return $cache[ $user_id ];
	}

	/**
	 * The WordPress account of a student's mentor, or 0.
	 *
	 * The student's card names the mentor by Airtable record, and the mentors sync stamps that
	 * record on the mentor's WordPress account - so this is the join between the two caches.
	 *
	 * @param int $user_id Student user ID.
	 * @return int
	 */
	private static function mentor_user_id( $user_id ) {
		// The copy reader, never the door: `program_copy()` heals from the copies whatever the setting.
		$mentor = self::mentor_copy( $user_id );
		$mentor = isset( $mentor['record_id'] ) ? trim( (string) $mentor['record_id'] ) : '';

		if ( '' === $mentor ) {
			return 0;
		}

		$users = get_users(
			array(
				'meta_key'   => WPCPM_Mentors_Sync::META_RECORD_ID,
				'meta_value' => $mentor,
				'number'     => 1,
				// A flat list of IDs, for the reason given in `WPCPM_Mentor_Calls::scan_for_mentor()`:
				// asking for rows makes core's user-meta cache warn on this site's stack.
				'fields'     => 'ID',
			)
		);

		return empty( $users ) ? 0 : (int) WPCPM_Roles::id_of( $users[0] );
	}

	/**
	 * Carry what a student just saved into the two cached copies of their row.
	 *
	 * **The report form and the cards read the same four Airtable columns, but not at the same
	 * time.** *WordPress Profile*, *Slack Name*, *Main Contribution Team* and *Personal Website
	 * URL* live in the Students Reports table; the form writes them live, while the cards read the
	 * copy this sync left behind. So a student who filled in their team saw *Not set* on their own
	 * card until the next sync ran - the answer was in Airtable, and the page was showing a
	 * week-old snapshot of it.
	 *
	 * Both copies are updated, because there are two: the student's own `wpcpm_student_program`,
	 * and the row inside their mentor's `wpcpm_mentees`. Updating one and not the other is the
	 * failure `heal()` exists to paper over, and this is a chance not to create it.
	 *
	 * No Airtable request: the values being written are the ones just accepted from the form.
	 *
	 * @param int   $user_id Student user ID.
	 * @param array $cells   Cells as sent to Airtable, keyed by column name.
	 * @return bool Whether anything was carried over.
	 */
	public static function apply_report( $user_id, array $cells ) {
		$user_id = (int) $user_id;
		$fields  = WPCPM_Mentors_Sync::fields();

		// Keyed by the *configured* column names rather than by literals, so a base that renames a
		// column renames it here too - the same map the sync itself reads.
		$map = array(
			$fields['report_profile'] => 'profile',
			$fields['report_slack']   => 'slack',
			$fields['report_team']    => 'team',
			$fields['report_website'] => 'website',
			$fields['report_hours']   => 'hours',
		);

		$changed = array();

		foreach ( $map as $column => $key ) {
			// `array_key_exists`, not `isset`: the save loop only includes a column when the form
			// posted it, and an answer cleared to "" is still an answer.
			if ( ! array_key_exists( $column, $cells ) ) {
				continue;
			}

			$value = WPCPM_Airtable::flatten( $cells[ $column ] );

			if ( 'team' === $key ) {
				// A linked-record column is written as record IDs; the cards store names.
				$value = WPCPM_Mentors_Sync::resolve_stored( $value, 'teams' );
			}

			$changed[ $key ] = $value;

			if ( 'profile' === $key ) {
				// Stored beside the URL, and it is what the card links and labels.
				$changed['username'] = WPCPM_Mentors_Sync::wporg_username( $value );
			}
		}

		if ( empty( $changed ) ) {
			return false;
		}

		$program = get_user_meta( $user_id, self::META_PROGRAM, true );

		if ( is_array( $program ) && ! empty( $program ) ) {
			update_user_meta( $user_id, self::META_PROGRAM, wp_slash( array_merge( $program, $changed ) ) );
		}

		$record    = trim( (string) get_user_meta( $user_id, self::META_RECORD_ID, true ) );
		$mentor_id = self::mentor_user_id( $user_id );

		if ( '' === $record || ! $mentor_id ) {
			return true;
		}

		$rows  = get_user_meta( $mentor_id, WPCPM_Mentors_Sync::META_MENTEES, true );
		$rows  = is_array( $rows ) ? $rows : array();
		$found = false;

		foreach ( $rows as $i => $row ) {
			if ( is_array( $row ) && isset( $row['record_id'] ) && (string) $row['record_id'] === $record ) {
				$rows[ $i ] = array_merge( $row, $changed );
				$found      = true;
				break;
			}
		}

		if ( $found ) {
			update_user_meta( $mentor_id, WPCPM_Mentors_Sync::META_MENTEES, wp_slash( $rows ) );
		}

		return true;
	}

	/**
	 * Forget that the program records hold a file for one screenshot question.
	 *
	 * Called when a student removes a screenshot: the base's cell has just been emptied, and the
	 * count this sync left behind now says something that is no longer true. Without this the
	 * control would go straight from showing the picture to saying "1 file on record in Airtable"
	 * and stay there until a sync happened to run.
	 *
	 * No Airtable request: the removal already made the change, and this is the cached copy
	 * catching up with it - the same bargain `apply_report()` strikes.
	 *
	 * @param int    $user_id Student user ID.
	 * @param string $column  Airtable field name of the screenshot question.
	 * @return bool Whether the row had a count to forget.
	 */
	public static function forget_report_file( $user_id, $column ) {
		$program = get_user_meta( (int) $user_id, self::META_PROGRAM, true );

		if ( ! is_array( $program ) || ! isset( $program['report_files'][ $column ] ) ) {
			return false;
		}

		unset( $program['report_files'][ $column ] );
		update_user_meta( (int) $user_id, self::META_PROGRAM, wp_slash( $program ) );

		return true;
	}

	/**
	 * The statuses counted once for this request, or null when nothing has asked yet.
	 *
	 * @var array<string,int>|null
	 */
	private static $counts = null;

	/**
	 * How many synced students hold a track's status now.
	 *
	 * The Track Builder's list shows it on every row, and unpublishing is refused while it is not
	 * zero (spec 7.5). It counts the students this sync provisioned rather than the rows in the
	 * base, because those are the people who would lose their page if the track left the site.
	 *
	 * @param string $status The track's Airtable status.
	 * @return int
	 */
	public static function count_on_status( $status ) {
		$status = (string) $status;

		if ( '' === $status ) {
			return 0;
		}

		$counts = self::counts_by_status();

		return isset( $counts[ $status ] ) ? (int) $counts[ $status ] : 0;
	}

	/**
	 * How many provisioned students hold each status, in one pass.
	 *
	 * The track list asks for a count once per row, and asking per status meant walking every
	 * provisioned student again each time, so the screen's cost grew with the roster (the T2b
	 * whole-branch review). One walk answers the whole column. The answer is held for this request
	 * only, because a sync running while the page is drawn would otherwise be read as stale.
	 *
	 * It counts by the status the site recorded, with no filter for whether the account is still
	 * active: that is the number the Track Builder's questions are about, who would lose their
	 * page if the track left the site.
	 *
	 * A door to the one reader (`WPCPM_People::counts_by_status()`) when it is loaded; the copy reader
	 * `counts_copy()` otherwise, for the suites that load this file on its own.
	 *
	 * @return array<string,int> Status to how many hold it.
	 */
	public static function counts_by_status() {
		return class_exists( 'WPCPM_People' ) ? WPCPM_People::counts_by_status() : self::counts_copy();
	}

	/**
	 * How many provisioned students hold each status, from the copies, in one walk a request: the answer is
	 * held in `self::$counts`, which every caller shares. `counts_by_status()`'s body as it was before the
	 * door, unchanged.
	 *
	 * @return array<string,int> Status to how many hold it.
	 */
	public static function counts_copy() {
		if ( null !== self::$counts ) {
			return self::$counts;
		}

		$counts = array();
		$users  = get_users(
			array(
				'number'     => -1,
				'fields'     => 'ID',
				'meta_query' => array(
					array(
						'key'     => self::META_PROGRAM,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		foreach ( $users as $row ) {
			// Through `id_of()`, as the query's other readers are: an `'ID'` query answers `stdClass`
			// rows on this program's site, every row cast to 1 with a warning, and the count came
			// out 0, which let Unpublish take down a track students were on (SURFACES-3).
			$program = get_user_meta( WPCPM_Roles::id_of( $row ), self::META_PROGRAM, true );

			if ( ! is_array( $program ) || ! isset( $program['program'] ) ) {
				continue;
			}

			$status = (string) $program['program'];

			if ( '' === $status ) {
				continue;
			}

			$counts[ $status ] = isset( $counts[ $status ] ) ? $counts[ $status ] + 1 : 1;
		}

		self::$counts = $counts;

		return $counts;
	}

	/**
	 * The contact card for a student's mentor.
	 *
	 * A door to the one reader (`WPCPM_People::mentor_card()`) when it is loaded; the copy reader
	 * `mentor_copy()` otherwise, for the suites that load this file on its own.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	public static function get_mentor( $user_id ) {
		return class_exists( 'WPCPM_People' ) ? WPCPM_People::mentor_card( $user_id ) : self::mentor_copy( $user_id );
	}

	/**
	 * The contact card for a student's mentor, as the copies hold it. `get_mentor()`'s body as it was before
	 * the door, unchanged.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	public static function mentor_copy( $user_id ) {
		$mentor = get_user_meta( (int) $user_id, self::META_MENTOR, true );

		return is_array( $mentor ) ? $mentor : array();
	}

	/**
	 * Send one student their login invitation.
	 *
	 * An account that does not exist or does not hold the Student role is refused here. Then the
	 * mail layer's one rule for a single invitation (`WPCPM_Mail::send_invite_now()`): refused inside
	 * `WPCPM_Mail::INVITE_GAP` of their last invitation of any kind, because a second one would
	 * cancel the link in the first, and while another request is sending them one; stamped as the
	 * queue stamps (`WPCPM_Mail::stamp_invited()`), for each program role the account holds.
	 *
	 * @param int $user_id User ID.
	 * @return true|WP_Error
	 */
	public static function send_invite( $user_id ) {
		$user = get_user_by( 'id', (int) $user_id );

		if ( ! $user instanceof WP_User ) {
			return new WP_Error( 'wpcpm_no_user', __( 'That user does not exist.', 'wpcredits-program-manager' ) );
		}

		if ( ! in_array( WPCPM_Roles::ROLE_STUDENT, (array) $user->roles, true ) ) {
			return new WP_Error( 'wpcpm_not_student', __( 'That account does not hold the Student role.', 'wpcredits-program-manager' ) );
		}

		return WPCPM_Mail::send_invite_now( $user );
	}
}
