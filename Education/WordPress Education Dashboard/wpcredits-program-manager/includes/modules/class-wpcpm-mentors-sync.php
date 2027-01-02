<?php
/**
 * Mentors module - Airtable sync.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin, since many suites load this class with a handful of others.
require_once dirname( __DIR__ ) . '/class-wpcpm-read-once.php';

/**
 * Provisions Mentor accounts from Airtable and attaches each mentor's assigned
 * students to their user record.
 *
 * The run is a resumable state machine driven by WP-Cron. Roughly 90 mentors,
 * 290 student reports and every student row is more than one request can carry,
 * so each tick works to a time budget, saves its position and schedules the next
 * tick. That also means a fatal mid-run leaves recoverable state rather than a
 * half-provisioned site with no record of where it stopped.
 *
 * Phase order matters: `revoke` can only run once `mentors` has seen every
 * active record, otherwise a mentor not yet paged in would look inactive.
 */
class WPCPM_Mentors_Sync {

	/**
	 * The recurring run.
	 *
	 * Both the constant and the hook keep the word `daily` although the run has not been daily
	 * since 1.98.2. The string is what WordPress stored in the cron array on every site already
	 * running this, and renaming it would leave that event behind with nothing listening to it -
	 * a sync that never fires and no error to say so. The students and institutions syncs carry
	 * the same scar for the same reason.
	 */
	const CRON_DAILY = 'wpcpm_mentors_daily';

	const CRON_TICK = 'wpcpm_mentors_sync_tick';

	/**
	 * Minutes into the three-hour cycle this sync runs at.
	 *
	 * Since 1.98.2 every Airtable sync shares one recurrence
	 * (`WPCPM_Students_Sync::EVERY_THREE_HOURS`), so the offset is the whole of what keeps two of
	 * them out of the same WP-Cron request and off the same Airtable rate limit: the students run
	 * takes +0:30, this one +1:00 and the institutions sync +1:30. Measured from the cycle's own
	 * start rather than from the neighbor before it, so a sync whose event is missing cannot drag
	 * the rest along with it.
	 *
	 * This run is the students run's nearest neighbor and reads the same three Airtable tables
	 * a moment later, which is why it takes the half hour after it rather than a later gap: the
	 * two together are the pair a manager waits on, and the pair worth keeping close.
	 *
	 * Minutes, not hours: +0:30 and +1:30 are not whole hours, so one unit has to serve all three.
	 * Not a constant expression on `MINUTE_IN_SECONDS` either - that is evaluated the first time
	 * the class is touched, and a test that loads it before defining the time constants would
	 * fatal there instead of in the method that uses it.
	 */
	const SCHEDULE_OFFSET_MINUTES = 60;

	const OPT_STATE   = 'wpcpm_mentors_state';
	const OPT_REPORT  = 'wpcpm_mentors_report';
	const OPT_LAST    = 'wpcpm_mentors_last_sync';
	const OPT_ERROR   = 'wpcpm_mentors_last_error';
	const OPT_LOCK    = 'wpcpm_mentors_lock';
	const OPT_FIELDS  = 'wpcpm_mentors_field_meta';
	const OPT_LOOKUPS = 'wpcpm_mentors_lookups';

	/**
	 * Every Active mentor's sponsorship facts, keyed by record: whether they are sponsored,
	 * whether they want a sponsor, their expertise, their account. Read by the Sponsor
	 * Dashboard's sponsored-mentors card (design spec of 4 September 2026, section 5.6), which
	 * needs these for every Active mentor and not only the ones with accounts.
	 */
	const OPT_SPONSORSHIP = 'wpcpm_mentors_sponsorship';

	/**
	 * Schema version for the stored lookup maps.
	 *
	 * Bump this whenever a bug could have written *wrong* names into the maps, as
	 * opposed to none. Version 1 picked the wrong column and stored values like
	 * "Confirmed" as an institution name; a stale map is discarded rather than
	 * trusted, so the page falls back to "Not set" and asks for a sync instead of
	 * confidently showing the wrong thing.
	 *
	 * Once the site keeps the students' and mentors' record no sync reads the maps from Airtable again, so a version
	 * raised then makes `lookups()` discard the stored list for good.
	 */
	const LOOKUPS_VERSION = 3;

	/** User meta. */
	const META_RECORD_ID  = 'wpcpm_mentor_record_id';
	const META_PROFILE    = 'wpcpm_mentor_profile';
	const META_ACTIVE     = 'wpcpm_mentor_active';
	const META_MENTEES    = 'wpcpm_mentees';
	const META_COUNT      = 'wpcpm_mentee_count';
	const META_PAST_COUNT = 'wpcpm_mentee_past_count';
	const META_UPDATED    = 'wpcpm_mentees_updated';

	/** Seconds of work per cron tick, leaving room under a 30s PHP limit. */
	const BUDGET = 18;

	/**
	 * Shorter budget for browser-driven ticks.
	 *
	 * The admin screen polls for progress, and each poll performs a slice of the
	 * work. A shorter slice means the reported numbers move every few seconds
	 * rather than every eighteen, which is the difference between "working" and
	 * "hung" to anyone watching.
	 */
	const BUDGET_AJAX = 8;

	/** How long a tick may hold the lock before it is treated as dead. */
	const LOCK_TIMEOUT = 120;

	/**
	 * The token of the tick lock this request holds, or '' when it holds none (1.123.58).
	 *
	 * @var string
	 */
	private static $lock_token = '';

	/**
	 * Whether `cron_daily()` is starting a run right now: set around its call to `start()`, so the
	 * run's state says it was the schedule's and not a person's.
	 *
	 * @var bool
	 */
	private static $scheduled = false;

	/**
	 * The most mentors whose accounts already existed that one run sends the welcome to (1.123.42).
	 *
	 * A returning mentor, or a student or an institution member made a mentor, is queued the site's
	 * mentor invitation when the run makes the account an active mentor. A handful in one run is
	 * people joining; more than this is a base that was changed or a status set on many rows at
	 * once, and many welcomes sent to accounts nobody expected would be sent for nothing. Over the
	 * limit none is queued: each is held (`WPCPM_Mentor_Provision::USER_INVITE_HELD`, `bulk`) and the
	 * run's first notice names them, so an Administrator sends the welcome from the rows that should
	 * have it.
	 */
	const RELINK_INVITE_MAX = 5;

	/**
	 * The phases of a run, in order.
	 *
	 * `weight` is that phase's share of the progress bar. `steps` is a rough
	 * expected number of slices, used only to interpolate the bar *within* a
	 * phase - Airtable's list endpoint never reports a total record count, so a
	 * genuinely exact percentage is not available. The bar is therefore honest at
	 * phase boundaries and an estimate in between, which is why the live record
	 * counts are shown alongside it rather than instead of it.
	 *
	 * `record` (Students and mentors off Airtable, release 1) follows `assign` only while `people_shadow` is on and the
	 * site does not keep the record yet (`site_mode()`): otherwise the list is the seven it always was.
	 *
	 * @return array<string, array{label: string, weight: int, steps: int}>
	 */
	public static function phases() {
		$phases = array(
			'schema'   => array(
				'label'  => __( 'Reading field descriptions from Airtable', 'wpcredits-program-manager' ),
				'weight' => 5,
				'steps'  => 1,
			),
			'lookups'  => array(
				'label'  => __( 'Reading institution and team names', 'wpcredits-program-manager' ),
				'weight' => 5,
				'steps'  => 2,
			),
			'mentors'  => array(
				'label'  => __( 'Provisioning mentor accounts', 'wpcredits-program-manager' ),
				'weight' => 22,
				'steps'  => 1,
			),
			'revoke'   => array(
				'label'  => __( 'Reviewing mentors who are no longer active', 'wpcredits-program-manager' ),
				'weight' => 8,
				'steps'  => 1,
			),
			'reports'  => array(
				'label'  => __( 'Reading student reports', 'wpcredits-program-manager' ),
				'weight' => 25,
				'steps'  => 3,
			),
			'students' => array(
				'label'  => __( 'Reading tutor assignments', 'wpcredits-program-manager' ),
				'weight' => 20,
				'steps'  => 6,
			),
			'assign'   => array(
				'label'  => __( 'Assigning students to mentors', 'wpcredits-program-manager' ),
				'weight' => 15,
				'steps'  => 1,
			),
		);

		// The students sync's label for its own record phase, one sentence for both. The steps are fewer: the Mentors
		// table is two pages, where the students' three tables are about forty.
		if ( self::shadow_on() && ! self::site_mode() ) {
			$phases['record'] = array(
				'label'  => __( 'Filling the site\'s record', 'wpcredits-program-manager' ),
				'weight' => 15,
				'steps'  => 10,
			);
		}

		return $phases;
	}

	/**
	 * Whether `people_shadow` is on: each run then fills the site's own record of mentors after its assignments, and
	 * writes its outputs before it. Read afresh at each call, so a run follows the setting as it changes between ticks.
	 *
	 * @return bool
	 */
	private static function shadow_on() {
		return ! empty( WPCPM_Settings::get_value( 'people_shadow', false ) );
	}

	/**
	 * Airtable field names.
	 *
	 * Names rather than IDs because `filterByFormula` only accepts names. Note
	 * that the Students table's tutor column really is called `Tutor ` with a
	 * trailing space - dropping it silently returns no tutor at all.
	 *
	 * @return array<string, string>
	 */
	public static function fields() {
		return (array) apply_filters(
			'wpcpm_mentors_fields',
			array(
				// Mentors table.
				'mentor_name'                => 'Full Name',
				'mentor_profile'             => 'WordPress profile',
				'mentor_email'               => 'Email',
				'mentor_status'              => 'Status',
				// The sponsorship columns, for the Sponsor Dashboard (spec section 5.6) and the
				// future mentor scoreboard (section 13). Every name is asserted against
				// bin/fixtures/mentors-table-fields.json by bin/test-students-sync.php.
				'mentor_sponsored'           => 'Sponsored',
				// The company's text column, written from an application's answer since 1.123.52; the
				// linked "Sponsor Company Name" column is not, since the sponsors live on the site.
				'mentor_sponsor_text'        => 'Sponsor company',
				'mentor_wants_sponsor'       => 'Wants to be in the looking for sponsors list',
				'mentor_expertise'           => 'Contribution Area - Expertise',
				// The columns an application's answers are written to when it becomes a mentor's row
				// (`WPCPM_Mentor_Airtable_Row`, 1.122.33), asserted against the same fixture. The last
				// one is spelled with a right single quotation mark, as the table spells it.
				'mentor_country'             => 'Country',
				'mentor_languages'           => 'Languages',
				'mentor_hours'               => 'Available hours per week',
				'mentor_teacher'             => 'Teacher from a participating institution?',
				'mentor_anything'            => 'Anything else you’d like us to know?',
				// Students Reports table.
				'report_name'                => 'Name',
				'report_email'               => 'Email',
				'report_status'              => 'Status',
				'report_mentor'              => 'Mentor',
				'report_instituton'          => 'Educational institution',
				'report_profile'             => 'WordPress Profile',
				'report_slack'               => 'Slack Name',
				'report_team'                => 'Main Contribution Team',
				'report_website'             => 'Personal Website URL',
				'report_start'               => 'Internship Start Date',
				'report_end'                 => 'Internship End Date',
				// The hours a student has logged, against the target their status carries in
				// `WPCPM_Program::hours_target()`. A number in the base, kept as the string
				// every other cell on this row is, and formatted where it is printed: the
				// Developer Track's target is 0, so a renderer that reached for "n of 150"
				// here would invent a denominator for a track that has none.
				//
				// **Two things the live column does that a renderer has to survive**, read
				// off the base rather than assumed: the value is fractional for some students
				// (6.2, 135.5), so `intval()` would quietly round a term's work down; and it
				// runs past the target for others (400 against a 150-hour track), so a bar
				// drawn from it needs clamping and a percentage needs no upper faith. An unset
				// cell is absent rather than 0, which is a student nobody has logged for yet
				// and not a student who has done nothing.
				'report_hours'               => 'Hours',
				// Airtable's own Last modified time over the columns students fill, so an edit made
				// through an outside form counts as activity, which the site's own save stamp misses.
				'report_edited'              => 'Student report last edited',
				'report_link'                => 'Personal link',
				'report_link_50h'            => '50h personal link',
				'report_link_dev'            => 'Dev Track ONLY personal link',
				// Students table, for the tutor join.
				'student_email'              => 'Email',
				'student_tutor'              => 'Tutor ',
				'student_tutors'             => 'Tutors official',
				// Both live only in the Students table, not in Students Reports, which is
				// why they arrive through the same email-keyed join the tutor does.
				'student_study'              => 'Your field of study',
				'student_access'             => 'Accessibility needs',
				// The track a student asked for, as its name (#304); the registration's own column.
				'student_requested_track'    => 'Requested track',
				// The rest of the Students table the students sync's Students-table pass
				// reads for the per-institution roster index (design spec section 8.1).
				// `Educational Institutions` is plural with a capital I, and `Start Date`
				// is this table's own column, not the reports table's `Internship Start
				// Date`; every name here is asserted against
				// bin/fixtures/students-table-fields.json by bin/test-students-sync.php.
				'student_record_name'        => 'Full Name',
				'student_status'             => 'Status',
				'student_institution'        => 'Educational Institutions',
				'student_start'              => 'Start Date',
				'student_end'                => 'End Date',
				'student_mentor'             => 'Mentor',
				'student_profile'            => 'WP Profile',
				'student_import_key'         => 'Site import key',
				// The columns a registration on the site writes (1.123.54), read from the live base
				// on 5 November 2026 and held to bin/fixtures/students-registration-columns.json by
				// bin/test-student-registration.php. 'Prefered language' is spelled so in the table.
				'student_tutor_email'        => 'Tutor email',
				'student_hours'              => 'Total hours',
				'student_languages'          => 'Languages',
				'student_preferred_language' => 'Prefered language',
				'student_english'            => 'English and proactivity acceptance',
				'student_privacy'            => 'Privacy Policy Compliance',
			)
		);
	}

	/**
	 * Which `fields()` key holds a track's reporting-form link.
	 *
	 * The three formula columns are all populated on every record, so reading the wrong one gives a
	 * working link to the wrong form - a failure that looks like success until a student fills in
	 * somebody else's questions. Hence a map rather than a conditional.
	 *
	 * A finished student has no track. They keep the 150-hour link, which is the form most of them
	 * filled in, rather than no link at all.
	 *
	 * @param string $track Track key from `WPCPM_Program::track()`.
	 * @return string A key of `fields()`.
	 */
	public static function link_field( $track ) {
		$links = array(
			'150h' => 'report_link',
			'50h'  => 'report_link_50h',
			'dev'  => 'report_link_dev',
		);

		return isset( $links[ $track ] ) ? $links[ $track ] : 'report_link';
	}

	/**
	 * Register cron hooks and the recurring schedule.
	 */
	public static function register_cron() {
		add_action( self::CRON_DAILY, array( __CLASS__, 'cron_daily' ) );
		add_action( self::CRON_TICK, array( __CLASS__, 'run_tick' ) );

		self::schedule();
	}

	/**
	 * Ensure the recurring event exists, on the recurrence and at the offset this version wants.
	 *
	 * **The recurrence is checked, not just the existence**, the way
	 * `WPCPM_Students_Sync::schedule()` has checked its own since that sync moved off daily: an
	 * event already in the cron array keeps whatever schedule it was created with, so a site that
	 * has been running this sync daily would go on running it daily forever with the code here
	 * saying three hours and no sign of the disagreement anywhere. Checking it here is also what
	 * carries a site onto the new cadence on an update: `register_cron()` calls this on every
	 * request, so nobody has to deactivate the plugin for the change to take.
	 *
	 * The three-hour recurrence itself is one interval, `WPCPM_Students_Sync::cron_interval()` on
	 * the `cron_schedules` filter, put there by `WPCPM_Students_Sync::register_interval()` and
	 * never redefined here. A second interval under another name would give two nobody could keep
	 * in step, and an event on a schedule WordPress cannot find is dropped from the queue without
	 * a word.
	 *
	 * Placed `SCHEDULE_OFFSET_MINUTES` into the cycle the students sync starts. It only holds for
	 * the first run; after that the cadences drift apart on their own, as the other syncs' do.
	 */
	public static function schedule() {
		// The recurrence has to exist before an event can be placed on it, and on the activation
		// request nothing has registered it yet. `WPCPM_Students_Sync::register_interval()` says
		// why in full; calling it again on a normal request is one registration, not two.
		WPCPM_Students_Sync::register_interval();

		$event = wp_get_scheduled_event( self::CRON_DAILY );

		if ( $event && isset( $event->schedule ) && WPCPM_Students_Sync::EVERY_THREE_HOURS === $event->schedule ) {
			return;
		}

		if ( $event ) {
			wp_clear_scheduled_hook( self::CRON_DAILY );
		}

		wp_schedule_event(
			WPCPM_Students_Sync::cycle_start() + ( self::SCHEDULE_OFFSET_MINUTES * MINUTE_IN_SECONDS ),
			WPCPM_Students_Sync::EVERY_THREE_HOURS,
			self::CRON_DAILY
		);
	}

	/**
	 * Drop all scheduled work.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_DAILY );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	/**
	 * The recurring entry point; respects the auto-sync setting.
	 *
	 * A run in progress is left alone unless it has stalled, as `WPCPM_Students_Sync::cron_auto()`
	 * decides it (1.123.58): `start()` begins again from the top, so a run slower than the gap, or one
	 * waiting out a refusal, would otherwise never finish. A run the count check stopped waits for an
	 * Administrator, since a fresh run would read the same short base and stop again.
	 */
	public static function cron_daily() {
		// Once the site keeps the record, and while it is frozen for the move, nothing starts, and a run going ends here
		// (`meets_site_mode()`, `meets_freeze()`). The schedule stays, so going back needs no rescheduling.
		if ( self::meets_site_mode() || self::meets_freeze() ) {
			return;
		}

		if ( ! WPCPM_Settings::get_value( 'auto_sync' ) ) {
			return;
		}

		if ( self::is_stopped() ) {
			return;
		}

		$progress = self::progress();

		if ( ! empty( $progress['running'] ) && empty( $progress['stalled'] ) ) {
			return;
		}

		// The schedule marks its own start, whatever the host's cron runner defines: a run it starts
		// is not a person's, and so does not pass the mentor email's brake.
		self::$scheduled = true;

		try {
			self::start();
		} finally {
			self::$scheduled = false;
		}
	}

	/**
	 * Begin a run, replacing any state left over from an abandoned one.
	 *
	 * No work happens here on purpose. Doing the first slice inline would block
	 * the click that started the sync for up to a full budget with nothing on
	 * screen - exactly the "is it stuck?" moment this is meant to avoid. Instead
	 * the state is written, a cron tick is queued as a safety net, and the caller
	 * redirects straight to a screen that reports progress and drives the
	 * remaining ticks itself.
	 *
	 * A run the count check stopped is replaced like any other: the fresh run reads the base again,
	 * and stops again while it is still short (`WPCPM_Sync_Guard`).
	 *
	 * **One run at a time** (1.123.58): a run that is going and has not stalled is refused, and its
	 * state and its tick lock are left as they were, so Sync now pressed during a run no longer
	 * starts it again from the first page. A restart is the deliberate exception (`--restart`): it
	 * starts from the beginning and lets go of the lock, so a tick still working the run it replaced
	 * stops at its next page (`hold_lock()`).
	 *
	 * @param bool $run_first_tick Process one slice before returning. For WP-CLI,
	 *                             which has no browser to drive the ticks.
	 * @param bool $accept         Start the run with its counts accepted (`--accept`), so the count
	 *                             check lets it take roles whatever it reads. This run's alone.
	 * @param bool $restart        Start again from the beginning even while a run is going.
	 * @return true|WP_Error `wpcpm_sync_site_mode` once the site keeps the record, and `wpcpm_people_frozen` while the
	 *                       record is frozen for the move, each before anything is read or written;
	 *                       `wpcpm_sync_running` while a run is going and not restarted.
	 */
	public static function start( $run_first_tick = false, $accept = false, $restart = false ) {
		if ( self::site_mode() ) {
			return new WP_Error( 'wpcpm_sync_site_mode', WPCPM_Students_Sync::site_line() );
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

		// Refused before any state is written, like the missing token: a run with no status
		// to filter by would read the whole base, and the screen has to say so rather than
		// count it as a run that finished.
		$error = self::empty_statuses_error( WPCPM_Settings::get(), true );

		if ( is_wp_error( $error ) ) {
			update_option( self::OPT_ERROR, $error->get_error_message(), false );

			return $error;
		}

		if ( $restart ) {
			delete_option( self::OPT_LOCK );
		}

		$state = array(
			'phase'       => 'schema',
			'offset'      => null,
			'started'     => time(),
			'touched'     => time(),
			'steps'       => array(),
			'mentors'     => array(),
			'sponsorship' => array(),
			'directory'   => array(),
			// The accounts that already existed and that this run made active mentors, whose welcome
			// is queued when the pass over the Mentors table ends (`queue_relinked()`).
			'relink_ids'  => array(),
			'reports'     => array(),
			// All three are email-keyed maps filled by the same pass over the Students
			// table. They auto-vivify, so leaving two of them out worked - but the
			// asymmetry is what made a missing "Field of study" read as a code difference
			// between it and the tutor rather than as two caches of different ages.
			'tutors'      => array(),
			'study'       => array(),
			'access'      => array(),
			'stats'       => self::empty_stats(),
			'notices'     => array(),
			// Who started the run, kept for every tick of it: the scheduled run is started by
			// `cron_daily()`, every other start is a person's. A mentor email's brake lets a run
			// started by hand through (`WPCPM_Mentor_Assigned`). A state from before this key reads false.
			'by_hand'     => ! self::$scheduled,
		);

		if ( $accept ) {
			$state['accepted'] = true;
		}

		// A run left at its record phase and started over lets go of its fill first (People R1, A17a): its staging,
		// and the fill's lock when it holds it. A state without `record` (every run with the setting off) asks nothing.
		$old = get_option( self::OPT_STATE );

		if ( is_array( $old ) && isset( $old['record'] ) ) {
			self::let_go_of_fill( $old );
		}

		update_option( self::OPT_STATE, $state, false );

		delete_option( self::OPT_ERROR );

		// Safety net: if the browser is closed, cron carries the run to the end.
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
	 * Whether a run is going and has not stalled (1.123.58): running, and moved on within
	 * `LOCK_TIMEOUT`, the rule the recurring start leaves a run alone by.
	 *
	 * @return bool
	 */
	private static function is_going() {
		$progress = self::progress();

		return ! empty( $progress['running'] ) && empty( $progress['stalled'] );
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
	 * How many accounts are linked to a mentor's record and marked active: what the count check holds
	 * a run's read against. One query, for its total alone.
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
	 * Current progress, for the admin screen and the AJAX poll.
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
			'guard'      => WPCPM_Sync_Guard::stop_in( $state, 'mentors' ),
		);
	}

	/**
	 * Estimated completion percentage.
	 *
	 * Exact at phase boundaries, interpolated within a phase from the number of
	 * slices done against `steps`, and capped below the boundary so the bar never
	 * claims a phase is finished before it is.
	 *
	 * Out of the weights of the phases `phases()` lists at this moment: with `people_shadow` off they add up to
	 * 100, so the percent is the sum itself, as it always was; with it on, `record` adds its weight, and the bar
	 * reaches 99 only at the end of `record`. A run left at `record` once the setting was turned off is
	 * finishing: 99.
	 *
	 * @param array $state Sync state.
	 * @return int 0-100.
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
		$fraction = min( 0.9, $complete / $steps );

		return (int) min( 99, round( ( $done + ( $phases[ $phase ]['weight'] * $fraction ) ) * 100 / $total ) );
	}

	/**
	 * A live one-line summary of what the current phase has achieved so far.
	 *
	 * @param string $phase Current phase.
	 * @param array  $stats Running statistics.
	 * @param array  $state The run's state, for the record phase's progress (`$state['record']`).
	 * @return string
	 */
	private static function phase_detail( $phase, array $stats, array $state = array() ) {
		$get = static function ( $key ) use ( $stats ) {
			return isset( $stats[ $key ] ) ? (int) $stats[ $key ] : 0;
		};

		switch ( $phase ) {
			case 'schema':
				return __( 'Reading each column\'s description…', 'wpcredits-program-manager' );

			case 'lookups':
				return sprintf(
					/* translators: %s: number of linked names read. */
					__( '%s institution and team names read', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'lookups' ) )
				);

			case 'mentors':
				return sprintf(
					/* translators: 1: mentors read, 2: accounts created, 3: accounts linked. */
					__( '%1$s mentors read · %2$s created · %3$s linked', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'mentors_seen' ) ),
					number_format_i18n( $get( 'created' ) ),
					number_format_i18n( $get( 'linked' ) + $get( 'updated' ) )
				);

			case 'revoke':
				return sprintf(
					/* translators: %s: number of mentors whose role was revoked. */
					__( '%s no longer active', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'revoked' ) )
				);

			case 'reports':
				return sprintf(
					/* translators: %s: number of student reports read. */
					__( '%s student reports read', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'students_seen' ) )
				);

			case 'students':
				return __( 'Joining tutors to students by email…', 'wpcredits-program-manager' );

			case 'assign':
				return sprintf(
					/* translators: 1: assignments written, 2: mentors with students. */
					__( '%1$s assignments across %2$s mentors', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'assigned' ) ),
					number_format_i18n( $get( 'mentors_with_students' ) )
				);

			case 'record':
				$fill = isset( $state['record'] ) && is_array( $state['record'] ) ? $state['record'] : array();
				$step = isset( $fill['step'] ) ? (string) $fill['step'] : '';

				if ( 'read' === $step ) {
					$names = array(
						'mentors' => __( 'Mentors', 'wpcredits-program-manager' ),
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
	 * Abandon a stuck run.
	 */
	public static function cancel() {
		$state = get_option( self::OPT_STATE );

		// The deliberate end of the run, so its last error goes with it: left, a stop's sentence would
		// still ask for Run anyway with no run to press it on (1.123.58).
		delete_option( self::OPT_STATE );
		delete_option( self::OPT_ERROR );
		delete_option( self::OPT_LOCK );
		wp_clear_scheduled_hook( self::CRON_TICK );

		// A run canceled in its record phase leaves no staged page or plan behind, and lets go of the fill's lock when
		// it holds it (People R1, A17a). A state without `record` asks nothing.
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
	 * Asked at the top of the tick and the daily start, as `WPCPM_Students_Sync` asks it: while the record is frozen, a
	 * run that is going ends itself as a cancel ends it, so a run that started in the moment the freeze was written is
	 * not left "running" for good. A run the count check stopped is left as it is: it is not running, and it waits for
	 * an Administrator after the move.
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
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`, release 2), as
	 * `WPCPM_Students_Sync::site_mode()` asks it: no entry of a run then reads Airtable. False when the reader is not
	 * loaded, for the suites that load this file on its own.
	 *
	 * @return bool
	 */
	private static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Asked at the top of the tick and the daily start, before the freeze, in the freeze's manner: once the site keeps
	 * the record a run that is going ends itself as a cancel ends it, and a run the count check stopped is left as it
	 * is, for the way back.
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
	 * The end of a run's fill that never reached its own end (canceled, started over, or `people_shadow` turned off at
	 * `record`): the mentors' staging cleared, and the fill's lock let go when the run's state holds its token.
	 * `WPCPM_Lock::release()` deletes only the row that still holds that token, so it never frees another fill's lock.
	 * Nothing when the fill is not loaded. The students' staging is the students sync's, and is never touched here.
	 *
	 * Such a fill gets no run row: being canceled, started over or switched off is not an outcome of the fill, and the
	 * move card reads the fill's own ends only.
	 *
	 * @param array $state The run's state.
	 */
	private static function let_go_of_fill( array $state ) {
		if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
			return;
		}

		WPCPM_People_Fill::clear_stage( 'mentors' );

		$token = isset( $state['record']['lock'] ) && is_string( $state['record']['lock'] ) ? $state['record']['lock'] : '';

		if ( '' !== $token ) {
			WPCPM_Lock::release( WPCPM_People_Fill::LOCK, $token );
		}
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
	 * Hold the tick lock through a record slice (section 11, item 161), as `WPCPM_Students_Sync` holds its own: for
	 * the fill's closing time and one `LOCK_TIMEOUT` more, and the run's `touched` stored, so the run reads as moving.
	 * Asked only at the record phase, so a run with `people_shadow` off makes the lock statements it made.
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
	 * any more (the run canceled, or started over as a new run), the slice's own fill is let go of, the mentors'
	 * staging cleared and the fill's lock it holds released. A run still at record (another tick of it took the lock)
	 * keeps its staging.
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
	 * @param int|null $budget Seconds of work to attempt. Defaults to BUDGET.
	 * @return void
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
			return; // Another tick is already working; its progress is what the UI polls.
		}

		$budget   = ( null === $budget ) ? self::BUDGET : max( 1, (int) $budget );
		$deadline = microtime( true ) + $budget;
		$airtable = new WPCPM_Airtable();
		$settings = WPCPM_Settings::get();

		while ( microtime( true ) < $deadline && 'done' !== $state['phase'] ) {
			$phase_before = $state['phase'];

			switch ( $state['phase'] ) {
				case 'schema':
					$result = self::phase_schema( $state, $airtable, $settings );
					break;
				case 'lookups':
					$result = self::phase_lookups( $state, $airtable, $settings );
					break;
				case 'mentors':
					$result = self::phase_mentors( $state, $airtable, $settings );
					break;
				case 'revoke':
					$result = self::phase_revoke( $state, $settings );
					break;
				case 'reports':
					$result = self::phase_reports( $state, $airtable, $settings );
					break;
				case 'students':
					$result = self::phase_students( $state, $airtable, $settings );
					break;
				case 'assign':
					$result = self::phase_assign( $state );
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
				if ( 'record' === $phase_before ) {
					self::let_go_of_lost_record( $state );
				}

				return;
			}

			// Count the slice against its phase so the bar can interpolate, and
			// stamp the clock so a genuinely wedged run can be told apart from a
			// slow one.
			if ( ! isset( $state['steps'][ $phase_before ] ) ) {
				$state['steps'][ $phase_before ] = 0;
			}
			++$state['steps'][ $phase_before ];
			$state['touched'] = time();

			if ( is_wp_error( $result ) ) {
				update_option( self::OPT_ERROR, $result->get_error_message(), false );

				// A refusal the base takes back is waited out, as the students sync waits one out
				// (1.123.58): the tick is booked for after the wait, and the run says once that it
				// waited. A credential error, a configuration error and the count check's stop are not
				// going to take themselves back, so the run waits on them for a person.
				$delay = WPCPM_Students_Sync::retry_delay( $result );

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

				// Keep the state so the run can be resumed once the cause is fixed.
				update_option( self::OPT_STATE, $state, false );
				self::release_lock();

				if ( $delay > 0 && ! wp_next_scheduled( self::CRON_TICK ) ) {
					wp_schedule_single_event( time() + $delay, self::CRON_TICK );
				}

				return;
			}

			update_option( self::OPT_STATE, $state, false );

			// A fill waiting out a refused read (People R1, A17a): the tick ends, its state stored, and the next is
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

		// More to do: hand off to the next tick. The browser poll normally gets
		// there first; this is the fallback for a closed tab.
		if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_TICK );
		}
	}

	/**
	 * The record phase (People R1, A17a): with `people_shadow` on, one slice of the fill of the site's mentor records,
	 * `WPCPM_People_Fill::tick()` for the group `mentors`, its progress in `$state['record']`; the run's outputs were
	 * written at the end of assign, after every mentor's list and the assignment emails, so nothing of the sync waits
	 * for the fill.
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

		$going = WPCPM_People_Fill::tick( 'mentors', $state, $airtable, $deadline );

		if ( ! $going || ( isset( $state['record']['step'] ) && 'done' === $state['record']['step'] ) ) {
			$state['phase'] = 'done';
		}

		return true;
	}

	/**
	 * Phase 0 - read each field's description straight from Airtable.
	 *
	 * One request, and deliberately non-fatal: descriptions are documentation, so
	 * a token without the `schema.bases:read` scope should degrade to the built-in
	 * fallback text rather than stop ninety accounts being provisioned.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return true
	 */
	private static function phase_schema( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$schema = $airtable->fetch_schema();

		if ( is_wp_error( $schema ) ) {
			$state['notices'][] = sprintf(
				/* translators: %s: error message from Airtable. */
				__( 'Could not read field descriptions from Airtable, so the built-in descriptions are being shown instead. Add the "schema.bases:read" scope to the token to use the descriptions written in Airtable. (%s)', 'wpcredits-program-manager' ),
				$schema->get_error_message()
			);
		} else {
			$reports  = isset( $schema[ $settings['reports_table'] ]['fields'] ) ? $schema[ $settings['reports_table'] ]['fields'] : array();
			$students = isset( $schema[ $settings['students_table'] ]['fields'] ) ? $schema[ $settings['students_table'] ]['fields'] : array();

			// Which column holds each table's display value. Kept because a records
			// response never says, and phase_lookups() needs to ask for it by name.
			$primaries = array();
			foreach ( $schema as $table_id => $table ) {
				if ( ! empty( $table['primary'] ) ) {
					$primaries[ $table_id ] = $table['primary'];
				}
			}

			update_option(
				self::OPT_FIELDS,
				array(
					'reports'   => $reports,
					'students'  => $students,
					'primaries' => $primaries,
					// The tables the Mentors table's Country and Languages columns link to, whose
					// names the lookups phase reads for the public list of mentors (1.123.62).
					'directory' => WPCPM_Mentor_Directory::linked_tables( $schema, $settings['mentors_table'], self::fields() ),
					'read'      => time(),
				),
				false
			);

			$described = count( array_filter( array_merge( array_values( $reports ), array_values( $students ) ), 'strlen' ) );

			$state['stats']['described'] = $described;
		}

		$state['phase']  = 'lookups';
		$state['offset'] = null;

		return true;
	}

	/**
	 * Phase 0b - build record ID → name maps for the linked-record fields.
	 *
	 * The REST API returns a linked-record cell as an array of bare record IDs -
	 * `["recXXXXXXXXXXXXXX"]` - not as objects carrying the linked record's name.
	 * Without this phase the mentor page shows raw `rec…` IDs where the
	 * institution and contribution team should be.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return true|WP_Error
	 */
	private static function phase_lookups( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$tables = array(
			'institutions' => array( $settings['institutions_table'], $settings['institutions_name_field'] ),
			'teams'        => array( $settings['teams_table'], $settings['teams_name_field'] ),
		);

		if ( ! isset( $state['lookups'] ) || ! is_array( $state['lookups'] ) ) {
			$state['lookups'] = array();
		}

		$primaries = self::primary_fields();

		foreach ( $tables as $key => $config ) {
			if ( isset( $state['lookups'][ $key ] ) ) {
				continue; // Already read on an earlier tick.
			}

			list( $table, $fallback_field ) = $config;

			// Ask for exactly one column - the table's primary field, whose name
			// comes from the schema when available and from a setting otherwise.
			// An earlier version requested every field and took the first string it
			// found, on the assumption that the primary field is returned first.
			// It is not: that read Institutions → "Current Stage" and Contribution
			// areas → "Students Reports copy", so institutions showed "Confirmed"
			// and teams showed a list of student names.
			$name_field = ! empty( $primaries[ $table ] ) ? $primaries[ $table ] : $fallback_field;

			// The site keeps the record of institutions, so their names are the site's.
			$map     = self::site_names( $table, $settings );
			$records = array();

			if ( is_wp_error( $map ) ) {
				return $map;
			}

			if ( null === $map ) {
				$records = $airtable->fetch_all( $table, array( 'fields' => array( $name_field ) ) );

				if ( is_wp_error( $records ) ) {
					return $records;
				}

				$map = array();

				foreach ( $records as $record ) {
					if ( empty( $record['id'] ) || empty( $record['fields'] ) || ! is_array( $record['fields'] ) ) {
						continue;
					}

					$name = trim( WPCPM_Airtable::flatten( isset( $record['fields'][ $name_field ] ) ? $record['fields'][ $name_field ] : '' ) );

					if ( '' !== $name ) {
						$map[ (string) $record['id'] ] = $name;
					}
				}
			}

			// Airtable silently ignores an unknown field name and returns records
			// with no fields at all, which would otherwise produce an empty map and
			// no explanation.
			if ( empty( $map ) && ! empty( $records ) ) {
				$state['notices'][] = sprintf(
					/* translators: 1: Airtable field name, 2: Airtable table ID. */
					__( 'Read %2$s but found no names in the column "%1$s". Check the name field setting for that table.', 'wpcredits-program-manager' ),
					$name_field,
					$table
				);
			}

			$state['lookups'][ $key ]   = $map;
			$state['stats']['lookups'] += count( $map );

			// Persisted, not just held in the run state: the state option is deleted
			// when the run finishes, and the mentor page needs these maps at render
			// time to resolve any record ID an earlier sync already stored.
			$stored         = get_option( self::OPT_LOOKUPS );
			$stored         = is_array( $stored ) ? $stored : array();
			$stored[ $key ] = $map;
			$stored['read'] = time();
			$stored['v']    = self::LOOKUPS_VERSION;
			update_option( self::OPT_LOOKUPS, $stored, false );

			// One table per slice, so the progress bar moves between them.
			return true;
		}

		// The names behind the Mentors table's Country and Languages links, for the public list of
		// mentors (1.123.62): record ID to name, one table per slice like the two above. They stay
		// in the run's state, which is all that reads them. A table that cannot be read stops
		// nothing: its entry is false, the run says so, and the list of the last whole read stands.
		$stored_fields = get_option( self::OPT_FIELDS );
		$linked        = ( is_array( $stored_fields ) && isset( $stored_fields['directory'] ) && is_array( $stored_fields['directory'] ) ) ? $stored_fields['directory'] : array();

		foreach ( $linked as $answer => $table ) {
			$key = 'directory_' . $answer;

			if ( isset( $state['lookups'][ $key ] ) ) {
				continue;
			}

			$site_map = self::site_names( $table, $settings );

			// The Countries table: the stored map's names, and no read. An
			// empty map is answered as a failed read is, below, so the list of the last whole read stands.
			if ( is_array( $site_map ) ) {
				$state['lookups'][ $key ] = $site_map;

				return true;
			}

			$name_field = ! empty( $primaries[ $table ] ) ? $primaries[ $table ] : '';

			if ( is_wp_error( $site_map ) ) {
				$records = $site_map;
			} else {
				$records = '' === $name_field ? new WP_Error( 'wpcpm_directory_no_primary', __( 'its first column is not known', 'wpcredits-program-manager' ) ) : $airtable->fetch_all( $table, array( 'fields' => array( $name_field ) ) );
			}

			if ( is_wp_error( $records ) ) {
				$state['lookups'][ $key ] = false;
				$state['notices'][]       = sprintf(
					/* translators: 1: Airtable table ID, 2: error message. */
					__( 'The public list of mentors was not updated: the names in the linked table %1$s could not be read (%2$s).', 'wpcredits-program-manager' ),
					$table,
					$records->get_error_message()
				);

				return true;
			}

			$map = array();

			foreach ( $records as $record ) {
				$name = ( isset( $record['id'], $record['fields'][ $name_field ] ) ) ? trim( WPCPM_Airtable::flatten( $record['fields'][ $name_field ] ) ) : '';

				if ( '' !== $name ) {
					$map[ (string) $record['id'] ] = $name;
				}
			}

			$state['lookups'][ $key ] = $map;

			return true;
		}

		$state['phase']  = 'mentors';
		$state['offset'] = null;

		return true;
	}

	/**
	 * The names a lookup takes from the site and not from the base, or null when it reads the base.
	 *
	 * The site keeps the record of institutions, so nothing reads the Institutions or the Countries table: a
	 * lookup of the Institutions table is the index's names, trimmed, a nameless row left out as a nameless
	 * record is, and a lookup of the Countries table (the public list's Country link) is the stored countries
	 * map's names, and a WP_Error when the site holds no map, so the lookup is answered as a failed read is and
	 * the public list of the last whole read stands. Every other table is read from the base. Behind
	 * `class_exists()`, so a request that loaded neither class reads the base.
	 *
	 * @param string $table    The Airtable table ID a lookup reads.
	 * @param array  $settings Plugin settings.
	 * @return array<string, string>|WP_Error|null Record ID => name, a WP_Error for an empty countries map,
	 *                                             or null.
	 */
	private static function site_names( $table, array $settings ) {
		if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
			return null;
		}

		$table = trim( (string) $table );
		$rows  = null;

		if ( '' !== $table && isset( $settings['institutions_table'] ) && trim( (string) $settings['institutions_table'] ) === $table ) {
			$rows = WPCPM_Institutions_Index::rows();
		} elseif ( '' !== $table && isset( $settings['countries_table'] ) && trim( (string) $settings['countries_table'] ) === $table && class_exists( 'WPCPM_Countries' ) ) {
			$rows = WPCPM_Countries::all();
		}

		if ( null === $rows ) {
			return null;
		}

		$countries = ! ( isset( $settings['institutions_table'] ) && trim( (string) $settings['institutions_table'] ) === $table );

		if ( $countries && empty( $rows ) ) {
			return new WP_Error( 'wpcpm_no_countries_map', __( 'the site holds no countries map', 'wpcredits-program-manager' ) );
		}

		$map = array();

		foreach ( $rows as $record_id => $row ) {
			$name = is_array( $row ) && isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';

			if ( '' !== $name && self::is_record_id( $record_id ) ) {
				$map[ (string) $record_id ] = $name;
			}
		}

		return $map;
	}

	/**
	 * Primary field names per table ID, as last read from the schema.
	 *
	 * @return array<string, string>
	 */
	public static function primary_fields() {
		$stored = get_option( self::OPT_FIELDS );

		return ( is_array( $stored ) && ! empty( $stored['primaries'] ) ) ? (array) $stored['primaries'] : array();
	}

	/**
	 * Turn a linked-record cell into a comma-separated list of names.
	 *
	 * An ID with no entry in the map is dropped rather than printed: a raw
	 * `recXXXXXXXXXXXXXX` on the page is worse than showing nothing, and the row
	 * then reads as "Not set", which is at least honest.
	 *
	 * @param mixed $value Raw cell value.
	 * @param array $map   Record ID => name.
	 * @return string
	 */
	private static function resolve_links( $value, array $map ) {
		$ids = WPCPM_Airtable::link_ids( $value );

		if ( empty( $ids ) ) {
			// Not a link cell after all - a lookup or plain text field.
			return WPCPM_Airtable::flatten( $value );
		}

		$names = array();

		foreach ( $ids as $id ) {
			if ( isset( $map[ $id ] ) ) {
				$names[] = $map[ $id ];
			}
		}

		return implode( ', ', $names );
	}

	/**
	 * The record ID → name maps: the stored ones, as last read from Airtable, and over them the names of the schools as
	 * the site has them now (1.123.143). No sync has written the stored ones since the site keeps the record, so a school
	 * added on the site was in none of them, and one renamed there had its old name.
	 *
	 * Asked for once a student, so they are put together once and kept while both lists read the same (1.123.186).
	 *
	 * @return array{institutions: array, teams: array}
	 */
	public static function lookups() {
		$stored = WPCPM_Read_Once::option(
			self::OPT_LOOKUPS,
			static function ( $stored ) {
				return $stored;
			}
		);
		$rows   = class_exists( 'WPCPM_Institutions_Index' ) ? WPCPM_Institutions_Index::rows() : array();

		return WPCPM_Read_Once::made(
			'mentors-lookups',
			array( $stored, $rows ),
			static function () use ( $stored, $rows ) {
				return self::maps_of( $stored, $rows );
			}
		);
	}

	/**
	 * `lookups()`, put together.
	 *
	 * @param mixed $stored What the option holds.
	 * @param array $rows   The site's list of institutions, by record ID.
	 * @return array{institutions: array, teams: array}
	 */
	private static function maps_of( $stored, array $rows ) {
		// Maps written by an older, buggier version held the wrong column's values,
		// so they are discarded outright rather than shown.
		if ( is_array( $stored ) && (int) ( isset( $stored['v'] ) ? $stored['v'] : 0 ) !== self::LOOKUPS_VERSION ) {
			$stored = array();
		}

		$schools = ( is_array( $stored ) && ! empty( $stored['institutions'] ) ) ? (array) $stored['institutions'] : array();

		foreach ( $rows as $record_id => $row ) {
			$name = is_array( $row ) && isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';

			if ( '' !== $name ) {
				$schools[ $record_id ] = $name;
			}
		}

		return array(
			'institutions' => $schools,
			'teams'        => ( is_array( $stored ) && ! empty( $stored['teams'] ) ) ? (array) $stored['teams'] : array(),
		);
	}

	/**
	 * One mentor's sponsorship facts, from their Mentors-table cells.
	 *
	 * @param array  $cells   The record's `fields`.
	 * @param array  $fields  `fields()`.
	 * @param int    $user_id The mentor's account, or 0.
	 * @param string $status  The status the row was read under (the sync reads Active mentors only).
	 * @return array `name`, `profile`, `status`, `user_id`, `sponsored` (bool), `wants` (bool), `expertise` (string[]).
	 */
	public static function sponsorship_row( array $cells, array $fields, $user_id, $status ) {
		$cell = static function ( $key ) use ( $cells, $fields ) {
			return isset( $fields[ $key ], $cells[ $fields[ $key ] ] ) ? $cells[ $fields[ $key ] ] : '';
		};

		$expertise = $cell( 'mentor_expertise' );
		$expertise = is_array( $expertise ) ? array_values( array_filter( array_map( 'strval', $expertise ) ) ) : ( '' === trim( (string) $expertise ) ? array() : array( trim( (string) $expertise ) ) );

		return array(
			'name'      => trim( WPCPM_Airtable::flatten( $cell( 'mentor_name' ) ) ),
			'profile'   => trim( WPCPM_Airtable::flatten( $cell( 'mentor_profile' ) ) ),
			'status'    => (string) $status,
			'user_id'   => (int) $user_id,
			'sponsored' => 'Yes' === trim( WPCPM_Airtable::flatten( $cell( 'mentor_sponsored' ) ) ),
			'wants'     => 'Yes' === trim( WPCPM_Airtable::flatten( $cell( 'mentor_wants_sponsor' ) ) ),
			'expertise' => $expertise,
		);
	}

	/**
	 * The sponsorship index, keyed by mentor record ID, or an empty array before the first run.
	 *
	 * @return array[]
	 */
	public static function sponsorship() {
		$stored = get_option( self::OPT_SPONSORSHIP );

		return ( is_array( $stored ) && isset( $stored['rows'] ) && is_array( $stored['rows'] ) ) ? $stored['rows'] : array();
	}

	/**
	 * Whether a string is an Airtable record ID.
	 *
	 * An alias of `WPCPM_Airtable::is_record_id()`, kept for one release. The pattern lived
	 * here first, which meant the whole plugin, the Institutions policy included, was reading a
	 * fact about Airtable off the Mentors sync; the client now owns it and new code calls the
	 * client. Removed with the next major version.
	 *
	 * @param string $value Value to test.
	 * @return bool
	 */
	public static function is_record_id( $value ) {
		return WPCPM_Airtable::is_record_id( $value );
	}

	/**
	 * Resolve a stored value that may still contain record IDs.
	 *
	 * Applied when rendering, not only when syncing. Mentee rows are cached in
	 * user meta, so rows written before linked-record resolution existed still hold
	 * raw IDs - and fixing the sync alone would leave those on screen until someone
	 * happened to re-sync. An ID with no name is dropped rather than printed, so the
	 * row reads "Not set" instead of leaking `recXXXXXXXXXXXXXX`.
	 *
	 * @param string $value Stored value; may be a name, an ID, or a list of either.
	 * @param string $type  Either `institutions` or `teams`.
	 * @return string
	 */
	public static function resolve_stored( $value, $type ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		// Fast path: nothing that looks like an ID, so it is already resolved.
		if ( false === strpos( $value, 'rec' ) ) {
			return $value;
		}

		$lookups = self::lookups();
		$map     = isset( $lookups[ $type ] ) ? $lookups[ $type ] : array();
		$out     = array();

		foreach ( explode( ',', $value ) as $part ) {
			$part = trim( $part );

			if ( '' === $part ) {
				continue;
			}

			if ( ! self::is_record_id( $part ) ) {
				$out[] = $part;
				continue;
			}

			if ( isset( $map[ $part ] ) ) {
				$out[] = $map[ $part ];
			}
		}

		return implode( ', ', $out );
	}

	/**
	 * Whether any mentor's stored students still hold unresolved record IDs.
	 *
	 * Drives the "run a sync" prompt on the Mentors screen.
	 *
	 * @return bool
	 */
	public static function has_unresolved_links() {
		$lookups = self::lookups();

		// With no maps read yet, every linked value is unresolvable by definition.
		if ( empty( $lookups['institutions'] ) && empty( $lookups['teams'] ) ) {
			$mentors = get_users(
				array(
					'role'       => WPCPM_Roles::ROLE_MENTOR,
					'number'     => 1,
					'fields'     => 'ID',
					'meta_query' => array(
						array(
							'key'     => self::META_MENTEES,
							'compare' => 'EXISTS',
						),
					),
				)
			);

			return ! empty( $mentors );
		}

		return false;
	}

	/**
	 * The refusal a sync answers when it has no statuses to filter the base by.
	 *
	 * `formula_in()` turns an empty list into an empty formula, and `fetch_page()` reads an
	 * empty formula as "no filter": a blank status setting does not fetch nobody, it fetches
	 * every row of the table. For the Students Reports table that is an account, a Student role
	 * and an institution stamp for every SPAM and rejected row; for the mentors table, a Mentor
	 * role for everyone who ever applied; and a blanked current-student list on its own revokes
	 * every current student on the next run, because none of them is fetched any more. Each of
	 * those runs would finish with no error recorded. `WPCPM_Settings::save()` puts the default
	 * back when a manager blanks a field; this is for an option stored before that guard, and
	 * it takes the shape of the missing-token refusal so every caller that reports that one
	 * reports this one too.
	 *
	 * @param array $settings      Plugin settings.
	 * @param bool  $mentor_status Whether the caller also filters mentors and so needs `mentor_status`.
	 * @return WP_Error|null Null when the lists are usable.
	 */
	public static function empty_statuses_error( array $settings, $mentor_status = false ) {
		if ( empty( self::tracked_statuses( $settings )['active'] ) ) {
			return new WP_Error( 'wpcpm_no_statuses', __( 'No current student status is set, so a sync would read every row of the Students Reports table as a current student. Tick at least one under "Currently mentoring" in Settings, on the Students on the program card, before syncing.', 'wpcredits-program-manager' ) );
		}

		if ( $mentor_status && '' === trim( isset( $settings['mentor_status'] ) ? (string) $settings['mentor_status'] : '' ) ) {
			return new WP_Error( 'wpcpm_no_statuses', __( 'The mentor status to sync is blank, so a sync would give every row of the mentors table a Mentor account whatever its status. Set it on the Connection tab of WPCredits Program > Settings before syncing.', 'wpcredits-program-manager' ) );
		}

		return null;
	}

	/**
	 * The Airtable statuses this module tracks, split into current and finished.
	 *
	 * A pure reading of the settings: an empty `active` list is returned as empty, not
	 * defaulted, because two other places already refuse it. `WPCPM_Settings::save()` puts the
	 * default back when a manager blanks the field, and both syncs' `start()` refuse to run on
	 * an empty list through `empty_statuses_error()`, since an empty list is an empty formula
	 * and an empty formula fetches the whole table.
	 *
	 * @param array|null $settings Optional settings override.
	 * @return array{active: string[], past: string[], all: string[]}
	 */
	public static function tracked_statuses( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : WPCPM_Settings::get();

		$clean = static function ( $values ) {
			return array_values( array_unique( array_filter( array_map( 'trim', (array) $values ), 'strlen' ) ) );
		};

		$active = $clean( isset( $settings['student_statuses'] ) ? $settings['student_statuses'] : array() );
		$past   = $clean( isset( $settings['past_statuses'] ) ? $settings['past_statuses'] : array() );

		// A status listed in both lists counts as active. A configuration slip
		// should never quietly move a mentor's current student into the archive.
		$past = array_values( array_diff( $past, $active ) );

		return array(
			'active' => $active,
			'past'   => $past,
			'all'    => array_merge( $active, $past ),
		);
	}

	/**
	 * Field descriptions as last read from Airtable.
	 *
	 * @return array{reports: array, students: array}
	 */
	public static function field_meta() {
		$stored = get_option( self::OPT_FIELDS );

		return array(
			'reports'  => ( is_array( $stored ) && ! empty( $stored['reports'] ) ) ? (array) $stored['reports'] : array(),
			'students' => ( is_array( $stored ) && ! empty( $stored['students'] ) ) ? (array) $stored['students'] : array(),
		);
	}

	/**
	 * The description to show for one field.
	 *
	 * Airtable's own description wins whenever the team has written one, with the
	 * fallbacks below used until then.
	 *
	 * Nothing renders these since the Description column was dropped from the
	 * student table in 1.9.0. Kept as a public API - the `wpcpm_field_descriptions`
	 * filter is documented, and the schema read that feeds it is needed anyway for
	 * `primary_fields()`, which is how linked records resolve to names.
	 *
	 * @param string $table Either `reports` or `students`.
	 * @param string $field Airtable field name.
	 * @return string
	 */
	public static function field_description( $table, $field ) {
		$meta   = self::field_meta();
		$stored = isset( $meta[ $table ] ) ? (array) $meta[ $table ] : array();
		$needle = trim( (string) $field );

		// Compared on trimmed names: the Students column is named `Tutor ` with a
		// trailing space, so an exact match against `Tutor` would silently miss
		// the description written in Airtable.
		foreach ( $stored as $name => $description ) {
			if ( '' !== trim( (string) $description ) && trim( (string) $name ) === $needle ) {
				return trim( (string) $description );
			}
		}

		$fallbacks = apply_filters(
			'wpcpm_field_descriptions',
			array(
				'Status'                  => __( 'Where the student currently is in the program.', 'wpcredits-program-manager' ),
				'Email'                   => __( 'The student\'s email address, as recorded in the program. Also what their tutor is matched on.', 'wpcredits-program-manager' ),
				// One row shows both dates, so this covers the pair.
				'Internship Start Date'   => __( 'When the student\'s internship starts and finishes.', 'wpcredits-program-manager' ),
				'Internship End Date'     => __( 'When the student\'s internship finishes.', 'wpcredits-program-manager' ),
				'Tutor'                   => __( 'The teacher at the student\'s institution who supervises their internship.', 'wpcredits-program-manager' ),
				'Educational institution' => __( 'The school or university the student comes from.', 'wpcredits-program-manager' ),
				'WordPress Profile'       => __( 'The student\'s profile on WordPress.org, where their contributions are recorded.', 'wpcredits-program-manager' ),
				'Slack Name'              => __( 'The student\'s handle in the Making WordPress Slack, for contacting them.', 'wpcredits-program-manager' ),
				'Main Contribution Team'  => __( 'The WordPress contributor team the student\'s project belongs to.', 'wpcredits-program-manager' ),
				'Personal Website URL'    => __( 'The website the student built during the program.', 'wpcredits-program-manager' ),
				'Personal link'           => __( 'The student\'s reporting form, prefilled for their record.', 'wpcredits-program-manager' ),
				'50h personal link'       => __( 'The reporting form for the 50-hour track, prefilled for their record.', 'wpcredits-program-manager' ),
			)
		);

		// The Students column is literally named with a trailing space.
		$key = trim( $field );

		return isset( $fallbacks[ $key ] ) ? (string) $fallbacks[ $key ] : '';
	}

	/**
	 * Phase 1 - page through active mentors, provisioning an account for each.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return bool|WP_Error False when the tick lost its lock (`hold_lock()`).
	 */
	private static function phase_mentors( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$fields = self::fields();

		$page = $airtable->fetch_page(
			$settings['mentors_table'],
			array(
				'formula' => $airtable->formula_in( $fields['mentor_status'], array( $settings['mentor_status'] ) ),
				'fields'  => array( $fields['mentor_name'], $fields['mentor_profile'], $fields['mentor_email'], $fields['mentor_status'], $fields['mentor_sponsored'], $fields['mentor_wants_sponsor'], $fields['mentor_expertise'], $fields['mentor_country'], $fields['mentor_languages'] ),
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

			$mentor = array(
				'record_id' => isset( $record['id'] ) ? (string) $record['id'] : '',
				'name'      => trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['mentor_name'] ] ) ? $cells[ $fields['mentor_name'] ] : '' ) ),
				'profile'   => trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['mentor_profile'] ] ) ? $cells[ $fields['mentor_profile'] ] : '' ) ),
				'email'     => trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['mentor_email'] ] ) ? $cells[ $fields['mentor_email'] ] : '' ) ),
			);

			if ( '' === $mentor['record_id'] ) {
				continue;
			}

			++$state['stats']['mentors_seen'];

			$user_id = self::provision_mentor( $mentor, $state );

			$state['mentors'][ $mentor['record_id'] ] = array(
				'user_id' => $user_id,
				'name'    => $mentor['name'],
			);

			$state['sponsorship'][ $mentor['record_id'] ] = self::sponsorship_row( $cells, $fields, $user_id, $settings['mentor_status'] );

			// The mentor's public facts, for the directory's list (1.123.62).
			$state['directory'][ $mentor['record_id'] ] = WPCPM_Mentor_Directory::row(
				$cells,
				$fields,
				array(
					'country'   => isset( $state['lookups']['directory_country'] ) ? $state['lookups']['directory_country'] : null,
					'languages' => isset( $state['lookups']['directory_languages'] ) ? $state['lookups']['directory_languages'] : null,
				)
			);
		}

		$state['offset'] = $page['offset'];

		if ( empty( $page['offset'] ) ) {
			update_option(
				self::OPT_SPONSORSHIP,
				array(
					'v'    => 1,
					'read' => time(),
					'rows' => isset( $state['sponsorship'] ) && is_array( $state['sponsorship'] ) ? $state['sponsorship'] : array(),
				),
				false
			);

			// The public list of active mentors, whole or not at all: stored only here, once the
			// table is read to its end, so a run that stops halfway leaves the last list standing.
			// A list with a country or a language it could not name is not stored either, nor one
			// that misses a mentor the run read: a run begun under an older version and carried on
			// under this one holds no row for the pages the older version read.
			$directory = isset( $state['directory'] ) && is_array( $state['directory'] ) ? $state['directory'] : array();
			$read      = isset( $state['mentors'] ) && is_array( $state['mentors'] ) ? $state['mentors'] : array();

			if ( array() === array_diff_key( $read, $directory ) && WPCPM_Mentor_Directory::complete( $directory ) ) {
				WPCPM_Mentor_Directory::store( $directory );
			}

			unset( $state['directory'] );

			// The whole table is read, so the run knows how many welcomes it would send.
			self::queue_relinked( $state );

			$state['phase']  = 'revoke';
			$state['offset'] = null;
		}

		return true;
	}

	/**
	 * Create or link the WordPress account for one mentor.
	 *
	 * The account half is the shared provisioning step's (1.122.33), which the activation of a mentor
	 * application uses too, so there is one way to make a mentor. That step queues the invitation of an
	 * account it creates and none for one it links (1.123.42): what it says of a linked account is read
	 * here, for the run to queue its welcome (`collect_relinked()`).
	 *
	 * @param array $mentor Mentor data from Airtable.
	 * @param array $state  Sync state, by reference.
	 * @return int User ID, or 0 when the mentor could not be provisioned.
	 */
	private static function provision_mentor( array $mentor, array &$state ) {
		// The state is the step's report, and keeps nobody's list of the accounts it linked: only this
		// mentor's is read below.
		unset( $state['linked_accounts'] );

		$user_id = WPCPM_Mentor_Provision::provision( $mentor, $state );

		if ( ! empty( $state['linked_accounts'] ) && is_array( $state['linked_accounts'] ) ) {
			self::collect_relinked( $state['linked_accounts'], $state );
		}

		unset( $state['linked_accounts'] );

		return $user_id;
	}

	/**
	 * Note which of the accounts the step linked are to be sent the welcome (1.123.42).
	 *
	 * A mentor whose account the sync creates is queued the invitation, which carries the mentor
	 * welcome, with invitation emails on. One whose account already existed was not: it was linked and
	 * given the role, and the Airtable automation that welcomed mentors was the only welcome. So an
	 * account that was not an active mentor before the link (it lacked the Mentor role, or held it
	 * with its active flag at 0) is a candidate, once each time it becomes one, never when a run reads
	 * a mentor who is active on the site already: that includes one a site application made a
	 * mentor, whose invitation the activation queued. The created account's rules apply: nothing
	 * with invitation emails off, and never to an Administrator. A match by username alone is never
	 * linked here (1.123.58): it waits under Needs confirming, and Confirm decides its welcome. An
	 * invitation held already is named and left alone, since the drain would pass it over unheard. The candidates wait in the state, which is stored between the requests of a run, and are
	 * queued when the pass ends (`queue_relinked()`).
	 *
	 * @param array[] $linked What the step said of each account it linked: `user_id`,
	 *                        `was_active_mentor` and `how`.
	 * @param array   $state  Sync state, by reference.
	 */
	private static function collect_relinked( array $linked, array &$state ) {
		if ( ! WPCPM_Settings::get_value( 'send_welcome_email' ) ) {
			return;
		}

		foreach ( $linked as $entry ) {
			$user_id = isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0;

			if ( $user_id <= 0 || ! empty( $entry['was_active_mentor'] ) ) {
				continue;
			}

			$account = get_userdata( $user_id );

			if ( ! $account instanceof WP_User || in_array( WPCPM_Roles::ROLE_ADMIN, (array) $account->roles, true ) ) {
				continue;
			}

			// The drain passes a held invitation over without a word, so it would be counted as sent
			// and never go: named instead, and left as it is, whatever held it.
			if ( WPCPM_Mail::is_held( $user_id ) ) {
				$state['notices'][] = sprintf(
					/* translators: %s: WordPress username. */
					__( 'No invitation was sent to %s: its invitation is held. Send invite or Resend invite for them under Mentors sends it.', 'wpcredits-program-manager' ),
					$account->user_login
				);

				continue;
			}

			if ( ! isset( $state['relink_ids'] ) || ! is_array( $state['relink_ids'] ) ) {
				$state['relink_ids'] = array();
			}

			if ( ! in_array( $user_id, $state['relink_ids'], true ) ) {
				$state['relink_ids'][] = $user_id;
			}
		}
	}

	/**
	 * Queue the welcome of the accounts the run made active mentors, once its pass ends (1.123.42).
	 *
	 * Called when the last page of the Mentors table is read, so the run knows how many there are: all
	 * of them are queued, or, when there are more than `RELINK_INVITE_MAX`, none: each is held (`bulk`)
	 * and one notice, the first of the run, names them. `relinked_invited` counts the accounts queued,
	 * and a notice says how many the queue's lock refused (the fix wave of 1.123.58). Nothing is queued or held when invitation
	 * emails are off by now. The candidates leave the state either way, so a later request cannot
	 * queue them again.
	 *
	 * @param array $state Sync state, by reference.
	 */
	private static function queue_relinked( array &$state ) {
		$ids = isset( $state['relink_ids'] ) && is_array( $state['relink_ids'] ) ? array_values( array_unique( array_map( 'intval', $state['relink_ids'] ) ) ) : array();

		unset( $state['relink_ids'] );

		// Read again: the candidates were noted while the setting was on, and a run lasts minutes. With
		// it off by now, nothing is queued and nothing is held.
		if ( empty( $ids ) || ! WPCPM_Settings::get_value( 'send_welcome_email' ) ) {
			return;
		}

		if ( count( $ids ) > self::RELINK_INVITE_MAX ) {
			$names = array();

			// Held, not dropped: the report of the next run replaces this one, so an account left with
			// no trace would never be welcomed once the Airtable automation is off. The Mentors
			// screen's Accounts tab lists a held account until its own row sends the invitation.
			foreach ( $ids as $user_id ) {
				update_user_meta( $user_id, WPCPM_Mentor_Provision::USER_INVITE_HELD, 'bulk' );

				$account = get_userdata( $user_id );
				$names[] = $account instanceof WP_User ? $account->user_login : (string) $user_id;
			}

			// First among the notices, since the report keeps the first hundred and this is the one
			// that says who is waiting.
			array_unshift(
				$state['notices'],
				sprintf(
					/* translators: 1: how many mentors whose accounts already existed became active in one run, 2: their WordPress usernames, separated by commas. */
					_n(
						'%1$s mentor whose account already existed became active in one run, so none was sent the welcome: %2$s. Its invitation waits: Send invite or Resend invite for them under Mentors sends it.',
						'%1$s mentors whose accounts already existed became active in one run, so none was sent the welcome: %2$s. Their invitations wait: Send invite or Resend invite for each of them under Mentors sends it.',
						count( $ids ),
						'wpcredits-program-manager'
					),
					number_format_i18n( count( $ids ) ),
					implode( ', ', $names )
				)
			);

			return;
		}

		// Counted from what the queue answered (the fix wave of 1.123.58): only an account this run
		// queued is counted, and one the queue's lock refused is named in the run's notices, which say
		// how many to send by hand.
		$queued  = 0;
		$refused = 0;

		foreach ( $ids as $user_id ) {
			$answer = (int) WPCPM_Mail::queue_invite( $user_id );

			if ( WPCPM_Mail::QUEUE_BUSY === $answer ) {
				++$refused;
			} elseif ( 1 === $answer ) {
				++$queued;
			}
		}

		$counted = isset( $state['stats']['relinked_invited'] ) ? (int) $state['stats']['relinked_invited'] : 0;

		$state['stats']['relinked_invited'] = $counted + $queued;

		// First among the notices, as the held welcome's is, since the report keeps the first hundred.
		if ( $refused > 0 ) {
			array_unshift(
				$state['notices'],
				sprintf(
					/* translators: %s: how many invitations could not be queued. */
					_n(
						'%s invitation could not be queued: the queue was busy. Send it under Mentors.',
						'%s invitations could not be queued: the queue was busy. Send them under Mentors.',
						$refused,
						'wpcredits-program-manager'
					),
					number_format_i18n( $refused )
				)
			);
		}
	}

	/**
	 * Phase 2 - handle mentors that are no longer Active in Airtable.
	 *
	 * **The count check comes first** (1.123.58, `WPCPM_Sync_Guard`): a run that read no mentor, or
	 * under half as many as there are accounts linked to a record and marked active, takes nobody's
	 * role. The two counts go on the state (`guard`), the phase stays where it is, and the guard's
	 * error is answered, which `run_tick()` stores as the last error with the state kept.
	 *
	 * @param array $state    Sync state, by reference.
	 * @param array $settings Plugin settings.
	 * @return true|WP_Error
	 */
	private static function phase_revoke( array &$state, array $settings ) {
		// Before any list is deleted here or replaced at assign: while the mentor email has no set yet,
		// the lists the accounts hold now, IDs only, so its first run remembers a mentor this read
		// leaves out (not Active today, or a short read) and does not email them about every student
		// they already have at a later sync. Read once per run: a revoke step run again keeps them.
		if ( ! array_key_exists( 'stored_lists', $state ) && class_exists( 'WPCPM_Mentor_Assigned' ) && ! WPCPM_Mentor_Assigned::has_baseline() ) {
			$state['stored_lists'] = WPCPM_Mentor_Assigned::stored_lists();
		}

		$active_ids = array_keys( is_array( $state['mentors'] ) ? $state['mentors'] : array() );
		$started    = isset( $state['started'] ) ? (int) $state['started'] : 0;

		$check = WPCPM_Sync_Guard::check( 'mentors', count( $active_ids ), self::linked_active(), ! empty( $state['accepted'] ) );

		if ( is_wp_error( $check ) ) {
			$counts         = (array) $check->get_error_data();
			$state['guard'] = array(
				'read'   => (int) $counts['read'],
				'linked' => (int) $counts['linked'],
			);

			return $check;
		}

		// The read set is known and the check passed: a match waiting under Needs confirming whose
		// mentor the base no longer holds is taken off the list, so nobody confirms a mentor who has
		// left (1.123.58). A stopped run, above, reads too little to say so, and removes nothing.
		foreach ( array_keys( WPCPM_Mentor_Provision::unconfirmed() ) as $waiting ) {
			if ( ! in_array( (string) $waiting, $active_ids, true ) ) {
				WPCPM_Mentor_Provision::forget_unconfirmed( (string) $waiting );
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

		foreach ( $linked as $entry ) {
			// Through `WPCPM_Roles::id_of()`, as the students sync's twin is: an `'ID'` query can answer
			// `stdClass` rows, and core reads a row object's meta as nothing, so every linked account
			// would be skipped and no mentor who left would lose the role.
			$user_id = WPCPM_Roles::id_of( $entry );

			if ( $user_id <= 0 ) {
				continue;
			}

			$record_id = (string) get_user_meta( $user_id, self::META_RECORD_ID, true );

			if ( '' === $record_id || in_array( $record_id, $active_ids, true ) ) {
				continue;
			}

			// A mentor an activation is holding (1.122.33), passed by in two cases. It holds
			// `USER_ROW_PENDING`: its Mentors row is not written yet, so the row Airtable has is not
			// Active, or not there. Or its `USER_ACTIVATED_AT` is at or after this run's start: the
			// activation stamps it when it makes the account a mentor and again whenever it writes the
			// row, or finds it linked, just before the wait ends, so the row, or the Status set back,
			// reached Airtable after this run read the table. The next run reads the row and decides.
			$activated = (int) get_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, true );

			if ( '' !== (string) get_user_meta( $user_id, WPCPM_Mentor_Provision::USER_ROW_PENDING, true ) || ( $started > 0 && $activated >= $started ) ) {
				continue;
			}

			// A mentor changed on the site after the move, stamped by the way back, is kept whole until its stamp is
			// cleared: its active flag, its list of students and its role stay, and one notice names it, by its login.
			// No count is added to the report. When the switch's class is not loaded, no account is kept.
			if ( class_exists( 'WPCPM_People_Switch' ) && '' !== (string) get_user_meta( $user_id, WPCPM_People_Switch::META_KEPT, true ) ) {
				$kept_user = new WP_User( $user_id );

				$state['notices'][] = sprintf(
					/* translators: %s: the account's login. */
					__( '"%s" kept: changed on the site after the move.', 'wpcredits-program-manager' ),
					'' !== (string) $kept_user->user_login ? (string) $kept_user->user_login : (string) $user_id
				);

				continue;
			}

			update_user_meta( $user_id, self::META_ACTIVE, 0 );
			// Their student list is no longer theirs to see.
			delete_user_meta( $user_id, self::META_MENTEES );

			if ( 'revoke' === $settings['on_inactive'] ) {
				$user = new WP_User( $user_id );

				// Never touch an administrator's roles, and never delete an account.
				if ( ! in_array( WPCPM_Roles::ROLE_ADMIN, (array) $user->roles, true )
					&& in_array( WPCPM_Roles::ROLE_MENTOR, (array) $user->roles, true ) ) {
					$user->remove_role( WPCPM_Roles::ROLE_MENTOR );

					if ( empty( $user->roles ) ) {
						$user->set_role( 'subscriber' );
					}

					++$state['stats']['revoked'];
				}
			}
		}

		$state['phase']  = 'reports';
		$state['offset'] = null;

		return true;
	}

	/**
	 * Phase 3 - page through the student reports that belong to the program.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return bool|WP_Error False when the tick lost its lock (`hold_lock()`).
	 */
	private static function phase_reports( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$fields = self::fields();

		$wanted = array(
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
			$fields['report_hours'],
			$fields['report_link'],
			$fields['report_link_50h'],
			$fields['report_link_dev'],
		);

		$statuses = self::tracked_statuses( $settings );

		$page = $airtable->fetch_page(
			$settings['reports_table'],
			array(
				// Current and finished students in one pass: the mentor page shows
				// both, in separate sections.
				'formula' => $airtable->formula_in( $fields['report_status'], $statuses['all'] ),
				'fields'  => $wanted,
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

			$mentor_ids = WPCPM_Airtable::link_ids( isset( $cells[ $fields['report_mentor'] ] ) ? $cells[ $fields['report_mentor'] ] : array() );

			if ( empty( $mentor_ids ) ) {
				++$state['stats']['unassigned'];
				continue;
			}

			$status  = WPCPM_Airtable::flatten( isset( $cells[ $fields['report_status'] ] ) ? $cells[ $fields['report_status'] ] : '' );
			$profile = WPCPM_Airtable::flatten( isset( $cells[ $fields['report_profile'] ] ) ? $cells[ $fields['report_profile'] ] : '' );
			$email   = WPCPM_Airtable::flatten( isset( $cells[ $fields['report_email'] ] ) ? $cells[ $fields['report_email'] ] : '' );

			// Each track has its own reporting form. All three formula fields are always
			// populated, so the status is what decides which one is the student's real link.
			$track = WPCPM_Program::track( $status );
			$key   = $fields[ self::link_field( $track ) ];
			$link  = WPCPM_Airtable::flatten( isset( $cells[ $key ] ) ? $cells[ $key ] : '' );

			$row = array(
				'record_id'      => isset( $record['id'] ) ? (string) $record['id'] : '',
				'name'           => trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['report_name'] ] ) ? $cells[ $fields['report_name'] ] : '' ) ),
				'email'          => $email,
				'email_key'      => strtolower( trim( $email ) ),
				'status'         => $status,
				'is_past'        => in_array( $status, $statuses['past'], true ),
				'start'          => WPCPM_Airtable::flatten( isset( $cells[ $fields['report_start'] ] ) ? $cells[ $fields['report_start'] ] : '' ),
				'end'            => WPCPM_Airtable::flatten( isset( $cells[ $fields['report_end'] ] ) ? $cells[ $fields['report_end'] ] : '' ),
				// Linked records: resolved through the maps built in phase_lookups(),
				// because the API sends only record IDs here.
				'institution'    => self::resolve_links(
					isset( $cells[ $fields['report_instituton'] ] ) ? $cells[ $fields['report_instituton'] ] : '',
					isset( $state['lookups']['institutions'] ) ? (array) $state['lookups']['institutions'] : array()
				),
				'profile'        => $profile,
				'username'       => self::wporg_username( $profile ),
				'slack'          => WPCPM_Airtable::flatten( isset( $cells[ $fields['report_slack'] ] ) ? $cells[ $fields['report_slack'] ] : '' ),
				'team'           => self::resolve_links(
					isset( $cells[ $fields['report_team'] ] ) ? $cells[ $fields['report_team'] ] : '',
					isset( $state['lookups']['teams'] ) ? (array) $state['lookups']['teams'] : array()
				),
				'website'        => WPCPM_Airtable::flatten( isset( $cells[ $fields['report_website'] ] ) ? $cells[ $fields['report_website'] ] : '' ),
				'hours'          => WPCPM_Airtable::flatten( isset( $cells[ $fields['report_hours'] ] ) ? $cells[ $fields['report_hours'] ] : '' ),
				'link'           => $link,
				'tutor'          => '',
				// Joined from the Students table below, by email.
				'field_of_study' => '',
				'accessibility'  => '',
				'mentor_ids'     => $mentor_ids,
			);

			$state['reports'][] = $row;

			// The report row's own institution record, beside the row and not on it, for the assign
			// step's comparison only: the row is what a mentor's list stores.
			$state['report_schools'][ $row['record_id'] ] = self::first_link( isset( $cells[ $fields['report_instituton'] ] ) ? $cells[ $fields['report_instituton'] ] : array() );

			if ( $row['is_past'] ) {
				++$state['stats']['past_seen'];
			} else {
				++$state['stats']['students_seen'];
			}
		}

		$state['offset'] = $page['offset'];

		if ( empty( $page['offset'] ) ) {
			$state['phase']  = 'students';
			$state['offset'] = null;
		}

		return true;
	}

	/**
	 * Phase 4 - build an email → tutor map from the Students table.
	 *
	 * Tutor lives only on Students, while every other field the mentor page shows
	 * lives on Students Reports, so the two have to be joined on email. The whole
	 * table is read rather than the In-Sensei slice: a report and its student
	 * record can disagree about status, and a mismatch should not silently cost
	 * the mentor the tutor's name.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return bool|WP_Error False when the tick lost its lock (`hold_lock()`).
	 */
	private static function phase_students( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		$fields = self::fields();

		$page = $airtable->fetch_page(
			$settings['students_table'],
			array(
				'fields' => array(
					$fields['student_email'],
					$fields['student_tutor'],
					$fields['student_tutors'],
					$fields['student_study'],
					$fields['student_access'],
					$fields['student_institution'],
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

		foreach ( $page['records'] as $record ) {
			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();
			$email = strtolower( trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['student_email'] ] ) ? $cells[ $fields['student_email'] ] : '' ) ) );

			if ( '' === $email ) {
				continue;
			}

			$tutor = trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['student_tutor'] ] ) ? $cells[ $fields['student_tutor'] ] : '' ) );

			if ( '' === $tutor ) {
				// Fall back to the linked Tutors table when the text field is blank.
				$tutor = trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['student_tutors'] ] ) ? $cells[ $fields['student_tutors'] ] : '' ) );
			}

			if ( '' !== $tutor ) {
				$state['tutors'][ $email ] = $tutor;
			}

			// Parallel maps rather than more keys on the tutor map, so a run already in
			// flight when this shipped keeps working: a missing key just reads as absent.
			$study = trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['student_study'] ] ) ? $cells[ $fields['student_study'] ] : '' ) );

			if ( '' !== $study ) {
				$state['study'][ $email ] = $study;
			}

			$access = trim( WPCPM_Airtable::flatten( isset( $cells[ $fields['student_access'] ] ) ? $cells[ $fields['student_access'] ] : '' ) );

			if ( '' !== $access ) {
				$state['access'][ $email ] = $access;
			}

			$state['schools'][ $email ][ self::first_link( isset( $cells[ $fields['student_institution'] ] ) ? $cells[ $fields['student_institution'] ] : array() ) ] = true;
		}

		$state['offset'] = $page['offset'];

		if ( empty( $page['offset'] ) ) {
			$state['phase']  = 'assign';
			$state['offset'] = null;
		}

		return true;
	}

	/**
	 * The first record ID of a link cell, or ''.
	 *
	 * @param mixed $value The cell.
	 * @return string
	 */
	private static function first_link( $value ) {
		$ids = WPCPM_Airtable::link_ids( $value );

		return ( ! empty( $ids ) && self::is_record_id( $ids[0] ) ) ? trim( (string) $ids[0] ) : '';
	}

	/**
	 * Whether a report row's address is one the students sync files as a conflict
	 * (`WPCPM_Students_Sync::join_students_rows()`): its Students rows name more than one institution
	 * between them, or name one, and the report row names another.
	 *
	 * Read from two email- and record-keyed maps the read steps fill as they go: `schools`, the
	 * institutions an address's Students rows name ('' for a row naming none), and `report_schools`,
	 * each report row's own. A run that began before they were kept has neither, and nothing reads as
	 * a conflict.
	 *
	 * @param array $state Sync state.
	 * @param array $row   A report row.
	 * @return bool
	 */
	private static function schools_conflict( array $state, array $row ) {
		$key = isset( $row['email_key'] ) ? (string) $row['email_key'] : '';

		if ( '' === $key || ! isset( $state['schools'][ $key ] ) || ! is_array( $state['schools'][ $key ] ) ) {
			return false;
		}

		$schools = array_map( 'strval', array_keys( $state['schools'][ $key ] ) );

		if ( count( $schools ) > 1 ) {
			return true;
		}

		$id     = isset( $row['record_id'] ) ? (string) $row['record_id'] : '';
		$report = isset( $state['report_schools'][ $id ] ) ? (string) $state['report_schools'][ $id ] : '';

		return self::is_record_id( $schools[0] ) && self::is_record_id( $report ) && $schools[0] !== $report;
	}

	/**
	 * Phase 5 - group the reports by mentor and write them to user meta.
	 *
	 * **With `people_shadow` on, the run's outputs are written here, before the record phase** (`write_outputs()`,
	 * People R1, A17a): after every mentor's list, its counts and its time, after `WPCPM_Mentor_Assigned::run()` and
	 * after the notices its answer adds, so neither the lists nor the assignment emails nor the report wait for the
	 * fill. The slice that does the step then marks them due (`outputs_at`, the moment they are stamped with) and ends;
	 * the slice after it writes them, marks them written (`outputs`) and moves the run to `record`. Two slices, so a
	 * tick that dies on the way never writes the lists or asks for the emails again to reach them: resumed with the
	 * mark due and not written, the run writes them all again from the state as stored, with the same moment, so each
	 * is written with the value it had. Once written, `finish()` leaves them. With the setting off the step ends at
	 * `done` and `finish()` writes them, as it always did.
	 *
	 * @param array $state Sync state, by reference.
	 * @return true
	 */
	private static function phase_assign( array &$state ) {
		// The outputs the step marked due: written now, whether the setting is still on or not.
		if ( ! empty( $state['outputs_at'] ) ) {
			// Refused while the record is frozen: the run was ended, its lock let go, so the tick stops at its next hold
			// of the lock and writes nothing.
			if ( ! self::write_outputs( $state ) ) {
				return true;
			}

			$state['phase'] = self::shadow_on() ? 'record' : 'done';

			return true;
		}

		$by_mentor = array();

		foreach ( (array) $state['reports'] as $row ) {
			// An address whose Students side and report row name different schools, or whose Students
			// rows disagree with each other, is not this student's for sure: none of the three is copied,
			// and the mentee row has them empty, as for a student with no Students row.
			if ( ! self::schools_conflict( $state, $row ) ) {
				if ( isset( $state['study'][ $row['email_key'] ] ) ) {
					$row['field_of_study'] = $state['study'][ $row['email_key'] ];
				}

				if ( isset( $state['access'][ $row['email_key'] ] ) ) {
					$row['accessibility'] = $state['access'][ $row['email_key'] ];
				}

				if ( isset( $state['tutors'][ $row['email_key'] ] ) ) {
					$row['tutor'] = $state['tutors'][ $row['email_key'] ];
				}
			}

			$mentor_ids = $row['mentor_ids'];
			unset( $row['mentor_ids'], $row['email_key'] );

			foreach ( $mentor_ids as $mentor_id ) {
				if ( ! isset( $state['mentors'][ $mentor_id ] ) ) {
					// A student assigned to a mentor who is not Active - real, and
					// worth surfacing rather than dropping on the floor.
					++$state['stats']['orphaned'];
					continue;
				}

				$by_mentor[ $mentor_id ][] = $row;
			}
		}

		// Every mentor of the run, for the email to a mentor about students assigned to them: the rows as built
		// here, before they are slashed for storage, and user ID 0 for a mentor with no account.
		$told_lists = array();

		foreach ( (array) $state['mentors'] as $record_id => $mentor ) {
			$user_id = isset( $mentor['user_id'] ) ? (int) $mentor['user_id'] : 0;
			$rows    = isset( $by_mentor[ $record_id ] ) ? $by_mentor[ $record_id ] : array();

			usort( $rows, array( __CLASS__, 'compare_mentees' ) );

			$told_lists[ $record_id ] = array(
				'user_id' => $user_id,
				'rows'    => $rows,
			);

			if ( ! $user_id ) {
				continue;
			}

			if ( empty( $rows ) ) {
				delete_user_meta( $user_id, self::META_MENTEES );
				delete_user_meta( $user_id, self::META_COUNT );
				delete_user_meta( $user_id, self::META_PAST_COUNT );
			} else {
				$active = 0;
				$past   = 0;
				foreach ( $rows as $row ) {
					if ( ! empty( $row['is_past'] ) ) {
						++$past;
					} else {
						++$active;
					}
				}

				// Slashed: the rows are the base's words, and user meta unslashes what it is handed.
				update_user_meta( $user_id, self::META_MENTEES, wp_slash( $rows ) );
				// Stored separately so the admin list can show count columns without
				// unserializing every mentor's full student array. META_COUNT stays
				// the *current* count, which is what it has always meant.
				update_user_meta( $user_id, self::META_COUNT, $active );
				update_user_meta( $user_id, self::META_PAST_COUNT, $past );

				$state['stats']['assigned'] += count( $rows );
				++$state['stats']['mentors_with_students'];
			}

			update_user_meta( $user_id, self::META_UPDATED, time() );
		}

		// Once, after every list is on its Mentor Report Card, so the card an email opens holds the
		// student. Called again if this step runs again after a fatal: the class remembers what it sent.
		if ( class_exists( 'WPCPM_Mentor_Assigned' ) ) {
			$answer = WPCPM_Mentor_Assigned::run(
				$told_lists,
				array(
					'by_hand' => ! empty( $state['by_hand'] ),
					'alive'   => static function () {
						return self::hold_lock();
					},
					// The lists before this run touched them, for the first run only. A state from before
					// this key (a run in flight at the deploy) hands nothing, as before.
					'known'   => isset( $state['stored_lists'] ) && is_array( $state['stored_lists'] ) ? $state['stored_lists'] : array(),
					// The run's start, the same at every tick of it: the ceiling counts across this
					// step run again.
					'run'     => isset( $state['started'] ) ? (int) $state['started'] : 0,
				)
			);

			// The answer's count for the run holds every email this sync has had accepted, so this
			// step run again after a fatal does not lose the ones its earlier call sent. An answer
			// without it (nothing was sent: the seed, the brake, the switch off) adds its own count.
			$state['stats']['told'] = isset( $answer['run_sent'] )
				? (int) $answer['run_sent']
				: ( isset( $state['stats']['told'] ) ? (int) $state['stats']['told'] : 0 ) + (int) $answer['told'];

			// A set that could not be saved: the next sync tries again. An answer from before this key
			// has none.
			if ( ! empty( $answer['unsaved'] ) ) {
				$state['notices'][] = __( 'The site could not save its record of the students mentors have been emailed about, so the next sync tries again. Leave "Email a mentor when a student is assigned to them", in Settings under Who is emailed, as it is until a sync ends without this line.', 'wpcredits-program-manager' );
			}

			if ( ! empty( $answer['seeded'] ) ) {
				$state['notices'][] = __( 'The site now remembers who is on every mentor\'s list. Nobody was emailed about students already there.', 'wpcredits-program-manager' );
			}

			if ( $answer['waiting'] > 0 ) {
				$state['notices'][] = sprintf(
					/* translators: %d: a number of mentors. */
					_n( '%d more mentor has students assigned and is emailed at the next sync.', '%d more mentors have students assigned and are emailed at the next sync.', (int) $answer['waiting'], 'wpcredits-program-manager' ),
					(int) $answer['waiting']
				);
			}

			if ( $answer['failed'] > 0 ) {
				$state['notices'][] = sprintf(
					/* translators: %d: a number of mentors. */
					_n( '%d mentor could not be emailed about students assigned to them; the next sync tries again.', '%d mentors could not be emailed about students assigned to them; the next sync tries again.', (int) $answer['failed'], 'wpcredits-program-manager' ),
					(int) $answer['failed']
				);
			}

			if ( $answer['braked'] > 0 ) {
				$state['notices'][] = sprintf(
					/* translators: 1: a number of mentors, 2: how many mentors one sync emails at most. */
					__( '%1$d mentors would have been emailed about students assigned to them at once, more than half of the mentors who have students, so nobody was emailed. If the assignments are real, start a mentors sync by hand: each sync started by hand emails up to %2$d mentors, so start another until none wait. If they are not, switch "Email a mentor when a student is assigned to them" off, in Settings under Who is emailed, run a sync and switch it on again: nobody is emailed about them.', 'wpcredits-program-manager' ),
					(int) $answer['braked'],
					(int) WPCPM_Mentor_Assigned::MAX_EMAILS
				);
			}
		}

		if ( self::shadow_on() ) {
			$state['outputs_at'] = time();

			return true;
		}

		$state['phase'] = 'done';

		return true;
	}

	/**
	 * Sort mentees by internship end date, soonest first, then by name.
	 *
	 * Rows with no end date sort last - an unknown date is not an urgent one.
	 *
	 * @param array $a First row.
	 * @param array $b Second row.
	 * @return int
	 */
	public static function compare_mentees( $a, $b ) {
		$a_past = ! empty( $a['is_past'] );
		$b_past = ! empty( $b['is_past'] );

		// Current students first, so the stored order already matches the page.
		if ( $a_past !== $b_past ) {
			return $a_past ? 1 : -1;
		}

		$a_end = isset( $a['end'] ) ? (string) $a['end'] : '';
		$b_end = isset( $b['end'] ) ? (string) $b['end'] : '';

		if ( ( '' === $a_end ) !== ( '' === $b_end ) ) {
			return ( '' === $a_end ) ? 1 : -1;
		}

		if ( $a_end !== $b_end ) {
			// Current students by soonest deadline; finished students by most
			// recently finished, which is the useful end of each list.
			return $a_past ? strcmp( $b_end, $a_end ) : strcmp( $a_end, $b_end );
		}

		return strcasecmp(
			isset( $a['name'] ) ? $a['name'] : '',
			isset( $b['name'] ) ? $b['name'] : ''
		);
	}

	/**
	 * End the run: its outputs written, unless the end of assign wrote them already (`people_shadow` on,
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
	 * Write what a run leaves for everyone else to read: the run summary, the cleared last error and the last-run
	 * time. Once per run, whichever reaches it first: the end of assign with `people_shadow` on, else `finish()`.
	 * `$state['outputs']` marks that it ran, and is all it changes on the state: the rest is read from a copy, so a
	 * run resumed before its state was stored writes them again from the same state. The summary's end and the
	 * last-run time are the moment the outputs were marked due (`outputs_at`) where the end of assign marked one, else
	 * the clock read at each write, as they always were.
	 *
	 * **Why the mark is stored a slice before the writes** (`phase_assign()`): a run that dies between the mark and
	 * the writes, or in the middle of them, is resumed with the mark and no `outputs`, so it writes them once more,
	 * whole, with the mark's moment and from the state as stored, which gives every output the value it had; and it
	 * never writes the lists or asks for the assignment emails a second time to reach them.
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
		$report = array(
			'stats'    => isset( $state['stats'] ) ? $state['stats'] : self::empty_stats(),
			'notices'  => isset( $state['notices'] ) ? array_slice( (array) $state['notices'], 0, 100 ) : array(),
			'started'  => isset( $state['started'] ) ? (int) $state['started'] : 0,
			'finished' => null === $now ? time() : $now,
		);

		update_option( self::OPT_REPORT, $report, false );
		// A run that got here got past whatever refusal it waited out on the way: the report's notice
		// says so, and the last error is for a run that stopped (1.123.58).
		delete_option( self::OPT_ERROR );
		update_option( self::OPT_LAST, null === $now ? time() : $now, false );
	}

	/**
	 * A zeroed statistics array.
	 *
	 * @return array<string, int>
	 */
	public static function empty_stats() {
		return array(
			'described'             => 0,
			'lookups'               => 0,
			'mentors_seen'          => 0,
			'created'               => 0,
			'linked'                => 0,
			'updated'               => 0,
			'invited'               => 0,
			'relinked_invited'      => 0,
			'revoked'               => 0,
			'skipped'               => 0,
			'conflicts'             => 0,
			'students_seen'         => 0,
			'past_seen'             => 0,
			'assigned'              => 0,
			'unassigned'            => 0,
			'orphaned'              => 0,
			'mentors_with_students' => 0,
			'told'                  => 0,
		);
	}

	/**
	 * Reduce a WordPress.org profile reference to its username.
	 *
	 * The Airtable column is free text and in practice holds full URLs, bare
	 * usernames, `@handles`, URLs ending in `/profile/`, the address of the page where a person edits their
	 * profile, `http://` variants and at least one misspelled host, so every shape collapses to the last path
	 * segment that is not a page of the profile, rather than being parsed strictly.
	 *
	 * @param string $raw Raw profile value.
	 * @return string Lowercased username, or an empty string.
	 */
	public static function wporg_username( $raw ) {
		$value = trim( (string) $raw );

		if ( '' === $value ) {
			return '';
		}

		$value = trim( $value, " \t\n\r\0\x0B<>" );
		$value = ltrim( $value, '@' );

		// Drop the scheme, then any query string or fragment.
		$value = preg_replace( '#^[a-z][a-z0-9+.\-]*://#i', '', $value );
		$value = preg_split( '/[?#]/', $value )[0];

		if ( false !== strpos( $value, '/' ) ) {
			// The page where a person edits their profile or settings, "/profile/edit/group/1/", is no username, nor is what follows.
			$value = preg_replace( '#(?:(?:^|/)profile/edit|/settings)(?:/.*)?$#i', '', $value );
			$parts = array_values( array_filter( explode( '/', $value ), 'strlen' ) );

			// The first segment is the host when it looks like a domain.
			if ( ! empty( $parts ) && false !== strpos( $parts[0], '.' ) ) {
				array_shift( $parts );
			}

			// Trailing BuddyPress components are not part of the username.
			$parts = array_values(
				array_diff( $parts, array( 'profile', 'profiles', 'activity', 'badges', 'notifications', 'messages' ) )
			);

			$value = empty( $parts ) ? '' : end( $parts );
		}

		// WordPress.org usernames allow letters, numbers, dashes, dots, underscores.
		$value = preg_replace( '/[^A-Za-z0-9._\-]/', '', $value );

		return strtolower( $value );
	}

	/**
	 * The username a person typed to look someone up by, or an empty string when what they typed is not one.
	 *
	 * `wporg_username()` reads a profile reference that is known to be one and drops what a username cannot
	 * hold, so a name typed in its place comes back as somebody else's login: a name whose first letter is
	 * accented comes back as the login without that letter. A lookup tries what was typed as a username only
	 * when it is one whole: a username, an @handle, or a WordPress.org profile address (with or without its
	 * host) that has the username as a whole segment. A name with a letter a username cannot hold, or an
	 * address whose username segment holds one, is none.
	 *
	 * @param mixed $raw What was typed.
	 * @return string The lowercased username, or an empty string.
	 */
	public static function typed_username( $raw ) {
		$typed = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		$login = self::wporg_username( $typed );

		if ( '' === $login ) {
			return '';
		}

		if ( strtolower( ltrim( $typed, '@' ) ) === $login ) {
			return $login;
		}

		return 1 === preg_match( '#(?:^|/)@?' . preg_quote( $login, '#' ) . '(?:[/?\#]|$)#i', $typed ) ? $login : '';
	}

	/**
	 * Send one mentor their login invitation.
	 *
	 * An account that does not exist or does not hold the Mentor role is refused here. Then the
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

		if ( ! in_array( WPCPM_Roles::ROLE_MENTOR, (array) $user->roles, true ) ) {
			return new WP_Error( 'wpcpm_not_mentor', __( 'That account does not hold the Mentor role.', 'wpcredits-program-manager' ) );
		}

		return WPCPM_Mail::send_invite_now( $user );
	}
}
