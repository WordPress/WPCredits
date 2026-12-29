<?php
/**
 * Institutions module - Airtable sync.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the Institutions and Countries tables into the site's own copies and keeps the
 * agreement gate in step with them.
 *
 * Built on the same resumable, budgeted cron machinery as the Students sync, and shaped
 * like it on purpose: the state option, the phase table, the lock, the tick budget and the
 * progress payload are the same, so a reader who knows one knows the other. The work is
 * far smaller (106 records, two pages) but it still leaves the site, and a run that cannot
 * be resumed is a run that fails on the one pass where the API is slow.
 *
 * Four phases. `countries` refreshes the routing map, first, because the records phase
 * names each institution's country through it. `records` reads the Institutions table with
 * an explicit column list, writes `WPCPM_Institutions_Index` in one go, gives each school new to
 * it the Administrator of its country's area (`assign_new()`, 1.123.84), then rebuilds every
 * `wpcpm_agreement_<record>` option from what the base says (T12 in the design). `provision`
 * creates the one account an institution starts with from its `Contact Email`, and only for
 * an institution with no membership history at all. `revoke` closes the gate and detaches
 * the members of every institution that has left the pipeline.
 */
class WPCPM_Institutions_Sync {

	/**
	 * The recurring run.
	 *
	 * Both the constant and the hook keep the word `daily` although the run has not been daily
	 * since 1.98.2. The string is what WordPress stored in the cron array on every site already
	 * running this, and renaming it would leave that event behind with nothing listening to it -
	 * a sync that never fires and no error to say so. The students sync's `CRON_AUTO` carries the
	 * same scar for the same reason.
	 */
	const CRON_DAILY = 'wpcpm_institutions_sync_daily';

	const CRON_TICK = 'wpcpm_institutions_sync_tick';

	const OPT_STATE  = 'wpcpm_institutions_state';
	const OPT_REPORT = 'wpcpm_institutions_report';
	const OPT_LAST   = 'wpcpm_institutions_last_sync';
	const OPT_ERROR  = 'wpcpm_institutions_last_error';
	const OPT_LOCK   = 'wpcpm_institutions_lock';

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
	 * Minutes into the three-hour cycle this sync runs at.
	 *
	 * Since 1.98.2 every Airtable sync shares one recurrence
	 * (`WPCPM_Students_Sync::EVERY_THREE_HOURS`), so the offset is the whole of what keeps two of
	 * them out of the same WP-Cron request and off the same Airtable rate limit: the students run
	 * takes +0:30, the mentors run +1:00 and this one +1:30. Measured from the cycle's own start
	 * rather than from the neighbor before it, so a sync whose event is missing cannot drag the
	 * rest along with it.
	 *
	 * Minutes, not hours: +0:30 and +1:30 are not whole numbers of hours, so one unit has to serve
	 * all three. Not seconds either, and not a constant expression on `MINUTE_IN_SECONDS`: that is
	 * evaluated the first time the class is touched, and a test that loads it before defining the
	 * time constants would fatal there instead of in the method that uses it.
	 */
	const SCHEDULE_OFFSET_MINUTES = 90;

	/**
	 * The arguments the one extra run `read_again_soon()` asks for is scheduled with, on the recurring
	 * run's own hook.
	 *
	 * An event with none would be the recurring run's twin: `schedule()` reads the hook's next event to
	 * check its recurrence, would find the extra run first, take it for a recurrence gone wrong and clear
	 * both. With its own arguments it is an event of its own, which `wp_next_scheduled()` can be asked
	 * about and `unschedule()` clears by name. `cron_daily()` is handed the word and reads nothing from it.
	 */
	const AGAIN_ARGS = array( 'again' );

	/** Minutes after a patch of the index the extra run comes: past the end of the run that was reading. */
	const AGAIN_MINUTES = 5;

	/**
	 * Agreement options rebuilt per slice, once the index is written.
	 *
	 * Each rebuild is an option write and a post query; twenty-five of them sit well inside
	 * one browser-driven tick and still move the bar between slices.
	 */
	const REBUILD_BATCH = 25;

	/**
	 * Accounts created per slice of the provision phase.
	 *
	 * Small on purpose. Each one is a user insert, a stamp, an audit row and a queued
	 * invitation, and a slice that runs long is a slice the browser poll cannot show the end
	 * of. The pending list lives in the run state, so the next tick carries on where this one
	 * stopped rather than starting the phase again.
	 */
	const PROVISION_BATCH = 5;

	/**
	 * Assignment emails one run sends at most (1.123.84): a school new to the index past these is still
	 * given its area's Administrator, without the email, and the run's report names it.
	 *
	 * A ceiling and not a cadence: a run finds a school or two new in the base, and five is room for a
	 * busy week. What it guards against is the run that finds dozens at once (a table reopened, a filter
	 * taken off a view), which would otherwise be dozens of emails to one person in a minute.
	 */
	const ASSIGN_EMAILS = 5;

	/**
	 * Schools new to the index in one run past which none is assigned (1.123.84).
	 *
	 * Ten new in one read is a busy week; more is a table switched under the setting or an index that was
	 * lost, and every school in it would read as new. Then nobody is assigned, and an Administrator assigns
	 * the schools on their details cards.
	 */
	const ASSIGN_MAX_NEW = 10;

	/**
	 * The `WP_Error` code every refused provisioning carries.
	 *
	 * One code with the reason in its data, rather than a code per reason: callers switch on
	 * `get_error_data()['reason']` against the `BLOCK_` constants, and a caller that only
	 * wants to know whether it worked reads `is_wp_error()` and nothing else.
	 */
	const PROVISION_ERROR = 'wpcpm_provision_refused';

	/*
	 * Why an institution may not be provisioned, in the order `provision_block()` decides
	 * them: the cheap facts from the index first, then the two membership queries, then the
	 * agreement and the account lookup, so most of the expensive questions are only asked
	 * about a row that has passed every free one.
	 *
	 * Membership is asked before the agreement even though it is the dearer question, because
	 * the two answers are not interchangeable: an institution that already has an account is
	 * that whatever its agreement says, and a revocation deletes the gate's option while
	 * leaving the account and the stage exactly where they were.
	 */
	const BLOCK_NOT_INDEXED   = 'not_indexed';
	const BLOCK_NOT_CONFIRMED = 'not_confirmed';
	const BLOCK_NO_EMAIL      = 'no_email';
	const BLOCK_HAS_MEMBER    = 'has_member';
	const BLOCK_FORMER_MEMBER = 'former_member';
	const BLOCK_NO_AGREEMENT  = 'no_agreement';
	const BLOCK_CONFLICT      = 'account_exists';

	/**
	 * The date the consent checkbox joined the Airtable form.
	 *
	 * Every consent-ticked record was created on or after it and none before; the manager
	 * screen's consent report counts rows against it. Recorded here, beside the sync that
	 * stores `created`, so the two are read together.
	 */
	const CONSENT_QUESTION_ADDED = '2026-07-20';

	/**
	 * Phases, in order. See WPCPM_Mentors_Sync::phases() for how the weights are used;
	 * `records` is weighted heavily because it is the phase that pages the base and then
	 * rebuilds an option per institution.
	 *
	 * @return array<string, array{label: string, weight: int, steps: int}>
	 */
	public static function phases() {
		$on_site = WPCPM_Institutions_Index::on_site();

		return array(
			// Once the site keeps the record the countries step reads nothing and only counts the countries the site keeps,
			// so it is the run starting, and the records step reads the site's own list (1.123.102).
			'countries' => array(
				'label'  => $on_site ? __( 'Starting', 'wpcredits-program-manager' ) : __( 'Reading the Countries table', 'wpcredits-program-manager' ),
				'weight' => 15,
				'steps'  => 1,
			),
			'records'   => array(
				'label'  => $on_site ? __( 'Reading the site\'s institutions', 'wpcredits-program-manager' ) : __( 'Reading the Institutions table', 'wpcredits-program-manager' ),
				'weight' => 45,
				'steps'  => 7,
			),
			'provision' => array(
				'label'  => __( 'Creating the institution accounts', 'wpcredits-program-manager' ),
				'weight' => 25,
				// Four slices, not one: the phase creates accounts `PROVISION_BATCH` at a
				// time, and a bar that sat still through all of them would read as a stall.
				'steps'  => 4,
			),
			'revoke'    => array(
				'label'  => __( 'Checking which institutions have left the pipeline', 'wpcredits-program-manager' ),
				'weight' => 15,
				'steps'  => 1,
			),
		);
	}

	/**
	 * The Institutions columns the records phase asks for, keyed by what the row calls them.
	 *
	 * An explicit list, and only ever this list. The table has 45 columns and most of the
	 * rest are prose: the application's "why are you interested" answer, comments, notes,
	 * a department. None of that belongs in an option every manager screen reads. The name
	 * column may be overridden by the `institutions_name_field` setting, as the mentors sync
	 * allows; every other name is pinned by bin/fixtures/institutions-table-fields.json.
	 *
	 * Reading a named column is also the fix for a bug this table has already produced:
	 * `WPCPM_Mentors_Sync::phase_lookups()` once asked for every field and took the first
	 * string it found, on the assumption that the primary field comes first. It does not.
	 * That read Institutions as "Current Stage", and every student's institution rendered
	 * as "Confirmed".
	 *
	 * @return array<string, string>
	 */
	public static function fields() {
		return array(
			'name'             => 'Name',
			'stage'            => 'Current Stage',
			'country'          => 'Country',
			'city'             => 'City',
			'website'          => 'Website',
			'contact_person'   => 'Contact Person',
			'contact_email'    => 'Contact Email',
			'confirmed_on'     => 'Confirmed on',
			'consent'          => 'Privacy Policy Compliance',
			'agr_status'       => 'Agreement Status',
			'agr_kind'         => 'Agreement Kind',
			'agr_accepted_on'  => 'Agreement Accepted On',
			'agr_signed_on'    => 'Agreement Signed On',
			'agr_accepted_by'  => 'Agreement Accepted By',
			'agr_document'     => 'Agreement Document',
			'agr_submitted_on' => 'Agreement Submitted On',
			'agr_template'     => 'Agreement Template Version',
		);
	}

	/**
	 * Register cron hooks.
	 */
	public static function register_cron() {
		add_action( self::CRON_DAILY, array( __CLASS__, 'cron_daily' ) );
		add_action( self::CRON_TICK, array( __CLASS__, 'tick' ) );

		self::schedule();
	}

	/**
	 * Ensure the recurring event exists, on the recurrence and at the offset this version wants.
	 *
	 * **The recurrence is checked, not just the existence**, the way
	 * `WPCPM_Students_Sync::schedule()` has checked its own since the sync moved off daily: an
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
	 * the first run; after that the cadences drift apart on their own.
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
		wp_clear_scheduled_hook( self::CRON_DAILY, self::AGAIN_ARGS );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	/**
	 * On plugin activation: the schedule, and a first read of the Countries table so the
	 * application form and the queue can route before the first sync has run.
	 *
	 * A failed read is not an activation error. The map stays empty, the manager screen
	 * says so, and the first sync fills it. Once the site keeps the record of institutions
	 * (`WPCPM_Institutions_Index::on_site()`), the Countries table is not read at all, here as in
	 * the sync: the map stays as last read.
	 */
	public static function activate() {
		self::schedule();

		if ( WPCPM_Settings::is_connected() && ! WPCPM_Institutions_Index::on_site() ) {
			WPCPM_Countries::refresh();
		}
	}

	/**
	 * On plugin deactivation: stop the scheduled work. Options and accounts stay.
	 */
	public static function deactivate() {
		self::unschedule();
	}

	/**
	 * Unix time of the last completed run, 0 when there has not been one.
	 *
	 * @return int
	 */
	public static function last_read() {
		return (int) get_option( self::OPT_LAST, 0 );
	}

	/**
	 * Recurring entry point.
	 */
	public static function cron_daily() {
		if ( ! WPCPM_Settings::get_value( 'auto_sync' ) ) {
			return;
		}

		// A run in progress is left alone, unless it has stalled: the same rule as the
		// students sync, for the same reason. `start()` wipes the state, and a slow run
		// restarted from the top by its own schedule would never finish.
		$progress = self::progress();

		if ( ! empty( $progress['running'] ) && empty( $progress['stalled'] ) ) {
			return;
		}

		self::start();
	}

	/**
	 * Begin a run.
	 *
	 * **One run at a time** (1.123.58): a run that is going and has not stalled is refused, and its
	 * state and its tick lock are left as they were, as `WPCPM_Mentors_Sync::start()` refuses one. A
	 * restart starts from the beginning and lets go of the lock.
	 *
	 * @param bool $run_first_tick Process one slice before returning, for WP-CLI.
	 * @param bool $restart        Start again from the beginning even while a run is going.
	 * @return true|WP_Error `wpcpm_sync_running` while a run is going and not restarted; `wpcpm_not_connected` with no
	 *                       connection while the institutions' record is in Airtable.
	 */
	public static function start( $run_first_tick = false, $restart = false ) {
		if ( ! $restart && self::is_going() ) {
			return new WP_Error( 'wpcpm_sync_running', __( 'A sync is already running.', 'wpcredits-program-manager' ) );
		}

		// Once the site keeps the record a run reads nothing from Airtable, so it needs no connection.
		if ( ! WPCPM_Institutions_Index::on_site() && ! WPCPM_Settings::is_connected() ) {
			$error = new WP_Error( 'wpcpm_not_connected', __( 'Add an Airtable Personal Access Token and Base ID before syncing.', 'wpcredits-program-manager' ) );
			update_option( self::OPT_ERROR, $error->get_error_message(), false );

			return $error;
		}

		if ( $restart ) {
			delete_option( self::OPT_LOCK );
		}

		update_option(
			self::OPT_STATE,
			array(
				'phase'     => 'countries',
				'offset'    => null,
				'started'   => time(),
				'touched'   => time(),
				'steps'     => array(),
				// The index rows as they accumulate over the pages, keyed by record ID.
				'rows'      => array(),
				// Drive links, keyed by record ID, kept out of the index on purpose: they
				// belong on the per-institution agreement option and go there through
				// `rebuild()`. Held here only between the page that read them and the
				// slice that rebuilds them.
				'documents' => array(),
				// Set once the index is written; the records phase then rebuilds.
				'indexed'   => false,
				'rebuild'   => array(),
				'stats'     => self::empty_stats(),
				'notices'   => array(),
			),
			false
		);

		delete_option( self::OPT_ERROR );

		if ( ! wp_next_scheduled( self::CRON_TICK ) ) {
			wp_schedule_single_event( time() + 10, self::CRON_TICK );
		}

		if ( $run_first_tick ) {
			self::tick();
		}

		return true;
	}

	/**
	 * Whether a run is in progress.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = get_option( self::OPT_STATE );

		return is_array( $state ) && ! empty( $state['phase'] ) && 'done' !== $state['phase'];
	}

	/**
	 * Whether a run is going and has not stalled (1.123.58): running, and moved on within
	 * `LOCK_TIMEOUT`, the rule `cron_daily()` leaves a run alone by.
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
		delete_option( self::OPT_STATE );
		delete_option( self::OPT_LOCK );
		wp_clear_scheduled_hook( self::CRON_TICK );
	}

	/**
	 * Progress for the admin screen and the AJAX poll.
	 *
	 * The keys are what assets/js/admin.js reads: `running`, `label`, `step_label`,
	 * `percent`, `detail`, `elapsed` and `stalled`; the rest are for the server-rendered
	 * panel and the same for both syncs.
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

		$order   = array_keys( $phases );
		$index   = array_search( $phase, $order, true );
		$index   = ( false === $index ) ? 0 : (int) $index;
		$started = isset( $state['started'] ) ? (int) $state['started'] : 0;
		$touched = isset( $state['touched'] ) ? (int) $state['touched'] : $started;

		return array(
			'running'    => $running,
			'phase'      => $phase,
			'label'      => isset( $phases[ $phase ]['label'] ) && '' !== $phases[ $phase ]['label'] ? $phases[ $phase ]['label'] . '…' : '',
			'detail'     => self::phase_detail( $phase, $stats ),
			'percent'    => self::percent( $state ),
			'step'       => $running ? $index + 1 : count( $order ),
			'step_total' => count( $order ),
			/* translators: 1: current phase number, 2: total number of phases. */
			'step_label' => $running ? sprintf( __( 'Step %1$d of %2$d', 'wpcredits-program-manager' ), $index + 1, count( $order ) ) : '',
			'stats'      => $stats,
			'elapsed'    => $started ? max( 0, time() - $started ) : 0,
			'idle'       => $touched ? max( 0, time() - $touched ) : 0,
			'error'      => (string) get_option( self::OPT_ERROR, '' ),
			'stalled'    => $running && $touched && ( time() - $touched ) > self::LOCK_TIMEOUT,
		);
	}

	/**
	 * Estimated completion percentage.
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
			return 0;
		}

		$done = 0;
		foreach ( $phases as $slug => $config ) {
			if ( $slug === $phase ) {
				break;
			}
			$done += $config['weight'];
		}

		$steps    = max( 1, (int) $phases[ $phase ]['steps'] );
		$complete = isset( $state['steps'][ $phase ] ) ? (int) $state['steps'][ $phase ] : 0;

		return (int) min( 99, round( $done + ( $phases[ $phase ]['weight'] * min( 0.9, $complete / $steps ) ) ) );
	}

	/**
	 * A live summary of the current phase.
	 *
	 * @param string $phase Phase.
	 * @param array  $stats Statistics.
	 * @return string
	 */
	private static function phase_detail( $phase, array $stats ) {
		$get = static function ( $key ) use ( $stats ) {
			return isset( $stats[ $key ] ) ? (int) $stats[ $key ] : 0;
		};

		switch ( $phase ) {
			case 'countries':
				return WPCPM_Institutions_Index::on_site() ? __( 'Counting the countries the site keeps…', 'wpcredits-program-manager' ) : __( 'Reading the country routing map…', 'wpcredits-program-manager' );

			case 'records':
				return sprintf(
					/* translators: 1: institution records read, 2: agreement records rebuilt. */
					__( '%1$s institutions read · %2$s agreement records rebuilt', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'records_seen' ) ),
					number_format_i18n( $get( 'rebuilt' ) )
				);

			case 'provision':
				return sprintf(
					/* translators: 1: accounts created, 2: addresses that already had an account. */
					__( '%1$s accounts created · %2$s addresses already taken', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'provisioned' ) ),
					number_format_i18n( $get( 'conflicts' ) )
				);

			case 'revoke':
				return sprintf(
					/* translators: 1: agreements locked, 2: memberships revoked. */
					__( '%1$s agreements locked · %2$s memberships revoked', 'wpcredits-program-manager' ),
					number_format_i18n( $get( 'locked' ) ),
					number_format_i18n( $get( 'revoked' ) )
				);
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
	 * Release the tick lock: only the row this tick took, so a tick whose lock ran out and was taken
	 * over never lets go of its successor's.
	 */
	private static function release_lock() {
		WPCPM_Lock::release( self::OPT_LOCK, self::$lock_token );

		self::$lock_token = '';
	}

	/**
	 * Whether a tick holds the run's lock at this moment.
	 *
	 * The lock is a row of the options table whose value is the time it runs to (`acquire_lock()`,
	 * `WPCPM_Lock`), held longer after each page of a long read (`hold_lock()`). The tick is another
	 * request, so the row is read in one statement straight from the table (`WPCPM_Lock::until()`),
	 * and never through this request's options cache.
	 *
	 * @return bool
	 */
	public static function lock_held() {
		return WPCPM_Lock::until( self::OPT_LOCK ) > time();
	}

	/**
	 * Ask for one more run a few minutes from now, when a tick holds the run's lock at this moment.
	 *
	 * For a row of the index patched on the site (`WPCPM_Institutions_Index::patch()`) once Airtable has
	 * taken the change: the records phase writes the whole index from what it read of the base, and a
	 * tick that read the table before the patch writes the old values after it, which would stand until
	 * the next three-hour run. One more run, `AGAIN_MINUTES` later on the recurring run's hook, reads the
	 * change from the base, so the site heals in minutes. Only one is asked for at a time
	 * (`AGAIN_ARGS`), however many patches are made meanwhile; the run is the recurring run's, so it
	 * keeps to the automatic sync setting and leaves a run still in progress alone.
	 *
	 * @return bool Whether a run was asked for.
	 */
	public static function read_again_soon() {
		if ( ! self::lock_held() || false !== wp_next_scheduled( self::CRON_DAILY, self::AGAIN_ARGS ) ) {
			return false;
		}

		return true === wp_schedule_single_event( time() + self::AGAIN_MINUTES * MINUTE_IN_SECONDS, self::CRON_DAILY, self::AGAIN_ARGS );
	}

	/**
	 * Process one slice of work.
	 *
	 * @param int|null $budget Seconds of work to attempt.
	 */
	public static function tick( $budget = null ) {
		$state = get_option( self::OPT_STATE );

		if ( ! is_array( $state ) || empty( $state['phase'] ) || 'done' === $state['phase'] ) {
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
				case 'countries':
					$result = self::phase_countries( $state, $airtable );
					break;
				case 'records':
					$result = self::phase_records( $state, $airtable, $settings );
					break;
				case 'provision':
					$result = self::phase_provision( $state, $settings );
					break;
				case 'revoke':
					$result = self::phase_revoke( $state, $settings );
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
				return;
			}

			if ( ! isset( $state['steps'][ $before ] ) ) {
				$state['steps'][ $before ] = 0;
			}
			++$state['steps'][ $before ];
			$state['touched'] = time();

			if ( is_wp_error( $result ) ) {
				update_option( self::OPT_ERROR, $result->get_error_message(), false );

				// A refusal the base takes back is waited out, as the students sync waits one out
				// (1.123.58): the tick is booked for after the wait, and the run says once that it
				// waited. One that will not take itself back still stops the run for a person.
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

				update_option( self::OPT_STATE, $state, false );
				self::release_lock();

				if ( $delay > 0 && ! wp_next_scheduled( self::CRON_TICK ) ) {
					wp_schedule_single_event( time() + $delay, self::CRON_TICK );
				}

				return;
			}

			update_option( self::OPT_STATE, $state, false );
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
	 * Phase 1 - refresh the country routing map.
	 *
	 * First, because the records phase resolves each institution's country name through
	 * it. A failed read stops the run: the same request that could not read Countries is
	 * not going to read Institutions either, and the error is better reported once.
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @return true|WP_Error
	 */
	private static function phase_countries( array &$state, WPCPM_Airtable $airtable ) {
		// Site mode (release 2): the Countries table is not read. The map stays as last read, and the
		// phase counts it and moves on.
		$result = WPCPM_Institutions_Index::on_site() ? true : WPCPM_Countries::refresh( $airtable );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$state['stats']['countries'] = count( WPCPM_Countries::all() );
		$state['phase']              = 'records';
		$state['offset']             = null;

		return true;
	}

	/**
	 * Phase 2 - page through the Institutions table, write the index, rebuild the gate.
	 *
	 * Two halves under one phase key. While `indexed` is false, each slice reads one page
	 * and accumulates rows; the last page writes the index in a single `write()`, so an
	 * error on any page leaves the previous index untouched, and compares it with the index it
	 * replaces to give each school new to it its area's Administrator (`assign_new()`). Once written, each slice
	 * rebuilds `REBUILD_BATCH` agreement options from the columns just read, the Drive link
	 * included, which is how a manager typing `On file` and a link into the grid settles an
	 * institution on the next run (T12).
	 *
	 * @param array          $state    Sync state, by reference.
	 * @param WPCPM_Airtable $airtable Client.
	 * @param array          $settings Plugin settings.
	 * @return bool|WP_Error False when the tick lost its lock (`hold_lock()`).
	 */
	private static function phase_records( array &$state, WPCPM_Airtable $airtable, array $settings ) {
		if ( ! empty( $state['indexed'] ) ) {
			return self::rebuild_slice( $state );
		}

		if ( WPCPM_Institutions_Index::on_site() ) {
			return self::records_from_site( $state );
		}

		$fields = self::fields();

		if ( ! empty( $settings['institutions_name_field'] ) ) {
			$fields['name'] = (string) $settings['institutions_name_field'];
		}

		$page = $airtable->fetch_page(
			$settings['institutions_table'],
			array(
				'fields' => array_values( $fields ),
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
			$record_id = isset( $record['id'] ) ? trim( (string) $record['id'] ) : '';

			if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
				++$state['stats']['skipped'];
				continue;
			}

			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();

			$read = static function ( $key ) use ( $cells, $fields ) {
				return WPCPM_Airtable::flatten( isset( $cells[ $fields[ $key ] ] ) ? $cells[ $fields[ $key ] ] : '' );
			};

			$country_ids = WPCPM_Airtable::link_ids( isset( $cells[ $fields['country'] ] ) ? $cells[ $fields['country'] ] : array() );
			$country     = ( ! empty( $country_ids ) && WPCPM_Mentors_Sync::is_record_id( $country_ids[0] ) ) ? $country_ids[0] : '';
			$document    = trim( $read( 'agr_document' ) );
			$name        = $read( 'name' );

			if ( '' === trim( $name ) ) {
				++$state['stats']['nameless'];
				$state['notices'][] = sprintf(
					/* translators: %s: Airtable record ID. */
					__( 'Record %s has no Name in Airtable. It is in the pipeline under its record ID.', 'wpcredits-program-manager' ),
					$record_id
				);
			}

			$state['rows'][ $record_id ] = array(
				'record_id'      => $record_id,
				// As stored, trailing space and all: the index is the one place that must
				// agree with the base byte for byte. Renderers trim.
				'name'           => $name,
				'stage'          => trim( $read( 'stage' ) ),
				'country'        => $country,
				'country_name'   => '' !== $country ? WPCPM_Countries::name_of( $country ) : '',
				'city'           => trim( $read( 'city' ) ),
				'website'        => trim( $read( 'website' ) ),
				'contact_person' => trim( $read( 'contact_person' ) ),
				'contact_email'  => strtolower( trim( $read( 'contact_email' ) ) ),
				'created'        => self::date_part( isset( $record['createdTime'] ) ? $record['createdTime'] : '' ),
				'consent'        => ! empty( $cells[ $fields['consent'] ] ),
				'confirmed_on'   => self::date_part( $read( 'confirmed_on' ) ),
				'agreement'      => array(
					'status'           => trim( $read( 'agr_status' ) ),
					'kind'             => trim( $read( 'agr_kind' ) ),
					'accepted_on'      => self::date_part( $read( 'agr_accepted_on' ) ),
					'signed_on'        => self::date_part( $read( 'agr_signed_on' ) ),
					'accepted_by'      => trim( $read( 'agr_accepted_by' ) ),
					'submitted_on'     => self::date_part( $read( 'agr_submitted_on' ) ),
					'template_version' => trim( $read( 'agr_template' ) ),
					'has_document'     => '' !== $document,
				),
			);

			if ( '' !== $document ) {
				$state['documents'][ $record_id ] = $document;
			}

			++$state['stats']['records_seen'];
		}

		$state['offset'] = $page['offset'];

		if ( ! empty( $page['offset'] ) ) {
			return true;
		}

		// Airtable answers a read for an unknown field name with records carrying no
		// fields rather than an error, and a filtered or renamed table answers 200 with no
		// records at all. Neither is an empty table, and neither may replace a good index:
		// the revoke phase reads the index back and would detach every member on the site.
		// Read from the table, not this request's copy (1.123.84): an approval may have inserted its
		// row since this request first read the option, and the comparison below must see it.
		WPCPM_Institutions_Index::forget_cached();

		$held = WPCPM_Institutions_Index::rows();

		if ( 0 === self::named_rows( $state['rows'] ) && ! empty( $held ) ) {
			return new WP_Error(
				'wpcpm_institutions_no_fields',
				sprintf(
					/* translators: %s: Airtable table ID. */
					__( 'Read %s but no record came back with a name or a stage. Check the institutions table and name field settings; the stored index was kept.', 'wpcredits-program-manager' ),
					$settings['institutions_table']
				)
			);
		}

		// What a school is part of (`WPCPM_Institution_Groups`) is kept on its row and nowhere in the base, so a row
		// built from the base takes it from the row the index holds, or this write would drop it.
		foreach ( $state['rows'] as $record_id => $row ) {
			if ( is_array( $row ) && ! isset( $row[ WPCPM_Institution_Groups::ROW_KEY ] ) && isset( $held[ $record_id ][ WPCPM_Institution_Groups::ROW_KEY ] ) ) {
				$state['rows'][ $record_id ][ WPCPM_Institution_Groups::ROW_KEY ] = $held[ $record_id ][ WPCPM_Institution_Groups::ROW_KEY ];
			}
		}

		// The test institutions are remembered at the write that may drop them from the index.
		WPCPM_Test_Institutions::remember( $held, $state['rows'] );
		WPCPM_Institutions_Index::write( $state['rows'], $state['started'] );

		// Here and nowhere else (1.123.84). `$held` is the whole index as the last run left it, and
		// `$state['rows']` the whole one this run read, every page of it gathered in the run state across
		// ticks; this write, once per run, is the one moment both are whole. A page earlier sees half the
		// table, and a phase later, or `finish()`, sees only the new index, the old one written over. After
		// the write, so the email names the school as the index now holds it.
		self::assign_new( $held, $state );

		$state['indexed'] = true;
		$state['rebuild'] = array_keys( $state['rows'] );
		$state['offset']  = null;

		return true;
	}

	/**
	 * The records phase's first half once the site keeps the record (release 2): the rows are the index's
	 * and the Drive links the institutions' records', and nothing of the Institutions table is read.
	 *
	 * The index is not written, so it stays byte for byte as it was, and with no write there is nothing to
	 * compare and nobody to assign (`assign_new()`) and no test institution to remember
	 * (`WPCPM_Test_Institutions::remember()`): the site's own paths do each of those as they change a row.
	 * The rebuild half then runs as it does after a read, so every agreement option is rebuilt from the
	 * row's agreement block and the link, and the provision and revoke phases follow as today.
	 *
	 * The link is the one kept in the institution's record (`WPCPM_Institution_Agreement::RECORD_DOCUMENT`),
	 * read for every row at once. A school whose record holds none keeps the link its agreement option
	 * already holds, so a link the site was never given in the record does not lock a school out at the
	 * switch.
	 *
	 * **An empty list with agreements standing is a list lost.** The revoke phase takes every member off a
	 * school the index does not hold, and an index that reads as empty (lost, or stored at another version)
	 * would take everybody off. In Airtable mode the base's answer guards that; here the other witnesses are
	 * the agreement options, one per school the site has known, and the accounts that hold a membership, so
	 * an empty index while either stands stops the run with its sentence, and nobody's access changes.
	 *
	 * @param array $state Sync state, by reference.
	 * @return true|WP_Error
	 */
	private static function records_from_site( array &$state ) {
		// What the agreement path could not write to a row, because the index's lock stayed held, is written
		// first, so no option below is rebuilt from a row that lacks it (`WPCPM_Institution_Agreement::keep_index()`).
		WPCPM_Institution_Agreement::pay_index_debts();

		// The table's copy, not this request's: an approval may have inserted a row since it was read.
		WPCPM_Institutions_Index::forget_cached();

		$rows = WPCPM_Institutions_Index::rows();

		if ( empty( $rows ) && ( array() !== WPCPM_Institution_Agreement::stored_records() || self::any_membership() ) ) {
			return new WP_Error(
				'wpcpm_institutions_empty_index',
				__( 'The site\'s list of institutions reads as empty, but agreements or accounts are still held for institutions, so the run stopped and nobody\'s access was changed. The list may have been lost: restore it before the next run.', 'wpcredits-program-manager' )
			);
		}

		$answers = WPCPM_Institution_Record::answers_for( array_keys( $rows ) );

		$state['rows']      = $rows;
		$state['documents'] = array();

		foreach ( array_keys( $rows ) as $record_id ) {
			$record_id = (string) $record_id;
			$kept      = isset( $answers[ $record_id ][ WPCPM_Institution_Agreement::RECORD_DOCUMENT ] ) && is_scalar( $answers[ $record_id ][ WPCPM_Institution_Agreement::RECORD_DOCUMENT ] )
				? trim( (string) $answers[ $record_id ][ WPCPM_Institution_Agreement::RECORD_DOCUMENT ] )
				: '';

			if ( '' === $kept ) {
				$option = WPCPM_Institution_Agreement::option( $record_id );
				$kept   = is_array( $option ) && isset( $option['drive_url'] ) && is_scalar( $option['drive_url'] ) ? trim( (string) $option['drive_url'] ) : '';
			}

			if ( '' !== $kept ) {
				$state['documents'][ $record_id ] = $kept;
			}

			++$state['stats']['records_seen'];
		}

		$state['indexed'] = true;
		$state['rebuild'] = array_map( 'strval', array_keys( $rows ) );
		$state['offset']  = null;

		return true;
	}

	/**
	 * Whether any account holds an institution membership, read as the revoke phase reads the members.
	 *
	 * @return bool
	 */
	private static function any_membership() {
		$accounts = get_users(
			array(
				'number' => -1,
				'fields' => 'ID',
				'role'   => WPCPM_Roles::ROLE_INSTITUTION,
			)
		);

		foreach ( $accounts as $entry ) {
			if ( WPCPM_Mentors_Sync::is_record_id( (string) WPCPM_Institution_Members::institution_of( new WP_User( WPCPM_Roles::id_of( $entry ) ) ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Give each school this run read for the first time the Administrator of its country's area (1.123.84).
	 *
	 * A school added in Airtable (the interest form there, a lead promoted there, a row typed in by hand)
	 * reaches the site through this sync alone, and without this nobody would follow it up: its
	 * Institution Dashboard would name no contact and no Administrator would be told. The site's own
	 * approval assigns the schools it creates, and inserts them in the index before this compares.
	 *
	 * - **Only when there was an index before.** A first read, or one after the index was emptied or
	 *   stored at another version (`WPCPM_Institutions_Index::read()` answers empty), would find every
	 *   school new and mail every Administrator about every school in their area.
	 * - **Only a record the previous index did not hold.** A school the site already knew keeps whatever
	 *   it has, unassigned included: assigning those is the seed's and the details card's.
	 * - **Never over an assignment**: one stored, even to somebody who is no Administrator now, and Nobody
	 *   chosen on the details card (`has_choice()`), asked again under the school's lock.
	 * - **Only from an area.** A country no area covers, or no country, leaves the school unassigned, as the
	 *   Pipeline's "no area" mark shows, until an Administrator assigns it.
	 * - **At most `ASSIGN_MAX_NEW` schools new in one run.** More reads as a switched table or a lost index,
	 *   and none of them is assigned; the report says so.
	 * - **At most `ASSIGN_EMAILS` emails a run**; a school past them, and a test institution, is assigned
	 *   without one.
	 * - **Under the school's lock**, as the details card's save takes it; a school whose lock another request
	 *   holds is left, and the report says so.
	 *
	 * Each one assigned is named in the run's report, with whether its Administrator was emailed.
	 *
	 * @param array $held  The index before this run's write, keyed by record ID.
	 * @param array $state Sync state, by reference: the rows just written, the statistics and the notices.
	 */
	private static function assign_new( array $held, array &$state ) {
		// A deploy half done, with this file new and the assignment's old, assigns nothing rather than fatal the cron.
		if ( empty( $held ) || ! is_callable( array( 'WPCPM_Institution_Assignment', 'has_choice' ) ) ) {
			return;
		}

		$new = array_diff_key( $state['rows'], $held );

		if ( count( $new ) > self::ASSIGN_MAX_NEW ) {
			$state['notices'][] = sprintf(
				/* translators: 1: how many schools are new, 2: how many a run assigns at most. */
				__( '%1$d schools are new in the pipeline in this read, more than %2$d, so none was given an Administrator. Assign them on their details cards.', 'wpcredits-program-manager' ),
				count( $new ),
				self::ASSIGN_MAX_NEW
			);

			return;
		}

		foreach ( $new as $record_id => $row ) {
			$record_id = (string) $record_id;

			$country = isset( $row['country'] ) ? (string) $row['country'] : '';
			$user_id = '' !== $country ? (int) WPCPM_Institution_Areas::administrator_for( $country ) : 0;

			if ( $user_id < 1 ) {
				continue;
			}

			$name   = isset( $row['name'] ) && '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $record_id;
			$sent   = isset( $state['stats']['assign_emails'] ) ? (int) $state['stats']['assign_emails'] : 0;
			$test   = WPCPM_Test_Institutions::is_test( $record_id );
			$notify = ! $test && $sent < self::ASSIGN_EMAILS;
			$lock   = WPCPM_Institution_Request::school_lock_name( $record_id );
			$token  = WPCPM_Lock::take( $lock, WPCPM_Institution_Request::LOCK_TTL );

			if ( '' === $token ) {
				$state['notices'][] = sprintf(
					/* translators: %s: an institution's name. */
					__( '%s is new in the pipeline, but its record was being changed, so it was not given its area\'s Administrator. Assign it on its details card.', 'wpcredits-program-manager' ),
					$name
				);

				continue;
			}

			$result  = false;
			$emailed = false;

			try {
				// The record is read under the lock, not from this request's copy from before it.
				WPCPM_Institution_Record::forget_cached( $record_id );

				if ( 0 === WPCPM_Institution_Assignment::stored_of( $record_id ) && ! WPCPM_Institution_Assignment::has_choice( $record_id ) ) {
					$result = WPCPM_Institution_Assignment::assign( $record_id, $user_id, 0, $notify, $emailed );
				}
			} finally {
				WPCPM_Lock::release( $lock, $token );
			}

			if ( is_wp_error( $result ) ) {
				$state['notices'][] = sprintf(
					/* translators: 1: an institution's name, 2: why the assignment was refused. */
					__( '%1$s is new in the pipeline, but it was not assigned: %2$s', 'wpcredits-program-manager' ),
					$name,
					$result->get_error_message()
				);

				continue;
			}

			if ( true !== $result ) {
				continue;
			}

			$state['stats']['assigned'] = ( isset( $state['stats']['assigned'] ) ? (int) $state['stats']['assigned'] : 0 ) + 1;

			// Counted as asked, not as sent: the ceiling is on the emails a run tries to send.
			if ( $notify ) {
				$state['stats']['assign_emails'] = $sent + 1;
			}

			$who = WPCPM_Institution_Assignment::label( $user_id );

			if ( $emailed ) {
				$state['notices'][] = sprintf(
					/* translators: 1: an institution's name, 2: an Administrator's name. */
					__( '%1$s is new in the pipeline and is assigned to %2$s, the Administrator of its area, who was emailed.', 'wpcredits-program-manager' ),
					$name,
					$who
				);
			} elseif ( $notify ) {
				$state['notices'][] = sprintf(
					/* translators: 1: an institution's name, 2: an Administrator's name. */
					__( '%1$s is new in the pipeline and is assigned to %2$s, the Administrator of its area. The email to them could not be sent.', 'wpcredits-program-manager' ),
					$name,
					$who
				);
			} elseif ( $test ) {
				$state['notices'][] = sprintf(
					/* translators: 1: an institution's name, 2: an Administrator's name. */
					__( '%1$s is new in the pipeline and is assigned to %2$s, the Administrator of its area. No email was sent: it is a test institution.', 'wpcredits-program-manager' ),
					$name,
					$who
				);
			} else {
				$state['notices'][] = sprintf(
					/* translators: 1: an institution's name, 2: an Administrator's name, 3: how many assignment emails a run sends at most. */
					__( '%1$s is new in the pipeline and is assigned to %2$s, the Administrator of its area. No email was sent: this run had sent %3$d already.', 'wpcredits-program-manager' ),
					$name,
					$who,
					self::ASSIGN_EMAILS
				);
			}
		}
	}

	/**
	 * Rebuild one slice of agreement options from the columns the records phase read.
	 *
	 * @param array $state Sync state, by reference.
	 * @return true
	 */
	private static function rebuild_slice( array &$state ) {
		$pending = isset( $state['rebuild'] ) ? array_values( (array) $state['rebuild'] ) : array();
		$batch   = array_splice( $pending, 0, self::REBUILD_BATCH );
		$on_site = WPCPM_Institutions_Index::on_site();

		if ( $on_site ) {
			WPCPM_Institutions_Index::forget_cached();
		}

		foreach ( $batch as $record_id ) {
			if ( ! isset( $state['rows'][ $record_id ] ) ) {
				continue;
			}

			$row = $state['rows'][ $record_id ];

			// In site mode the row is the record, and an agreement write may have changed it since the records phase
			// read it (release 2): the option is rebuilt from the row as it is now, and a school whose row still lacks
			// a change the agreement path owes keeps the option that write left.
			if ( $on_site ) {
				if ( WPCPM_Institution_Agreement::owes_index( $record_id ) ) {
					continue;
				}

				$now = WPCPM_Institutions_Index::row( $record_id );
				$row = is_array( $now ) ? $now : $row;

				// A row behind its school's option, with no change owed to explain it (an agreement decided in the instant
				// the setting was turned on, a change to the row that was lost): a settled option over a row whose status
				// does not settle is left as it is, so nobody's access is taken away, and the run names the school (the
				// outside review of release 2, O1, narrowed in its round 2, R1). Nothing is written. Any other difference,
				// a row ahead of its option (a template generated, an upload whose own Airtable write was refused), is
				// rebuilt from the row as before.
				if ( self::is_behind( $record_id, $row, false ) ) {
					++$state['stats']['behind'];
					++$state['stats']['settled'];

					$state['notices'][] = self::behind_sentence( $record_id, $row );

					continue;
				}
			}

			$option = WPCPM_Institution_Agreement::rebuild(
				$record_id,
				WPCPM_Institutions_Index::rebuild_block(
					$row,
					isset( $state['documents'][ $record_id ] ) ? (string) $state['documents'][ $record_id ] : ''
				)
			);

			// A rebuild that answers nothing wrote nothing (a lock another request held, a gate the site did not save):
			// the school is not counted as rebuilt, and the next run rebuilds it.
			if ( ! empty( $option ) ) {
				++$state['stats']['rebuilt'];
			}

			if ( is_array( $option ) && ! empty( $option['settled'] ) ) {
				++$state['stats']['settled'];
			}
		}

		$state['rebuild'] = $pending;

		if ( empty( $pending ) ) {
			$state['phase']     = 'provision';
			$state['documents'] = array();
		}

		return true;
	}

	/**
	 * Whether the site's list is behind on a school's agreement, the one case a site-mode run leaves the school's option
	 * as it is (the outside review of release 2, O1, narrowed in round 2, R1): its option is settled, its row's agreement
	 * status does not settle (`WPCPM_Institution_Agreement::status_settles()`), and no change is owed to its row. The
	 * run's `rebuild_slice()` and the Institutions screen's notice (`render_behind_notice()`) ask this alone, so the two
	 * cannot disagree (round 3, P3).
	 *
	 * @param string    $record_id The school's record ID.
	 * @param array     $row       Its index row.
	 * @param bool|null $owed      Whether a change is owed to its row, when the caller has just asked
	 *                             (`WPCPM_Institution_Agreement::owes_index()`); null to have it asked here.
	 * @return bool
	 */
	public static function is_behind( $record_id, array $row, $owed = null ) {
		if ( null === $owed ? WPCPM_Institution_Agreement::owes_index( $record_id ) : (bool) $owed ) {
			return false;
		}

		$held = WPCPM_Institution_Agreement::option( $record_id );

		return is_array( $held ) && ! empty( $held['settled'] ) && ! WPCPM_Institution_Agreement::status_settles( self::row_status( $row ) );
	}

	/**
	 * The Institutions screen's notice of the schools the site's list is behind on (round 3, P3): in site mode, and only
	 * when the last finished run counted at least one (`behind` in its report), one warning notice in WordPress's own
	 * markup, a line for each school `is_behind()`
	 * answers for now, in the run's own sentence. Otherwise nothing is read and nothing is drawn. The run's report keeps
	 * its lines as they are.
	 */
	public static function render_behind_notice() {
		if ( ! WPCPM_Institutions_Index::on_site() ) {
			return;
		}

		$report = get_option( self::OPT_REPORT );

		if ( ! is_array( $report ) || empty( $report['stats']['behind'] ) || (int) $report['stats']['behind'] < 1 ) {
			return;
		}

		$lines = array();
		// The changes owed, read once for the whole list rather than once per school (1.123.102).
		$owing = array_flip( WPCPM_Institution_Agreement::records_owing_index() );

		foreach ( WPCPM_Institutions_Index::rows() as $record_id => $row ) {
			if ( is_array( $row ) && self::is_behind( (string) $record_id, $row, isset( $owing[ trim( (string) $record_id ) ] ) ) ) {
				$lines[] = self::behind_sentence( (string) $record_id, $row );
			}
		}

		if ( array() === $lines ) {
			return;
		}

		echo '<div class="notice notice-warning wpcpm-list-behind"><ul class="ul-disc">';

		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}

		echo '</ul></div>';
	}

	/**
	 * The run's and the screen's sentence for a school the site's list is behind on, named, or by its record ID.
	 *
	 * @param string $record_id The school's record ID.
	 * @param array  $row       Its index row.
	 * @return string
	 */
	private static function behind_sentence( $record_id, array $row ) {
		$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';

		return sprintf(
			/* translators: %s: the institution's name, or its record ID when it has none. */
			__( 'The site\'s list is behind on the agreement of %s, so its page was left as it is. Tell the product owner.', 'wpcredits-program-manager' ),
			'' !== $name ? $name : (string) $record_id
		);
	}

	/**
	 * The agreement status an index row holds, trimmed, or ''.
	 *
	 * @param array $row An index row.
	 * @return string
	 */
	private static function row_status( array $row ) {
		return isset( $row['agreement']['status'] ) && is_scalar( $row['agreement']['status'] ) ? trim( (string) $row['agreement']['status'] ) : '';
	}

	/**
	 * Phase 3 - create the one account each Confirmed institution starts with.
	 *
	 * Behind `institution_provision`, which is off by default for the reason the welcome
	 * email is: the first run of a sync that mails people is a decision for a human. With it
	 * off the phase does nothing at all, and the manager screen's Create account, on the
	 * Accounts tab's No account view, is the way in instead.
	 *
	 * The candidate list is every Confirmed row of the index this run has just written, built
	 * once and then worked through `PROVISION_BATCH` at a time, with the remainder in the run
	 * state so a tick that ends mid-phase is resumed rather than restarted. Whether each
	 * candidate is actually provisioned is `provision_block()`'s decision and nowhere else's,
	 * so the recurring run and the manager screen's two ways to Create account cannot come to
	 * different answers about the same institution.
	 *
	 * @param array $state    Sync state, by reference.
	 * @param array $settings Plugin settings.
	 * @return true
	 */
	private static function phase_provision( array &$state, array $settings ) {
		if ( empty( $settings['institution_provision'] ) ) {
			$state['phase'] = 'revoke';

			return true;
		}

		// A run that started before this release carries a stats array with none of the four
		// keys this phase counts into. Filled in rather than incremented from nothing, because
		// the upgrade lands between two ticks of a run that is already going.
		$state['stats'] = array_merge( self::empty_stats(), (array) $state['stats'] );

		if ( ! isset( $state['provision'] ) ) {
			$candidates = array();

			// Only the Confirmed rows are candidates, and that is read from the index rather
			// than asked of `provision_block()` here: the other hundred rows would each cost
			// an option read to be told what the stage already says.
			foreach ( WPCPM_Institutions_Index::rows() as $record_id => $row ) {
				if ( 'Confirmed' === trim( (string) $row['stage'] ) ) {
					$candidates[] = $record_id;
				}
			}

			$state['provision'] = $candidates;
		}

		$pending = array_values( (array) $state['provision'] );
		$batch   = array_splice( $pending, 0, self::PROVISION_BATCH );

		foreach ( $batch as $record_id ) {
			self::provision_candidate( $state, (string) $record_id );
		}

		$state['provision'] = $pending;

		if ( empty( $pending ) ) {
			$state['phase'] = 'revoke';
		}

		return true;
	}

	/**
	 * One candidate: provision it, or count and name why not.
	 *
	 * The block is asked for before `provision()` is called and again inside it. That is
	 * deliberate: `provision()` is public and is also what the manager screen's buttons
	 * press, so it cannot trust a caller to have checked, and the run needs the reason in
	 * order to count and report it. Both passes are a handful of reads about one institution.
	 *
	 * A conflict is named in the notices because it is the one outcome a person has to
	 * resolve: the address Airtable holds already belongs to an account, which is a conflict
	 * and not a match, and adopting it would hand an institution's roster to whoever that is.
	 *
	 * @param array  $state     Sync state, by reference.
	 * @param string $record_id Institutions record ID.
	 */
	private static function provision_candidate( array &$state, $record_id ) {
		$reason = self::provision_block( $record_id );

		if ( '' !== $reason && self::BLOCK_CONFLICT !== $reason ) {
			++$state['stats']['provision_skipped'];

			return;
		}

		$row  = WPCPM_Institutions_Index::row( $record_id );
		$name = is_array( $row ) && '' !== trim( (string) $row['name'] ) ? trim( (string) $row['name'] ) : $record_id;

		if ( self::BLOCK_CONFLICT === $reason ) {
			++$state['stats']['conflicts'];
			$state['notices'][] = sprintf(
				/* translators: 1: institution name, 2: why it was skipped. */
				__( 'No account was created for %1$s: %2$s', 'wpcredits-program-manager' ),
				$name,
				self::provision_message( $reason )
			);

			return;
		}

		$result = self::provision( $record_id, 0 );

		if ( is_wp_error( $result ) ) {
			++$state['stats']['provision_failed'];
			$state['notices'][] = sprintf(
				/* translators: 1: institution name, 2: error message. */
				__( 'Could not create the account for %1$s: %2$s', 'wpcredits-program-manager' ),
				$name,
				$result->get_error_message()
			);

			return;
		}

		++$state['stats']['provisioned'];
	}

	/**
	 * Why this institution may not be provisioned from its `Contact Email` right now, or ''.
	 *
	 * The one copy of the rule, read by the recurring run, by the Accounts tab's No account view
	 * and by both of its Create account presses, a row's and the ticked institutions'. In order,
	 * and the order is the point:
	 *
	 * - a row the index holds, at `Confirmed`: provisioning is what the program does once it
	 *   has said yes, and the index is the site's own copy of that answer;
	 * - a `Contact Email` WordPress can make an account from;
	 * - no live member and no former member. **This is the rule that matters most**: without
	 *   it the sync re-creates a removed contact's account on every run, for ever. After the
	 *   first account, membership is managed on the site. It is asked before the agreement,
	 *   ahead of its own cost, because a revocation deletes the agreement option and leaves
	 *   the account and the stage alone (design spec 7.4, T8). Asked the other way round, an
	 *   institution that already has an account is reported as one waiting for its first
	 *   agreement: the worklist tells a manager to record one for a partner that was
	 *   provisioned months ago, the row is missing from the count of the ones that already
	 *   have an account, and a Create account on the ticked institutions stays shut for every
	 *   other institution while it is there;
	 * - a settled agreement, because an account opened before the agreement is recorded is a
	 *   partner that signed years ago being emailed that its first step is to sign;
	 * - and last, an address that already belongs to an account. That is a conflict and not a
	 *   match: found-by-email with no membership could be a student, a mentor or a person who
	 *   registered here for something else, and adopting them would hand a school's roster to
	 *   somebody who never asked for it.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return string One of the `BLOCK_` constants, or '' when an account may be created.
	 */
	public static function provision_block( $record_id ) {
		$record_id = trim( (string) $record_id );
		$row       = WPCPM_Mentors_Sync::is_record_id( $record_id ) ? WPCPM_Institutions_Index::row( $record_id ) : null;

		if ( ! is_array( $row ) ) {
			return self::BLOCK_NOT_INDEXED;
		}

		if ( 'Confirmed' !== trim( (string) $row['stage'] ) ) {
			return self::BLOCK_NOT_CONFIRMED;
		}

		$email = trim( (string) $row['contact_email'] );

		if ( ! is_email( $email ) ) {
			return self::BLOCK_NO_EMAIL;
		}

		if ( ! empty( WPCPM_Institution_Members::members_of( $record_id ) ) ) {
			return self::BLOCK_HAS_MEMBER;
		}

		// The agreement is asked before the former-member test, and after the live-member one,
		// on purpose. A revoked institution that still has its account is "already has an
		// account", whatever the agreement says. But an institution with no recorded agreement
		// and only a former member is not: it must go on holding the bulk Create account shut
		// and be listed with "record the agreement", or a school whose contact once left would
		// slip out of the one list that says what a manager still has to do for it.
		if ( ! WPCPM_Institution_Agreement::is_settled( $record_id ) ) {
			return self::BLOCK_NO_AGREEMENT;
		}

		if ( ! empty( WPCPM_Institution_Members::former_members_of( $record_id ) ) ) {
			return self::BLOCK_FORMER_MEMBER;
		}

		if ( get_user_by( 'email', $email ) instanceof WP_User ) {
			return self::BLOCK_CONFLICT;
		}

		return '';
	}

	/**
	 * What a block means, in the words the run report and the manager screen both use.
	 *
	 * One wording per reason, in one place, so the sentence a manager reads beside the button
	 * and the sentence in the recurring run's notices cannot drift apart.
	 *
	 * @param string $reason One of the `BLOCK_` constants.
	 * @return string
	 */
	public static function provision_message( $reason ) {
		switch ( (string) $reason ) {
			case self::BLOCK_NOT_INDEXED:
				// Once the site keeps the record no sync can bring a school the list does not hold (1.123.102).
				return WPCPM_Institutions_Index::on_site()
					? __( 'That institution is not among the site\'s institutions.', 'wpcredits-program-manager' )
					: __( 'The pipeline index does not hold that institution. Run the institutions sync, then try again.', 'wpcredits-program-manager' );

			case self::BLOCK_NOT_CONFIRMED:
				// Once the site keeps the record (release 2), the agreement makes a school Confirmed.
				return WPCPM_Institutions_Index::on_site()
					? __( 'Only a Confirmed institution is given an account. It is Confirmed once its Collaboration Agreement is accepted or recorded as on file.', 'wpcredits-program-manager' )
					: __( 'Only a Confirmed institution is given an account. Move it to Confirmed in Airtable first.', 'wpcredits-program-manager' );

			case self::BLOCK_NO_EMAIL:
				// In site mode an Administrator corrects a school's contact email on its details card (1.123.102).
				return WPCPM_Institutions_Index::on_site()
					? __( 'It has no contact email, and WordPress cannot create an account without an address. Add one in Your institution\'s details, on its Institution Dashboard.', 'wpcredits-program-manager' )
					: __( 'Airtable holds no Contact Email for it, and WordPress cannot create an account without an address.', 'wpcredits-program-manager' );

			case self::BLOCK_NO_AGREEMENT:
				return __( 'No agreement is recorded for it. Record the one on file with its Drive link, or accept a signed one, before the account is created.', 'wpcredits-program-manager' );

			case self::BLOCK_HAS_MEMBER:
				return __( 'It already has a member. After the first account, membership is managed on this site.', 'wpcredits-program-manager' );

			case self::BLOCK_FORMER_MEMBER:
				return __( 'It has had a member before. Re-add the member, or add another account, under Manage members.', 'wpcredits-program-manager' );

			case self::BLOCK_CONFLICT:
				// Asked after the former members, so the account is never one of this institution's
				// former members, the other kind Manage members adopts (`WPCPM_Institution_People`).
				return WPCPM_Institutions_Index::on_site()
					? __( 'The contact email already belongs to an account on this site, which is a conflict and not a match. Under Manage members that account is adopted only when it is a mentor\'s; for any other, correct the contact email in Your institution\'s details, on its Institution Dashboard, or the account\'s address first.', 'wpcredits-program-manager' )
					: __( 'The Contact Email already belongs to an account on this site, which is a conflict and not a match. Under Manage members that account is adopted only when it is a mentor\'s; for any other, correct the Contact Email in Airtable or the account\'s address first.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * Create the one account an institution starts with.
	 *
	 * Refuses first, through `provision_block()`, whoever the caller is: a stale page, a
	 * second press of the button and the recurring run all arrive here, and the checks are
	 * cheap next to the account they prevent.
	 *
	 * The account, then the stamp, then the invitation, in that order and each only if the
	 * one before it worked. An account that could not be stamped is left standing rather than
	 * deleted, because deleting a person's account to tidy up a failed write is worse than the
	 * mess it tidies: the next run finds an address that already has an account, names it as
	 * a conflict, and stops, which is a person's problem to look at rather than a loop. What
	 * it does not do is send that account an invitation, because an invitation to an account
	 * that cannot act for anybody is worse than none.
	 *
	 * The invitation is not behind `send_welcome_email`. Provisioning is itself the opt-in,
	 * and an institution account nobody is told about is an account nobody uses: the password
	 * is random, so the mail is the only way in.
	 *
	 * @param string $record_id Institutions record ID.
	 * @param int    $actor_id  Who is doing it; 0 for the sync.
	 * @return int|WP_Error The new account's ID.
	 */
	public static function provision( $record_id, $actor_id = 0 ) {
		$record_id = trim( (string) $record_id );
		$reason    = self::provision_block( $record_id );

		if ( '' !== $reason ) {
			return new WP_Error( self::PROVISION_ERROR, self::provision_message( $reason ), array( 'reason' => $reason ) );
		}

		$row   = WPCPM_Institutions_Index::row( $record_id );
		$email = trim( (string) $row['contact_email'] );
		$name  = trim( (string) $row['contact_person'] );

		if ( '' === $name ) {
			$name = trim( (string) $row['name'] );
		}

		// A record with neither a contact person nor a name is one of the blank rows the base
		// collects; its ID is at least something a manager can search the grid for.
		if ( '' === $name ) {
			$name = $record_id;
		}

		$login   = self::unique_login( $email );
		$user_id = WPCPM_Roles::insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'display_name' => $name,
				'nickname'     => $name,
				'role'         => WPCPM_Roles::ROLE_INSTITUTION,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$attached = WPCPM_Institution_Members::attach( (int) $user_id, $record_id, WPCPM_Institution_Members::HOW_PROVISIONED, absint( $actor_id ) );

		if ( is_wp_error( $attached ) ) {
			return $attached;
		}

		WPCPM_Mail::queue_invites( array( (int) $user_id ) );

		return (int) $user_id;
	}

	/**
	 * A free username, from the local part of the contact address.
	 *
	 * The same shape the students sync uses for a student with no WordPress.org handle, for
	 * the same reason: the address is the only identifier Airtable gives us, and a login is
	 * not an identity here. Plenty of institutions will send `info@`, so the numeric suffix
	 * is the common case rather than an edge one; what matters is that it is free.
	 *
	 * @param string $email Contact address.
	 * @return string
	 */
	private static function unique_login( $email ) {
		$base = strtolower( (string) strstr( (string) $email, '@', true ) );
		$base = preg_replace( '/[^a-z0-9._\-]/', '', $base );
		$base = sanitize_user( $base, true );

		if ( '' === $base ) {
			$base = 'institution';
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
	 * Send one institution account its login invitation.
	 *
	 * Sent at once, not queued as `provision()` queues the account it makes: this is one message
	 * to one account somebody picked, and the queue is for the many accounts a run makes together.
	 *
	 * An account that does not exist or does not hold the Institution role is refused here. Then
	 * the mail layer's one rule for a single invitation (`WPCPM_Mail::send_invite_now()`): refused
	 * inside `WPCPM_Mail::INVITE_GAP` of its last invitation of any kind, because a second one would
	 * cancel the link in the first, and while another request is sending it one; stamped as the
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

		if ( ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_INSTITUTION ) ) {
			return new WP_Error( 'wpcpm_not_institution', __( 'That account does not hold the Institution role.', 'wpcredits-program-manager' ) );
		}

		return WPCPM_Mail::send_invite_now( $user );
	}

	/**
	 * Whether a record at this stage is left alone by the revoke phase.
	 *
	 * Public for the Institutions screen's Revoked agreements card, which offers Reinstate only to
	 * a school this test keeps: one rule for "in the pipeline", read in both places.
	 *
	 * @param string $stage  The record's trimmed Current Stage.
	 * @param array  $active The stages the program treats as active.
	 * @return bool
	 */
	public static function is_in_pipeline( $stage, array $active ) {
		// An empty stage is not a stage outside the list: a school with no stage at all has not
		// left the pipeline, so it and its people are left alone (owner's decision, 13 November
		// 2026). A record missing from the index never reaches this.
		return '' === trim( $stage ) || in_array( $stage, $active, true );
	}

	/**
	 * Phase 4 - close the gate on every institution that has left the pipeline.
	 *
	 * The live members are the accounts holding the Institution role: `attach()` grants it
	 * and `detach()` removes it, and an administrator is never a member. Each one's live
	 * institution comes from `institution_of()`, so a stamp that is malformed or inactive is
	 * skipped here the way the policy skips it. An institution has left when the index no
	 * longer holds it (deleted from the base, or never read) or its stage is outside
	 * `institution_active_stages`.
	 *
	 * The agreement option is deleted first and always, because a lost write must leave the
	 * institution locked rather than open; `is_settled()` reads that option and nothing else.
	 * The membership goes only under `institution_on_inactive` = `revoke`, through
	 * `detach()` rather than a second copy of its steps, with actor 0 so the log says the
	 * sync did it.
	 *
	 * The run's agreement retry runs before any of that, so the gate decision is the last
	 * word of the phase rather than something a later step can undo.
	 *
	 * @param array $state    Sync state, by reference.
	 * @param array $settings Plugin settings.
	 * @return true
	 */
	private static function phase_revoke( array &$state, array $settings ) {
		// First, before the gate closes below. A cleared mark ends in a `rebuild()`, which
		// writes the agreement option back, and one written after the lock-down would reopen
		// an institution the program has dropped for as long as it took the next run to
		// come round. Running it here means whatever it writes is read by the loop below and
		// closed again if the institution has left.
		self::retry_agreements( $state );

		$active = isset( $settings['institution_active_stages'] ) ? (array) $settings['institution_active_stages'] : array();
		$rows   = WPCPM_Institutions_Index::rows();

		// The gate closes for every institution that has left the active stages, whether or
		// not anybody holds an account for it: the option is what `is_settled()` reads, and an
		// institution the program has stopped working with must not keep an open one waiting
		// for the day somebody is attached to it. Deleting rather than rewriting leaves it
		// locked, which is the direction a lost write should fail in. Every option first, then
		// the members, in that order (`delete_gate()`, `revoke_member()`, the two halves
		// `close_gate()` takes for one school).
		foreach ( WPCPM_Institution_Agreement::stored_records() as $record_id ) {
			$in_index = isset( $rows[ $record_id ] );

			if ( $in_index && self::is_in_pipeline( (string) $rows[ $record_id ]['stage'], $active ) ) {
				continue;
			}

			// Counted for every closing school, as at 122136b8, whatever delete_option() answered: an option another
			// request deleted between the read and here is locked all the same.
			self::delete_gate( (string) $record_id );
			++$state['stats']['locked'];
		}

		$members = get_users(
			array(
				'number' => -1,
				'fields' => 'ID',
				'role'   => WPCPM_Roles::ROLE_INSTITUTION,
			)
		);

		foreach ( $members as $entry ) {
			// Through `WPCPM_Roles::id_of()`: an `'ID'` query can answer `stdClass` rows, and cast to an
			// int every row is account 1, which holds no membership.
			$user      = new WP_User( WPCPM_Roles::id_of( $entry ) );
			$record_id = (string) WPCPM_Institution_Members::institution_of( $user );

			if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
				continue;
			}

			$in_index = isset( $rows[ $record_id ] );
			$stage    = $in_index ? (string) $rows[ $record_id ]['stage'] : '';

			if ( $in_index && self::is_in_pipeline( $stage, $active ) ) {
				continue;
			}

			$result = self::revoke_member( (int) $user->ID, 0, $settings );

			if ( null === $result ) {
				continue;
			}

			if ( is_wp_error( $result ) ) {
				$state['notices'][] = sprintf(
					/* translators: 1: user ID, 2: error message. */
					__( 'Could not revoke the membership of account %1$d: %2$s', 'wpcredits-program-manager' ),
					$user->ID,
					$result->get_error_message()
				);
				continue;
			}

			++$state['stats']['revoked'];
		}

		$state['phase'] = 'done';

		return true;
	}

	/**
	 * Close one school's gate at once (Institutions off Airtable, release 2): the Partnership card's save, when it moves the
	 * school out of the active stages, does here what the revoke phase does for every school that left them, so the
	 * school's accounts lose their access with the save and not at the next run (Review Focus 1).
	 *
	 * The agreement option is deleted, so `is_settled()` answers false; under `institution_on_inactive` = `revoke` each
	 * live member is detached through `WPCPM_Institution_Members::detach()` with the reason `revoked`, so whoever the
	 * sync's revoke tells today is told, and nobody else.
	 *
	 * @param string $record_id The school's record ID.
	 * @param int    $actor     Who closes it, 0 for the site.
	 * @return array `locked` (whether an option stood and was deleted), `revoked` (members detached) and `failed`
	 *               (user ID => the sentence a refused detach gave).
	 */
	public static function close_gate( $record_id, $actor = 0 ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return array(
				'locked'  => false,
				'revoked' => 0,
				'failed'  => array(),
			);
		}

		$user_ids = array();

		foreach ( WPCPM_Institution_Members::members_of( $record_id ) as $user ) {
			$user_ids[] = (int) $user->ID;
		}

		return self::close_school( $record_id, $user_ids, (int) $actor, WPCPM_Settings::get() );
	}

	/**
	 * Open one school's gate again (Institutions off Airtable, release 2): the Partnership card's save, when it moves the school
	 * back into the active stages, rebuilds the agreement option the save's move out deleted, from the site's own record:
	 * the index row's agreement block and the Drive link the school's record keeps (`WPCPM_Institutions_Index::rebuild_block()`,
	 * as the site-mode records phase rebuilds every option), so the school is never left locked (Review Focus 1).
	 *
	 * A school that still owes its row an index change of the agreement path (`WPCPM_Institution_Agreement::owes_index()`)
	 * has it paid first; one that still owes after that is not rebuilt from a row that lacks it, and the sync rebuilds it
	 * once the change is paid.
	 *
	 * @param string $record_id The school's record ID.
	 * @return bool Whether the option was written: false for a malformed key, a school the index does not hold, a change
	 *              still owed, and an option another request held the rebuild's lock for.
	 */
	public static function open_gate( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return false;
		}

		if ( WPCPM_Institution_Agreement::owes_index( $record_id ) ) {
			WPCPM_Institution_Agreement::keep_index( $record_id, array() );

			if ( WPCPM_Institution_Agreement::owes_index( $record_id ) ) {
				return false;
			}
		}

		WPCPM_Institutions_Index::forget_cached();

		$row = WPCPM_Institutions_Index::row( $record_id );

		if ( ! is_array( $row ) ) {
			return false;
		}

		$option = WPCPM_Institution_Agreement::rebuild( $record_id, WPCPM_Institutions_Index::rebuild_block( $row, WPCPM_Institution_Agreement::record_document( $record_id ) ) );

		return array() !== $option;
	}

	/**
	 * Close one school: its agreement option deleted, then each of the accounts given revoked (`delete_gate()`, then
	 * `revoke_member()` for each, the order the revoke phase keeps across schools).
	 *
	 * @param string $record_id The school's record ID.
	 * @param int[]  $user_ids  Its live members.
	 * @param int    $actor     Who closes it, 0 for the sync.
	 * @param array  $settings  Plugin settings.
	 * @return array `locked`, `revoked` and `failed`, as `close_gate()` answers.
	 */
	private static function close_school( $record_id, array $user_ids, $actor, array $settings ) {
		$out = array(
			'locked'  => self::delete_gate( $record_id ),
			'revoked' => 0,
			'failed'  => array(),
		);

		foreach ( $user_ids as $user_id ) {
			$result = self::revoke_member( (int) $user_id, (int) $actor, $settings );

			if ( is_wp_error( $result ) ) {
				$out['failed'][ (int) $user_id ] = $result->get_error_message();
			} elseif ( true === $result ) {
				++$out['revoked'];
			}
		}

		return $out;
	}

	/**
	 * Delete one school's agreement option, so `is_settled()` answers false.
	 *
	 * @param string $record_id The school's record ID.
	 * @return bool What `delete_option()` answered: whether an option stood and was deleted.
	 */
	private static function delete_gate( $record_id ) {
		// Always asked, as the revoke phase always asked: a stale cache that reads the option as gone must not keep it
		// standing (fix round 2, R5).
		return (bool) delete_option( WPCPM_Institution_Agreement::option_name( $record_id ) );
	}

	/**
	 * Detach one member with the reason `revoked`, under `institution_on_inactive` = `revoke` alone.
	 *
	 * @param int   $user_id  The account.
	 * @param int   $actor    Who does it, 0 for the sync.
	 * @param array $settings Plugin settings.
	 * @return true|WP_Error|null Null when the setting keeps members.
	 */
	private static function revoke_member( $user_id, $actor, array $settings ) {
		if ( ! isset( $settings['institution_on_inactive'] ) || 'revoke' !== $settings['institution_on_inactive'] ) {
			return null;
		}

		return WPCPM_Institution_Members::detach( (int) $user_id, 'revoked', (int) $actor );
	}

	/**
	 * The agreement cells an earlier request could not write, written now.
	 *
	 * A generate or an upload that met an unreachable base marks its document rather than
	 * failing the institution's action, and this is what makes that mark mean something. It
	 * runs in the last phase, because the query is empty on nearly every run and, on the one
	 * it is not, fifty PATCHes are the ceiling; and first within that phase, because clearing
	 * a mark rebuilds an agreement option and the gate lock-down that follows must be the one
	 * that has the last word on which institutions hold one.
	 *
	 * Behind `method_exists()` rather than `class_exists()`: the agreement class is loaded
	 * with this one and referenced unguarded all through this file, but a half-finished
	 * deploy where the file is the old one must not fatal the cron.
	 *
	 * @param array $state Sync state, by reference.
	 */
	private static function retry_agreements( array &$state ) {
		if ( ! method_exists( 'WPCPM_Institution_Agreement', 'retry_airtable' ) ) {
			return;
		}

		$cleared = (int) call_user_func( array( 'WPCPM_Institution_Agreement', 'retry_airtable' ) );

		if ( $cleared < 1 ) {
			return;
		}

		// Read through `isset()` rather than added to: a run that was already in flight when
		// this release landed carries the older statistics array, which has no such key.
		$state['stats']['agreements'] = ( isset( $state['stats']['agreements'] ) ? (int) $state['stats']['agreements'] : 0 ) + $cleared;
		$state['notices'][]           = sprintf(
			/* translators: %s: how many Collaboration Agreements were written to the base. */
			_n(
				'%s Collaboration Agreement the base had not been told about was written in this sync run.',
				'%s Collaboration Agreements the base had not been told about were written in this sync run.',
				$cleared,
				'wpcredits-program-manager'
			),
			number_format_i18n( $cleared )
		);
	}

	/**
	 * Store the run summary and clear the working state.
	 *
	 * @param array $state Final state.
	 */
	private static function finish( array $state ) {
		update_option(
			self::OPT_REPORT,
			array(
				'stats'    => isset( $state['stats'] ) ? $state['stats'] : self::empty_stats(),
				'notices'  => isset( $state['notices'] ) ? array_slice( (array) $state['notices'], 0, 100 ) : array(),
				'started'  => isset( $state['started'] ) ? (int) $state['started'] : 0,
				'finished' => time(),
			),
			false
		);

		// A run that got here got past whatever refusal it waited out on the way: the report's notice
		// says so, and the last error is for a run that stopped (1.123.58).
		delete_option( self::OPT_ERROR );
		update_option( self::OPT_LAST, time(), false );
		delete_option( self::OPT_STATE );
		wp_clear_scheduled_hook( self::CRON_TICK );

		// Here, and not in the records phase, because the index is whole only once the run is:
		// a phase that announced as it went would post about an institution the next phase
		// might still rewrite, and a run that failed half way would have announced half of it.
		// The lock is already released, and this takes none: it reads the index and writes one
		// option of its own (WPCredits#282).
		if ( class_exists( 'WPCPM_Institution_Announce' ) ) {
			WPCPM_Institution_Announce::after_sync();
		}
	}

	/**
	 * A zeroed statistics array.
	 *
	 * @return array<string, int>
	 */
	public static function empty_stats() {
		return array(
			'countries'         => 0,
			'records_seen'      => 0,
			'nameless'          => 0,
			'skipped'           => 0,
			'rebuilt'           => 0,
			'settled'           => 0,
			// Site mode: schools whose index row is behind their agreement option, left as they are (the outside
			// review of release 2, O1).
			'behind'            => 0,
			// The provision phase's four numbers: accounts made, Confirmed institutions that
			// were not ready for one, addresses that already belong to an account, and
			// attempts that failed outright. Kept apart from `skipped`, which is the records
			// phase's count of rows it could not read.
			'provisioned'       => 0,
			'provision_skipped' => 0,
			'conflicts'         => 0,
			'provision_failed'  => 0,
			'locked'            => 0,
			'revoked'           => 0,
			// The revoke phase's last step: agreement cells an earlier request could not
			// write, finished in this run.
			'agreements'        => 0,
			// The records phase's schools new to the index given their area's Administrator, and the
			// assignment emails it asked for (1.123.84).
			'assigned'          => 0,
			'assign_emails'     => 0,
		);
	}

	/**
	 * The `Y-m-d` part of an Airtable date or timestamp, or '' when there is none.
	 *
	 * Date columns arrive as `2025-06-26`; `createdTime` as `2025-07-17T13:13:11.000Z`. Only
	 * the day matters to anything that reads the index, and a value in any other shape is
	 * not a date the screens can sort.
	 *
	 * @param mixed $value Raw cell value.
	 * @return string
	 */
	private static function date_part( $value ) {
		$value = trim( WPCPM_Airtable::flatten( $value ) );

		return preg_match( '/^(\d{4}-\d{2}-\d{2})/', $value, $m ) ? $m[1] : '';
	}

	/**
	 * How many rows carry a name or a stage.
	 *
	 * @param array $rows Index rows.
	 * @return int
	 */
	private static function named_rows( array $rows ) {
		$named = 0;

		foreach ( $rows as $row ) {
			if ( '' !== trim( (string) $row['name'] ) || '' !== (string) $row['stage'] ) {
				++$named;
			}
		}

		return $named;
	}
}
