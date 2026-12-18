<?php
/**
 * Sync engine: a faithful PHP port of the upstream Python builder
 * (scripts/build_dashboard.py in WordPress/WPCredits).
 *
 * It pulls the WordPress Credits program data from Airtable, reads each
 * student's contributions timeline on profiles.wordpress.org for translation
 * activity (every page of it, through WPCT_Timeline), computes the same public
 * aggregates the GitHub dashboard shows, and stores the resulting data blob for
 * the front-end to render.
 *
 * The sync is a resumable state machine: each invocation (a step) works within a
 * wall-clock budget and, if there is more to do, hands on to the next step. This keeps
 * every request short so it survives restrictive host timeouts (e.g. WordPress.com).
 *
 * How a step hands on (since 1.8.4): it calls the site's own admin-ajax address with the
 * sync's key and does not wait for the answer, so the next step starts at once. It does not
 * lean on WordPress's scheduler for that: a step run by the scheduler cannot wake the
 * scheduler again (spawn_cron() refuses inside a scheduler run), and on a host that runs
 * the scheduler itself, minutes apart (DISABLE_WP_CRON), a sync of thirty steps stood still.
 * The scheduler is the safety net only: every step moves one watchdog event a few minutes
 * ahead, which picks the sync up again if a call is lost or a step dies. A lock keeps the
 * watchdog and a call from running a step at the same time.
 *
 * @package WPCredits_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 ); // Non-zero so a direct request (or a harness probe) cannot look like success.
}

/**
 * The sync engine itself: the resumable step machine, the Airtable fetches and the aggregates
 * they feed, the profile scrape, and the public blob the dashboard reads.
 */
class WPCT_Sync {

	/** Wall-clock budget (seconds) per invocation before yielding. */
	const TIME_BUDGET = 18;

	/** Profiles scraped per invocation cap (belt-and-suspenders with the time budget). */
	const BATCH_CAP = 40;

	/** The admin-ajax action a step calls to hand on to the next one. */
	const AJAX_ACTION = 'wpct_sync_step';

	/** Seconds until the watchdog event picks up a sync whose call was lost or whose step died. */
	const WATCHDOG = 180;

	/** The step lock's name, and the age (seconds) at which a lock belongs to a step that died. */
	const LOCK       = 'wpct_sync_step';
	const LOCK_STALE = 300;

	/** A sync that has not ended after this many steps is stopped. A full sync takes about thirty. */
	const MAX_STEPS = 600;

	/**
	 * The value of the lock row this request holds, null while it holds none.
	 *
	 * @var string|null
	 */
	private static $lock_value = null;

	/** Airtable API root. */
	const API_URL = 'https://api.airtable.com/v0';

	/**
	 * Airtable table IDs. Overridable via the `wpct_tables` filter.
	 *
	 * @return array
	 */
	public static function tables() {
		return apply_filters(
			'wpct_tables',
			array(
				'students_reports'   => 'tbljYkkVGbeoaWEtY',
				'students'           => 'tbla8GZg5x6NY7aWt',
				'mentors'            => 'tblJmEYgBWYxVuzUw',
				'institutions'       => 'tbl4V0FEbzRP7I2w2',
				'languages'          => 'tblaxEPaabmlccHWn',
				'contribution_areas' => 'tblUBEXiS3QKUCXHf',
				'countries'          => 'tbltB7GSRoTtSi4Ps',
				'lessons'            => 'tblGYMK0VpwMv3Bsy',
				'feedback'           => 'tblx3TH6fp4edQJDm',
			)
		);
	}

	/**
	 * Airtable field IDs, grouped by table. Overridable via the `wpct_fields` filter.
	 * Copied verbatim from the upstream build_dashboard.py FIELDS map.
	 *
	 * @return array
	 */
	public static function fields() {
		return apply_filters(
			'wpct_fields',
			array(
				'students_reports'   => array(
					'name'                     => 'fldyXVlkChJaO9Q47',
					'email'                    => 'fldGfPd4fF9lxAXYI',
					'status'                   => 'fldCMdqqJGAUQ9nbV',
					'institution'              => 'fldRqJlE4nwZQR3QO',
					'hours'                    => 'fld7msftOzCxAG5E3',
					'wp_profile'               => 'fld2rGCjmvTZg5DLg',
					'teams'                    => 'fldwPGiajTLTu1Vqi',
					'internship_end_date'      => 'fldLwLXupWurmimc7',
					'internship_start_date'    => 'fldeadC0FAkXAxa17',
					'first_contribution'       => 'fld9AmBSoV87iaeMU',
					'event_url'                => 'fldJODnqx8jxGn0ra',
					'website_url'              => 'fld2n1L2vcwDtlPlg',
					'lessons'                  => 'fldE1rkXbTWJe8bBq',
					'mentor'                   => 'fldSBTwMgno8ecQ2X',
					'grade_open_source'        => 'fld8OJCdWSIvt31ay',
					'grade_decisions'          => 'fldo4NPCj2kyRvgiZ',
					'grade_etiquette'          => 'fldER6s99C6hxxwg9',
					'grade_voice'              => 'fld8Utsr9D5roQYo0',
					'grade_conflict'           => 'fldwKJ8RlnXB0nytX',
					'grade_beginner_user'      => 'fldTNFxjYdNligmj5',
					'grade_intermediate_user'  => 'fldqcMjyR2jtdmxyZ',
					'grade_advanced_user'      => 'fldKK2MJbLClz6MUv',
					'grade_beginner_dev'       => 'fldGJ9A04aH2UWxTt',
					'grade_intermediate_theme' => 'fldy56jmos6xu9FvR',
					'grade_beginner_designer'  => 'fldsxMTOWSK0QUlVS',
				),
				'students'           => array(
					'full_name'           => 'fldvGRKcyRBACeX9t',
					'email'               => 'fldIj9twnzJ0oISpy',
					'start_date'          => 'fldoM2MDWAJAs2seh',
					'field_of_study'      => 'fldwVUA9HZUhZFxJL',
					'internship_end_date' => 'fld6DQEFvDcaM9PuZ',
					'wp_profile'          => 'fldqZWsRYplXlc8E4',
				),
				'mentors'            => array(
					'full_name'       => 'fldHYNbsylHn4SPQI',
					'wp_profile'      => 'fld8RNVcZ861zDRp5',
					'status'          => 'fldxe86OLwnyWqRSD',
					'country'         => 'fldEdaWeBP8er8XwM',
					'languages'       => 'fldXfYWBQgoo8LNpQ',
					'students'        => 'fld7b9hj4UG14KohI',
					'student_reports' => 'fldnbYOM2vHPwJjpg',
					'sponsored'       => 'fldFypFl2gQkUszXn',
					'sponsor_company' => 'fldtdhRzXWpfcb13w',
				),
				'institutions'       => array(
					'name'          => 'fldZQBu7XS2Z29jx4',
					'city'          => 'fldinUAUulxqjZ7d5',
					'country'       => 'fldMZYV5XmC6FbewY',
					'current_stage' => 'fld4l5x6ScLSLaJZl',
				),
				'languages'          => array(
					'name' => 'flducizfXx3Lz4cid',
				),
				'contribution_areas' => array(
					'name' => 'flduk4myvdidZsAlH',
				),
				'countries'          => array(
					'name' => 'fldtNqCEbpwdo9F2t',
				),
				'lessons'            => array(
					'f3_impact'    => 'fld5idMQUwwpiljWf',
					'f3_recommend' => 'fldKXSzK5zkGRe8OC',
					'f3_keep'      => 'fld4yTcZWUxdYiiiz',
				),
				'feedback'           => array(
					'ease'         => 'fldn7M6U4xXurEgJ2',
					'satisfaction' => 'fldJPTEix369b8NOw',
					'impact'       => 'fldxtEUsunNgjyKXV',
					'confidence'   => 'fldgnTd61qnS22D81',
					'recommend'    => 'fldZXbvOTIGad6r90',
					'keep'         => 'fld8RZMdCLYKtwcLN',
				),
			)
		);
	}

	/**
	 * The Status values that do NOT make a student a participant. Everything else does.
	 *
	 * The same rule as the upstream builder (NON_PARTICIPANT_STATUSES): the Status field says
	 * which track a student is on, so a list of the statuses that count goes stale the day a
	 * track is added, and its students drop out of the public figures without a word (it
	 * happened twice). These are stages and outcomes, which do not change with the tracks.
	 * Overridable via the `wpct_non_participant_statuses` filter, for a new outcome.
	 *
	 * @return string[]
	 */
	public static function non_participant_statuses() {
		$statuses = apply_filters( 'wpct_non_participant_statuses', array( 'Interested', 'Dropped out', 'Not moving forward', 'Paused', 'Fail', 'SPAM' ) );
		return is_array( $statuses ) ? array_values( array_filter( $statuses, 'is_string' ) ) : array();
	}

	/**
	 * The Status values of a student who never started. Everyone else with a status has joined,
	 * those who later dropped out, paused or failed included (upstream's NEVER_STARTED_STATUSES).
	 *
	 * @return string[]
	 */
	public static function never_started_statuses() {
		return array( 'Interested', 'Not moving forward', 'SPAM' );
	}

	/**
	 * The participant statuses this release knows by name. A student with any other status that
	 * is not a non-participant one still counts (it is taken for a new track); this list only
	 * lets the admin screen say that a status nobody has declared is being counted.
	 * Overridable via the `wpct_active_statuses` filter.
	 *
	 * @return string[]
	 */
	public static function active_statuses() {
		$statuses = apply_filters(
			'wpct_active_statuses',
			array(
				'In Sensei',
				'In Sensei Self-onboarding',
				'In Sensei 50h',
				'Pending graduation',
				'Intro to Contribution',
				'Developer Track',
				'Designer Track',
				'Foundations Track',
				'Foundations Track Haaga-Helia',
			)
		);
		return is_array( $statuses ) ? array_values( array_filter( $statuses, 'is_string' ) ) : array();
	}

	/**
	 * A status name as the lists are compared: lower case, trimmed; '' for anything else.
	 *
	 * @param mixed $status A status name.
	 * @return string
	 */
	private static function fold_status( $status ) {
		return is_string( $status ) ? strtolower( trim( $status ) ) : '';
	}

	/**
	 * Whether a folded status is in a list of status names.
	 *
	 * @param string   $key  What fold_status() returned.
	 * @param string[] $list Status names.
	 * @return bool
	 */
	private static function status_in( $key, array $list ) {
		return in_array( $key, array_map( array( __CLASS__, 'fold_status' ), $list ), true );
	}

	/**
	 * Whether a student with this status counts toward the figures: in the program now, or a graduate.
	 *
	 * @param mixed $status The Status name.
	 * @return bool
	 */
	public static function is_counted( $status ) {
		$key = self::fold_status( $status );
		return '' !== $key && ! self::status_in( $key, self::non_participant_statuses() );
	}

	/**
	 * Whether a student with this status is in the program now.
	 *
	 * @param mixed $status The Status name.
	 * @return bool
	 */
	public static function is_active( $status ) {
		return self::is_counted( $status ) && 'graduate' !== self::fold_status( $status );
	}

	/**
	 * Whether a student with this status started the program, whatever came of it.
	 *
	 * @param mixed $status The Status name.
	 * @return bool
	 */
	public static function has_joined( $status ) {
		$key = self::fold_status( $status );
		return '' !== $key && ! self::status_in( $key, self::never_started_statuses() );
	}

	/**
	 * Whether this release knows the status by name, as a participant status, an outcome or Graduate.
	 *
	 * @param mixed $status The Status name.
	 * @return bool
	 */
	public static function is_known( $status ) {
		$key = self::fold_status( $status );
		return 'graduate' === $key || self::status_in( $key, self::active_statuses() ) || self::status_in( $key, self::non_participant_statuses() );
	}

	/**
	 * The approved sponsors' count from the feed, or the last known count when the feed failed.
	 *
	 * @param array|WP_Error $feed          What WPCT_Feed::fetch() answered.
	 * @param mixed          $previous_blob The stored dashboard blob (`wpct_data`), if any.
	 * @return array `count` (int) and `note` ('' when the feed answered, else the error's message).
	 */
	public static function sponsor_count_from( $feed, $previous_blob ) {
		if ( is_array( $feed ) ) {
			return array(
				'count' => WPCT_Feed::approved_count( $feed ),
				'note'  => '',
			);
		}
		// The stored blob keeps the count nested under 'global', the same shape phase_finalize()
		// writes and data/seed.json ships (never a top-level 'sponsorCount'); reading anywhere
		// else silently answers 0 on every feed failure instead of the last known count.
		$previous = 0;
		if ( is_array( $previous_blob ) && isset( $previous_blob['global']['sponsorCount'] ) ) {
			$previous = (int) $previous_blob['global']['sponsorCount'];
		}
		$note = is_wp_error( $feed ) ? (string) $feed->get_error_message() : __( 'The sponsors feed did not answer.', 'wpcredits-tracker' );
		return array(
			'count' => $previous,
			'note'  => $note,
		);
	}

	/*
	---------------------------------------------------------------------
	 * State-machine control
	 * -------------------------------------------------------------------
	 */

	/**
	 * Kick off a fresh sync (called by "Sync now") and hand on to its first step.
	 */
	public static function start() {
		self::begin();
		self::watch();
		self::call_next();
	}

	/**
	 * The state of a sync that has just begun: nothing fetched yet, and a key of its own, which
	 * the call for each next step has to carry.
	 */
	private static function begin() {
		update_option(
			WPCT_OPT_STATE,
			array(
				'phase'   => 'fetch',
				'cursor'  => 0,
				'started' => time(),
				'steps'   => 0,
				'key'     => wp_generate_password( 32, false ),
			),
			false
		);
		delete_option( WPCT_OPT_LASTERR );
		// A note describes the sync that stored it; without this a stale note from a sync that
		// failed the feed can sit beside a later sync's unrelated "Last sync error" (finding 5).
		delete_option( WPCT_OPT_FEEDNOTE );
	}

	/**
	 * Move the watchdog ahead: one single event on the scheduler, WATCHDOG seconds from now.
	 * While the steps hand on to each other it never comes due. If a call is lost or a step
	 * dies, the scheduler runs it and the sync goes on from where its state says it is.
	 */
	private static function watch() {
		wp_clear_scheduled_hook( WPCT_CRON_RUN );
		wp_schedule_single_event( time() + self::WATCHDOG, WPCT_CRON_RUN );
	}

	/**
	 * Call for the next step: a request to the site's own admin-ajax address that carries the
	 * sync's key and is not waited for (the way WordPress wakes its own scheduler).
	 */
	private static function call_next() {
		$state = get_option( WPCT_OPT_STATE, array() );
		if ( ! is_array( $state ) || empty( $state['key'] ) ) {
			return;
		}
		wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				// WordPress's own filter for a request a site makes to itself (as spawn_cron() asks it).
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
				'body'      => array(
					'action' => self::AJAX_ACTION,
					'key'    => $state['key'],
				),
			)
		);
	}

	/**
	 * The call for the next step arrives here (admin-ajax, signed in or not). Only the key of
	 * the sync that is running opens it; it runs one step and nothing else.
	 */
	public static function ajax_step() {
		$state = get_option( WPCT_OPT_STATE, array() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- a call from the site to itself: the running sync's key stands in for a nonce.
		$key = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key || ! self::is_running() || ! is_array( $state ) || empty( $state['key'] ) || ! hash_equals( (string) $state['key'], $key ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		ignore_user_abort( true ); // The caller has already hung up.
		self::run_step( false );
		wp_die( '', '', array( 'response' => 200 ) );
	}

	/**
	 * The watchdog event: one step of the sync that is running, and nothing when none is.
	 * (run_step() would start a sync on an idle site; only the weekly event may do that.)
	 */
	public static function continue_sync() {
		if ( self::is_running() ) {
			self::run_step( false );
		}
	}

	/**
	 * Take the step lock, or learn that another step holds it. One row in the options table,
	 * added with INSERT IGNORE so that two requests arriving together cannot both take it.
	 *
	 * The lock talks to the table directly and never through the options API: that API answers
	 * from a cache, which on a host with a persistent object cache can go on saying "no such
	 * option" about a row that exists, and a lock that cannot be read can neither be respected
	 * nor given up.
	 *
	 * A lock older than LOCK_STALE was left by a step that died. It is taken over by deleting
	 * that very row (name and value): of two requests that find the same stale lock, only the
	 * one whose DELETE removes it goes on.
	 *
	 * @return bool Whether this request holds the lock now.
	 */
	private static function lock() {
		global $wpdb;
		$option = self::LOCK . '.lock';
		$mine   = time() . '.' . wp_generate_password( 8, false );
		$insert = "INSERT IGNORE INTO `$wpdb->options` ( `option_name`, `option_value`, `autoload` ) VALUES (%s, %s, 'no') /* LOCK */";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the atomic statements are the lock; only the table's name is interpolated.
		if ( ! $wpdb->query( $wpdb->prepare( $insert, $option, $mine ) ) ) {
			$theirs = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `$wpdb->options` WHERE option_name = %s", $option ) );
			if ( null !== $theirs ) {
				if ( (int) $theirs > time() - self::LOCK_STALE ) {
					return false; // Held by a step that is running.
				}
				if ( ! $wpdb->query( $wpdb->prepare( "DELETE FROM `$wpdb->options` WHERE option_name = %s AND option_value = %s", $option, $theirs ) ) ) {
					return false; // Another request took the stale lock over first.
				}
			}
			// Free now (given up just above, or let go between the two statements): once more.
			if ( ! $wpdb->query( $wpdb->prepare( $insert, $option, $mine ) ) ) {
				return false;
			}
		}
		// phpcs:enable

		self::$lock_value = $mine;
		return true;
	}

	/**
	 * Let the step lock go: this request's own row only. A step that ran past LOCK_STALE and
	 * had its lock taken over leaves the new holder's lock alone.
	 */
	private static function unlock() {
		global $wpdb;
		if ( null === self::$lock_value ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM `$wpdb->options` WHERE option_name = %s AND option_value = %s", self::LOCK . '.lock', self::$lock_value ) );
		self::$lock_value = null;
	}

	/**
	 * True while a sync is in progress.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = get_option( WPCT_OPT_STATE, array() );
		return is_array( $state ) && ! empty( $state['phase'] ) && ! in_array( $state['phase'], array( 'done', 'error' ), true );
	}

	/**
	 * Human-readable progress string for the admin screen.
	 *
	 * @return string
	 */
	public static function progress_label() {
		$state = get_option( WPCT_OPT_STATE, array() );
		if ( ! is_array( $state ) || empty( $state['phase'] ) ) {
			return '';
		}
		switch ( $state['phase'] ) {
			case 'fetch':
				return __( 'Fetching program data from Airtable…', 'wpcredits-tracker' );
			case 'scrape':
				$total = isset( $state['students'] ) ? count( $state['students'] ) : 0;
				$done  = (int) $state['cursor'];
				/* translators: 1: profiles processed, 2: total profiles. */
				return sprintf( __( 'Reading WordPress.org profiles (%1$d / %2$d)…', 'wpcredits-tracker' ), $done, $total );
			case 'finalize':
				return __( 'Building the dashboard…', 'wpcredits-tracker' );
			default:
				return '';
		}
	}

	/**
	 * One step of the sync. The weekly event calls it as it is, and so starts a sync on an idle
	 * site. The call for the next step and the watchdog pass false: they asked whether a sync
	 * was running before they got the lock, and the last step may have ended it in between.
	 *
	 * @param bool $may_start Whether to start a sync when none is running.
	 */
	public static function run_step( $may_start = true ) {
		$settings = wpct_get_settings();
		if ( '' === wpct_airtable_token() ) {
			self::fail( __( 'No Airtable Personal Access Token configured.', 'wpcredits-tracker' ) );
			return;
		}

		if ( ! self::lock() ) {
			// Another step is running, and hands on itself when it ends. If it has died instead,
			// its lock is not stale yet: keep a watchdog ahead so the sync is tried again later
			// (the event that brought us here was a single one and is used up).
			if ( self::is_running() ) {
				self::watch();
			}
			return;
		}

		$more = false;
		try {
			$state = get_option( WPCT_OPT_STATE, array() );
			if ( ! is_array( $state ) || empty( $state['phase'] ) || in_array( $state['phase'], array( 'done', 'error' ), true ) ) {
				if ( ! $may_start ) {
					return; // Nothing is running any more. The lock is let go below.
				}
				self::begin();
				$state = get_option( WPCT_OPT_STATE, array() );
			}

			// The watchdog first: if this step dies, the scheduler picks the sync up again.
			self::watch();

			// A sync that was in flight when the plugin was updated to 1.8.4 has no key and no count yet.
			$state['key']   = empty( $state['key'] ) ? wp_generate_password( 32, false ) : $state['key'];
			$state['steps'] = isset( $state['steps'] ) ? (int) $state['steps'] + 1 : 1;
			update_option( WPCT_OPT_STATE, $state, false );
			if ( $state['steps'] > self::MAX_STEPS ) {
				/* translators: %d: a number of steps. */
				self::fail( sprintf( __( 'The sync had not ended after %d steps and was stopped.', 'wpcredits-tracker' ), self::MAX_STEPS ) );
				return; // The lock is let go below.
			}
			$carried = array(
				'key'   => $state['key'],
				'steps' => $state['steps'],
			);

			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$deadline = time() + self::TIME_BUDGET;

			if ( 'fetch' === $state['phase'] ) {
				$state = array_merge( self::phase_fetch( $settings ), $carried );
				update_option( WPCT_OPT_STATE, $state, false );
			}

			if ( 'scrape' === $state['phase'] ) {
				$state = self::phase_scrape( $state, $deadline );
				update_option( WPCT_OPT_STATE, $state, false );
			}

			if ( 'finalize' === $state['phase'] ) {
				self::phase_finalize( $state );
				// Done: no watchdog left behind, or it would find an idle site later.
				wp_clear_scheduled_hook( WPCT_CRON_RUN );
			}

			$more = self::is_running();
		} catch ( Throwable $e ) {
			// A PHP Error too, not only an Exception: left uncaught it would leave the sync
			// "running" with a watchdog, and the same step would fail again every few minutes.
			self::fail( $e->getMessage() );
		} finally {
			self::unlock();
		}

		// Only now, with the lock let go, or the next step would find it held and stop.
		if ( $more ) {
			self::call_next();
		}
	}

	/*
	---------------------------------------------------------------------
	 * Phase 1: fetch + compute everything except translation stats
	 * -------------------------------------------------------------------
	 */

	/**
	 * Pull all Airtable tables, compute the aggregates, and build the scrape list.
	 *
	 * @param array $settings Plugin settings.
	 * @return array New state (phase => scrape).
	 * @throws Exception On API failure.
	 */
	private static function phase_fetch( $settings ) {
		$tables = self::tables();
		$fields = self::fields();

		$students_reports = self::airtable_all( $settings, $tables['students_reports'], array_values( $fields['students_reports'] ) );
		$students_recs    = self::airtable_all( $settings, $tables['students'], array_values( $fields['students'] ) );
		$mentors_recs     = self::airtable_all( $settings, $tables['mentors'], array_values( $fields['mentors'] ) );
		$institutions     = self::airtable_all( $settings, $tables['institutions'], array_values( $fields['institutions'] ) );
		$languages        = self::airtable_all( $settings, $tables['languages'], array_values( $fields['languages'] ) );
		$contrib_areas    = self::airtable_all( $settings, $tables['contribution_areas'], array_values( $fields['contribution_areas'] ) );
		$countries        = self::airtable_all( $settings, $tables['countries'], array_values( $fields['countries'] ) );
		$lessons          = self::airtable_all( $settings, $tables['lessons'], array_values( $fields['lessons'] ) );
		$feedback_recs    = self::airtable_all( $settings, $tables['feedback'], array_values( $fields['feedback'] ) );

		$F = $fields; // Shorthand.

		// ---- Lookups ------------------------------------------------------
		$institutions_lookup    = array();
		$confirmed_institutions = array();
		foreach ( $institutions as $rec ) {
			$name  = self::fv( $rec, $F['institutions']['name'] );
			$stage = self::select_name( self::fv( $rec, $F['institutions']['current_stage'] ) );
			if ( $name ) {
				$institutions_lookup[ $rec['id'] ] = array(
					'name'  => self::title_case( $name ),
					'stage' => $stage,
				);
				if ( 'confirmed' === self::status_key( $stage ) ) {
					$confirmed_institutions[ self::title_case( $name ) ] = true;
				}
			}
		}

		$contrib_lookup = array();
		foreach ( $contrib_areas as $rec ) {
			$name = self::fv( $rec, $F['contribution_areas']['name'] );
			if ( $name ) {
				$contrib_lookup[ $rec['id'] ] = self::title_case( $name );
			}
		}

		$countries_lookup = array();
		foreach ( $countries as $rec ) {
			$name = self::fv( $rec, $F['countries']['name'] );
			if ( $name ) {
				$countries_lookup[ $rec['id'] ] = self::title_case( $name );
			}
		}

		// Students table cross-reference (join on email, fall back to normalized name).
		$students_by_email = array();
		$students_by_name  = array();
		foreach ( $students_recs as $rec ) {
			$name = self::fv( $rec, $F['students']['full_name'] );
			if ( $name ) {
				$students_by_name[ self::norm_name( $name ) ] = $rec;
			}
			$email = self::fv( $rec, $F['students']['email'] );
			if ( $email ) {
				$students_by_email[ self::norm_email( $email ) ] = $rec;
			}
		}

		// ---- Status sets (keep in sync with the upstream builder) ---------
		$unknown_statuses = array();
		$graduate_key     = self::status_key( 'Graduate' );
		$dropout_key      = self::status_key( 'Dropped out' );
		$not_forward_key  = self::status_key( 'Not moving forward' );

		$institution_aliases = array(
			'cnm ingenuity' => 'Central New Mexico Community College',
		);

		$grade_fields = array(
			'grade_open_source',
			'grade_decisions',
			'grade_etiquette',
			'grade_voice',
			'grade_conflict',
			'grade_beginner_user',
			'grade_intermediate_user',
			'grade_advanced_user',
			'grade_beginner_dev',
			'grade_intermediate_theme',
			'grade_beginner_designer',
		);

		// ---- Process students --------------------------------------------
		$students          = array();
		$team_distribution = array();
		$active_count      = 0;
		$graduate_count    = 0;
		$dropout_count     = 0;
		$joined_count      = 0; // Every student who started, whatever came of it.
		$not_forward_count = 0;
		$total_hours       = 0.0;
		$fos_stats         = array();
		$first_contrib     = 0;
		$event_parts       = 0;
		$sites_created     = 0;
		$inst_quarters     = array(); // institution name => set of "y-q" keys.

		foreach ( $students_reports as $rec ) {
			$name       = self::fv( $rec, $F['students_reports']['name'] );
			$status_obj = self::fv( $rec, $F['students_reports']['status'] );
			$hours      = self::fv( $rec, $F['students_reports']['hours'] );
			$hours      = is_numeric( $hours ) ? (float) $hours : 0.0;
			$wp_profile = self::fv( $rec, $F['students_reports']['wp_profile'] );
			$end_date   = self::fv( $rec, $F['students_reports']['internship_end_date'] );
			$teams_ids  = self::fv( $rec, $F['students_reports']['teams'] );
			$teams_ids  = is_array( $teams_ids ) ? $teams_ids : array();

			$completed_courses = 0;
			foreach ( $grade_fields as $gf ) {
				if ( null !== self::fv( $rec, $F['students_reports'][ $gf ] ) ) {
					++$completed_courses;
				}
			}

			if ( ! $name ) {
				continue;
			}

			$status   = self::select_name( $status_obj );
			$status_n = self::status_key( $status_obj );

			// "Students who have joined to date": the rule the growth chart counts with, so the
			// card and the chart show one number. Graduates, dropouts and students in the
			// program do not add up to it: a student who paused or failed joined too.
			if ( self::has_joined( $status_n ) ) {
				++$joined_count;
			}

			// Tally exits before filtering.
			if ( $status_n === $dropout_key ) {
				++$dropout_count;
			} elseif ( $status_n === $not_forward_key ) {
				++$not_forward_count;
			}

			// Contributions-tab metrics (counted across all reports).
			if ( self::fv( $rec, $F['students_reports']['first_contribution'] ) ) {
				++$first_contrib;
			}
			if ( self::fv( $rec, $F['students_reports']['event_url'] ) ) {
				++$event_parts;
			}
			if ( self::fv( $rec, $F['students_reports']['website_url'] ) ) {
				++$sites_created;
			}

			// Repeat-cohort tracking: distinct year-quarters each school enrolled in.
			$fc_email = self::fv( $rec, $F['students_reports']['email'] );
			$fc_srec  = $fc_email ? ( isset( $students_by_email[ self::norm_email( $fc_email ) ] ) ? $students_by_email[ self::norm_email( $fc_email ) ] : null ) : null;
			$fc_inst  = self::fv( $rec, $F['students_reports']['institution'] );
			$fc_inst  = is_array( $fc_inst ) ? $fc_inst : array();
			if ( $fc_inst && isset( $institutions_lookup[ $fc_inst[0] ] ) ) {
				$fc_sd = ( $fc_srec ? self::parse_iso_date( self::fv( $fc_srec, $F['students']['start_date'] ) ) : null );
				if ( ! $fc_sd ) {
					$fc_sd = self::parse_iso_date( self::fv( $rec, $F['students_reports']['internship_start_date'] ) );
				}
				if ( ! $fc_sd ) {
					$fc_sd = self::parse_iso_date( isset( $rec['createdTime'] ) ? $rec['createdTime'] : null );
				}
				if ( $fc_sd ) {
					$fc_name = $institutions_lookup[ $fc_inst[0] ]['name'];
					$alias   = strtolower( trim( $fc_name ) );
					if ( isset( $institution_aliases[ $alias ] ) ) {
						$fc_name = $institution_aliases[ $alias ];
					}
					$q = (int) floor( ( $fc_sd['m'] - 1 ) / 3 );
					$inst_quarters[ $fc_name ][ $fc_sd['y'] . '-' . $q ] = true;
				}
			}

			// Only active + graduate students continue into the showcase aggregates.
			if ( ! self::is_counted( $status_n ) ) {
				continue;
			}
			// A status nobody has declared is taken for a new track and counted; the admin
			// screen names it, so a new outcome counted by mistake does not stay unseen.
			if ( ! self::is_known( $status_n ) ) {
				$status_label                      = self::select_name( self::fv( $rec, $F['students_reports']['status'] ) );
				$status_label                      = is_string( $status_label ) ? trim( $status_label ) : $status_n;
				$unknown_statuses[ $status_label ] = isset( $unknown_statuses[ $status_label ] ) ? $unknown_statuses[ $status_label ] + 1 : 1;
			}

			$is_graduate = ( $status_n === $graduate_key );

			// Teams.
			$teams = array();
			foreach ( $teams_ids as $tid ) {
				if ( isset( $contrib_lookup[ $tid ] ) ) {
					$team_name                       = $contrib_lookup[ $tid ];
					$teams[]                         = $team_name;
					$team_distribution[ $team_name ] = isset( $team_distribution[ $team_name ] ) ? $team_distribution[ $team_name ] + 1 : 1;
				}
			}

			// Field of study (email first, then normalized name).
			$field_of_study = null;
			$email_key      = $fc_email ? self::norm_email( $fc_email ) : '';
			$name_key       = self::norm_name( $name );
			$student_rec    = isset( $students_by_email[ $email_key ] ) ? $students_by_email[ $email_key ] : ( isset( $students_by_name[ $name_key ] ) ? $students_by_name[ $name_key ] : null );
			if ( $student_rec ) {
				$fos_obj        = self::fv( $student_rec, $F['students']['field_of_study'] );
				$field_of_study = self::select_name( $fos_obj );
			}

			if ( $is_graduate ) {
				++$graduate_count;
			} else {
				++$active_count;
			}
			$total_hours += $hours;

			if ( $field_of_study ) {
				if ( ! isset( $fos_stats[ $field_of_study ] ) ) {
					$fos_stats[ $field_of_study ] = array(
						'active'    => 0,
						'graduated' => 0,
					);
				}
				if ( $is_graduate ) {
					++$fos_stats[ $field_of_study ]['graduated'];
				} else {
					++$fos_stats[ $field_of_study ]['active'];
				}
			}

			$students[] = array(
				'status'        => $status,
				'is_graduate'   => $is_graduate,
				'fieldOfStudy'  => $field_of_study,
				'total_strings' => 0, // Filled in during the scrape phase.
				'wp_username'   => self::extract_wp_username( $wp_profile ),
				'courses'       => $completed_courses + ( $is_graduate ? 1 : 0 ),
			);
		}

		// ---- Mentors (only the aggregate figures the public blob needs) ---
		$active_mentors   = 0;
		$vetted_mentors   = 0;
		$mentor_countries = array();
		foreach ( $mentors_recs as $rec ) {
			$name = self::fv( $rec, $F['mentors']['full_name'] );
			if ( ! $name ) {
				continue;
			}
			$status_n = self::status_key( self::fv( $rec, $F['mentors']['status'] ) );
			if ( self::status_key( 'Vetted - positive' ) === $status_n ) {
				++$vetted_mentors;
			}
			if ( self::status_key( 'Active' ) !== $status_n ) {
				continue;
			}
			++$active_mentors;
			$country_ids = self::fv( $rec, $F['mentors']['country'] );
			$country_ids = is_array( $country_ids ) ? $country_ids : array();
			foreach ( $country_ids as $cid ) {
				if ( isset( $countries_lookup[ $cid ] ) ) {
					$cname                      = $countries_lookup[ $cid ];
					$mentor_countries[ $cname ] = isset( $mentor_countries[ $cname ] ) ? $mentor_countries[ $cname ] + 1 : 1;
				}
			}
		}

		// ---- Sponsors -----------------------------------------------------
		// Since 1.5.0 the count comes from the WordPress Education Dashboard's sponsors feed,
		// the record the program keeps its sponsors in; the Airtable Sponsors table is no longer
		// read. A feed that does not answer keeps the last count rather than failing the sync:
		// the other figures do not depend on it, and the note is shown on the settings page.
		$feed_answer       = WPCT_Feed::fetch( WPCT_Feed::url( $settings ) );
		$sponsor           = self::sponsor_count_from( $feed_answer, get_option( WPCT_OPT_DATA, false ) );
		$approved_sponsors = $sponsor['count'];
		update_option( WPCT_OPT_FEEDNOTE, $sponsor['note'], false );

		// ---- Confirmed partner institutions by country --------------------
		$inst_countries = array();
		$marker_rows    = array();
		foreach ( $institutions as $rec ) {
			if ( self::status_key( self::fv( $rec, $F['institutions']['current_stage'] ) ) !== 'confirmed' ) {
				continue;
			}
			$country_ids = self::fv( $rec, $F['institutions']['country'] );
			$country_ids = is_array( $country_ids ) ? $country_ids : array();

			// The partner map: the institution under its city (1.7.0). Confirmed institutions
			// only, the same ones the country count is made of.
			$marker_name    = self::fv( $rec, $F['institutions']['name'] );
			$marker_city    = self::fv( $rec, $F['institutions']['city'] );
			$marker_country = '';
			foreach ( $country_ids as $cid ) {
				if ( isset( $countries_lookup[ $cid ] ) ) {
					$marker_country = $countries_lookup[ $cid ];
					break;
				}
			}
			$marker_rows[] = array(
				'name'    => is_string( $marker_name ) ? self::title_case( $marker_name ) : '',
				'city'    => is_string( $marker_city ) ? $marker_city : '',
				'country' => $marker_country,
			);
			foreach ( $country_ids as $cid ) {
				if ( isset( $countries_lookup[ $cid ] ) ) {
					$cname                    = $countries_lookup[ $cid ];
					$inst_countries[ $cname ] = isset( $inst_countries[ $cname ] ) ? $inst_countries[ $cname ] + 1 : 1;
				}
			}
		}

		// ---- Growth over time --------------------------------------------
		$growth = self::build_growth( $students_reports, $lessons, $students_by_email, $F, $graduate_key );

		// ---- Feedback aggregate ------------------------------------------
		$feedback = self::build_feedback( $feedback_recs, $F );

		// ---- Repeat schools ----------------------------------------------
		$today           = array(
			'y' => (int) gmdate( 'Y' ),
			'q' => (int) floor( ( (int) gmdate( 'n' ) - 1 ) / 3 ),
		);
		$current_quarter = $today['y'] * 4 + $today['q'];
		$eligible        = array();
		foreach ( $inst_quarters as $iname => $qset ) {
			if ( empty( $qset ) ) {
				continue;
			}
			$min = PHP_INT_MAX;
			foreach ( array_keys( $qset ) as $qk ) {
				list( $qy, $qq ) = array_map( 'intval', explode( '-', $qk ) );
				$min             = min( $min, $qy * 4 + $qq );
			}
			if ( $min < $current_quarter ) {
				$eligible[ $iname ] = $qset;
			}
		}
		$repeat_total = count( $eligible );
		$repeat_count = 0;
		foreach ( $eligible as $qset ) {
			if ( count( $qset ) >= 2 ) {
				++$repeat_count;
			}
		}
		$repeat_schools = array(
			'pct'    => $repeat_total ? (int) round( 100 * $repeat_count / $repeat_total ) : null,
			'count'  => $repeat_count,
			'total'  => $repeat_total,
			'tooNew' => count( $inst_quarters ) - $repeat_total,
		);

		// ---- Global stats -------------------------------------------------
		$total_courses = 0;
		foreach ( $students as $s ) {
			$total_courses += (int) $s['courses'];
		}

		$partner_map = WPCT_Markers::build( $marker_rows, WPCT_Markers::coords() );

		$global = array(
			'activeStudents'      => $active_count,
			'studentsJoined'      => $joined_count,
			'graduates'           => $graduate_count,
			'dropouts'            => $dropout_count,
			'notMovingForward'    => $not_forward_count,
			'totalHours'          => (int) round( $total_hours ),
			'partnerInstitutions' => count( $confirmed_institutions ),
			'sponsorCount'        => $approved_sponsors,
			'activeMentors'       => $active_mentors,
			'vettedMentors'       => $vetted_mentors,
			'teamDistribution'    => $team_distribution,
			'totalCourses'        => $total_courses,
			'instCountries'       => $inst_countries,
			'mentorCountries'     => $mentor_countries,
			'fieldOfStudy'        => $fos_stats,
			'firstContributions'  => $first_contrib,
			'eventParticipants'   => $event_parts,
			'sitesCreated'        => $sites_created,
			'repeatSchools'       => $repeat_schools,
			'partnerMarkers'      => $partner_map['markers'],
			'mapSkipped'          => $partner_map['skipped'],
			'unknownStatuses'     => $unknown_statuses,
		);

		return array(
			'phase'             => $students ? 'scrape' : 'finalize',
			'cursor'            => 0,
			'students'          => $students,
			'global'            => $global,
			'growth'            => $growth,
			'feedback'          => $feedback,
			'translationTotals' => array(
				'suggested'  => 0,
				'translated' => 0,
				'reviewed'   => 0,
				'total'      => 0,
			),
			'profiles'          => self::profiles_tally( array() ),
			'started'           => time(),
		);
	}

	/**
	 * Build the monthly growth series (joined vs graduated, cumulative joined).
	 *
	 * @param array  $reports           Students-reports records.
	 * @param array  $lessons           Lessons records.
	 * @param array  $students_by_email Email => student record.
	 * @param array  $F                 Field-id map.
	 * @param string $graduate_key     Normalized "Graduate" status key.
	 * @return array
	 */
	private static function build_growth( $reports, $lessons, $students_by_email, $F, $graduate_key ) {
		// Form-3 submission dates keyed by lessons record id.
		$form3_date = array();
		foreach ( $lessons as $rec ) {
			$is_form3 = false;
			foreach ( array( 'f3_impact', 'f3_recommend', 'f3_keep' ) as $f ) {
				if ( null !== self::fv( $rec, $F['lessons'][ $f ] ) ) {
					$is_form3 = true;
					break;
				}
			}
			if ( $is_form3 ) {
				$d = self::parse_iso_date( isset( $rec['createdTime'] ) ? $rec['createdTime'] : null );
				if ( $d ) {
					$form3_date[ $rec['id'] ] = $d;
				}
			}
		}

		$current_month = gmdate( 'Y-m' );

		$joined_by_month    = array();
		$graduated_by_month = array();
		foreach ( $reports as $rec ) {
			$status_n = self::status_key( self::fv( $rec, $F['students_reports']['status'] ) );
			if ( ! self::has_joined( $status_n ) ) {
				continue;
			}
			$created = self::parse_iso_date( isset( $rec['createdTime'] ) ? $rec['createdTime'] : null );

			$email = self::fv( $rec, $F['students_reports']['email'] );
			$srec  = $email && isset( $students_by_email[ self::norm_email( $email ) ] ) ? $students_by_email[ self::norm_email( $email ) ] : null;
			$start = $srec ? self::parse_iso_date( self::fv( $srec, $F['students']['start_date'] ) ) : null;
			if ( ! $start ) {
				$start = self::parse_iso_date( self::fv( $rec, $F['students_reports']['internship_start_date'] ) );
			}
			if ( ! $start ) {
				$start = $created;
			}
			$mk = self::month_key( $start );
			if ( $mk && $mk <= $current_month ) {
				$joined_by_month[ $mk ] = isset( $joined_by_month[ $mk ] ) ? $joined_by_month[ $mk ] + 1 : 1;
			}

			if ( $status_n === $graduate_key ) {
				$lesson_ids = self::fv( $rec, $F['students_reports']['lessons'] );
				$lesson_ids = is_array( $lesson_ids ) ? $lesson_ids : array();
				$grad_date  = null;
				$min_serial = PHP_INT_MAX;
				foreach ( $lesson_ids as $lid ) {
					if ( isset( $form3_date[ $lid ] ) ) {
						$serial = $form3_date[ $lid ]['y'] * 372 + $form3_date[ $lid ]['m'] * 31 + $form3_date[ $lid ]['d'];
						if ( $serial < $min_serial ) {
							$min_serial = $serial;
							$grad_date  = $form3_date[ $lid ];
						}
					}
				}
				if ( ! $grad_date ) {
					$grad_date = self::parse_iso_date( self::fv( $rec, $F['students_reports']['internship_end_date'] ) );
				}
				$mk = self::month_key( $grad_date );
				if ( $mk && $mk <= $current_month ) {
					$graduated_by_month[ $mk ] = isset( $graduated_by_month[ $mk ] ) ? $graduated_by_month[ $mk ] + 1 : 1;
				}
			}
		}

		$growth     = array(
			'months'           => array(),
			'joined'           => array(),
			'graduated'        => array(),
			'cumulativeJoined' => array(),
		);
		$all_months = array_unique( array_merge( array_keys( $joined_by_month ), array_keys( $graduated_by_month ) ) );
		if ( $all_months ) {
			sort( $all_months );
			$first = $all_months[0];
			$y     = (int) substr( $first, 0, 4 );
			$m     = (int) substr( $first, 5, 2 );
			$cy    = (int) substr( $current_month, 0, 4 );
			$cm    = (int) substr( $current_month, 5, 2 );
			$cum   = 0;
			while ( ( $y * 12 + $m ) <= ( $cy * 12 + $cm ) ) {
				$mk                           = sprintf( '%04d-%02d', $y, $m );
				$cum                         += isset( $joined_by_month[ $mk ] ) ? $joined_by_month[ $mk ] : 0;
				$growth['months'][]           = $mk;
				$growth['joined'][]           = isset( $joined_by_month[ $mk ] ) ? $joined_by_month[ $mk ] : 0;
				$growth['graduated'][]        = isset( $graduated_by_month[ $mk ] ) ? $graduated_by_month[ $mk ] : 0;
				$growth['cumulativeJoined'][] = $cum;
				if ( $m < 12 ) {
					++$m;
				} else {
					$m = 1;
					++$y;
				}
			}
		}
		return $growth;
	}

	/**
	 * Build the aggregate feedback figures (experience-only, no individuals).
	 *
	 * @param array $recs Feedback records.
	 * @param array $F    Field-id map.
	 * @return array
	 */
	private static function build_feedback( $recs, $F ) {
		$rating_avg = static function ( $field ) use ( $recs, $F ) {
			$vals = array();
			foreach ( $recs as $r ) {
				$v = self::fv( $r, $F['feedback'][ $field ] );
				if ( is_int( $v ) || is_float( $v ) ) {
					$vals[] = $v;
				}
			}
			if ( ! $vals ) {
				return array(
					'avg' => null,
					'n'   => 0,
				);
			}
			return array(
				'avg' => round( array_sum( $vals ) / count( $vals ), 1 ),
				'n'   => count( $vals ),
			);
		};

		$pct_positive = static function ( $field, $positive ) use ( $recs, $F ) {
			$keys = array();
			foreach ( $recs as $r ) {
				$k = self::status_key( self::fv( $r, $F['feedback'][ $field ] ) );
				if ( $k ) {
					$keys[] = $k;
				}
			}
			if ( ! $keys ) {
				return array(
					'pct' => null,
					'n'   => 0,
				);
			}
			$pos = 0;
			foreach ( $keys as $k ) {
				if ( isset( $positive[ $k ] ) ) {
					++$pos;
				}
			}
			return array(
				'pct' => (int) round( 100 * $pos / count( $keys ) ),
				'n'   => count( $keys ),
			);
		};

		$conf_labels = array(
			'very confident'     => 'Very confident',
			'confident'          => 'Confident',
			'neutral'            => 'Neutral',
			'not very confident' => 'Not very confident',
		);
		$conf_counts = array(
			'Very confident'     => 0,
			'Confident'          => 0,
			'Neutral'            => 0,
			'Not very confident' => 0,
		);
		$conf_n      = 0;
		foreach ( $recs as $r ) {
			$k = self::status_key( self::fv( $r, $F['feedback']['confidence'] ) );
			if ( isset( $conf_labels[ $k ] ) ) {
				++$conf_counts[ $conf_labels[ $k ] ];
				++$conf_n;
			}
		}

		// NOTE: no overall "responses" count. A Feedback row is pre-created for
		// every student whether or not they answer, so counting rows overstates
		// the sample; each metric carries its own honest denominator (n) instead.
		return array(
			'ratings'    => array(
				'ease'         => $rating_avg( 'ease' ),
				'satisfaction' => $rating_avg( 'satisfaction' ),
				'impact'       => $rating_avg( 'impact' ),
			),
			'recommend'  => $pct_positive( 'recommend', array( 'likely' => true ) ),
			'keep'       => $pct_positive( 'keep', array( 'likely' => true ) ),
			'confidence' => array(
				'dist' => $conf_counts,
				'n'    => $conf_n,
			),
		);
	}

	/*
	---------------------------------------------------------------------
	 * Phase 2: scrape WordPress.org profiles for translation stats
	 * -------------------------------------------------------------------
	 */

	/**
	 * Scrape profiles within the time budget; resumable via the cursor.
	 *
	 * A profile's timeline can run to many pages, so the place inside one is resumable too:
	 * when the budget runs out partway, WPCT_Timeline::stats() hands back where it stopped,
	 * the state keeps that under `paging`, and the cursor stays on the profile until a later
	 * step has read it to the end. Its strings are added up once, then.
	 *
	 * @param array $state    Current state.
	 * @param int   $deadline Unix time to stop by.
	 * @return array Updated state.
	 */
	private static function phase_scrape( $state, $deadline ) {
		$total     = count( $state['students'] );
		$processed = 0;
		$tally     = self::profiles_tally( $state );

		while ( $state['cursor'] < $total && time() < $deadline && $processed < self::BATCH_CAP ) {
			$idx      = $state['cursor'];
			$username = isset( $state['students'][ $idx ]['wp_username'] ) ? $state['students'][ $idx ]['wp_username'] : '';
			if ( $username ) {
				$stats = WPCT_Timeline::stats( $username, $deadline, isset( $state['paging'] ) ? $state['paging'] : null );
				if ( isset( $stats['resume'] ) ) {
					// Out of time inside this profile's timeline: keep the place, not the cursor.
					$state['paging'] = $stats['resume'];
					break;
				}
				unset( $state['paging'] );
				$state['students'][ $idx ]['total_strings'] = $stats['total'];
				$state['translationTotals']['suggested']   += $stats['suggested'];
				$state['translationTotals']['translated']  += $stats['translated'];
				$state['translationTotals']['reviewed']    += $stats['reviewed'];
				$state['translationTotals']['total']       += $stats['total'];

				// Counts only, never usernames: this is all the sync keeps about how a
				// profile read went, and all the settings page is shown.
				++$tally['read'];
				$tally['withStrings'] += $stats['total'] > 0 ? 1 : 0;
				$tally['failed']      += $stats['failed'] ? 1 : 0;
				$tally['partial']     += $stats['partial'] ? 1 : 0;
				$tally['capped']      += $stats['capped'] ? 1 : 0;
			}
			++$state['cursor'];
			++$processed;
		}

		$state['profiles'] = $tally;
		if ( $state['cursor'] >= $total ) {
			$state['phase'] = 'finalize';
		}
		return $state;
	}

	/**
	 * The running tally of profile reads in a sync's state, every count present.
	 *
	 * A sync that was in flight when the plugin was updated to 1.5.1 carries no tally yet;
	 * it starts from zero here instead of tripping on the missing key.
	 *
	 * @param mixed $state The sync state.
	 * @return array `read` (profiles asked), `withStrings` (those with translation activity),
	 *               `failed` (could not be fetched, counted as 0), `partial` (counted from the
	 *               profile page alone) and `capped` (cut at the page limit).
	 */
	private static function profiles_tally( $state ) {
		$tally = array();
		foreach ( array( 'read', 'withStrings', 'failed', 'partial', 'capped' ) as $key ) {
			$tally[ $key ] = isset( $state['profiles'][ $key ] ) ? (int) $state['profiles'][ $key ] : 0;
		}
		return $tally;
	}

	/**
	 * What fell short of a whole timeline in a sync's profile reads, as sentences for the
	 * settings page. The plugin's stand-in for the upstream build's log warnings, and like
	 * them it names no one: the tally holds counts only.
	 *
	 * @param mixed $tally The stored tally (`WPCT_OPT_PROFILES`), if any.
	 * @return string[] One sentence per kind of shortfall; none when every profile was read whole.
	 */
	public static function profile_warnings( $tally ) {
		$out = array();
		if ( ! is_array( $tally ) ) {
			return $out;
		}
		$failed  = isset( $tally['failed'] ) ? (int) $tally['failed'] : 0;
		$partial = isset( $tally['partial'] ) ? (int) $tally['partial'] : 0;
		$capped  = isset( $tally['capped'] ) ? (int) $tally['capped'] : 0;

		if ( $failed > 0 ) {
			/* translators: %s: number of profiles. */
			$out[] = sprintf( _n( '%s profile could not be fetched and counts as 0.', '%s profiles could not be fetched and count as 0.', $failed, 'wpcredits-tracker' ), number_format_i18n( $failed ) );
		}
		if ( $partial > 0 ) {
			// A jump here means WordPress.org changed its timeline and the totals are back
			// to the profile page's newest rows only.
			/* translators: %s: number of profiles. */
			$out[] = sprintf( _n( '%s profile was counted from its newest rows only, because its timeline could not be paged.', '%s profiles were counted from their newest rows only, because their timelines could not be paged.', $partial, 'wpcredits-tracker' ), number_format_i18n( $partial ) );
		}
		if ( $capped > 0 ) {
			/* translators: 1: number of profiles, 2: the page limit. */
			$out[] = sprintf( _n( '%1$s profile has a timeline longer than the limit of %2$s pages; the pages read were counted.', '%1$s profiles have a timeline longer than the limit of %2$s pages; the pages read were counted.', $capped, 'wpcredits-tracker' ), number_format_i18n( $capped ), number_format_i18n( WPCT_Timeline::max_pages() ) );
		}
		return $out;
	}

	/*
	---------------------------------------------------------------------
	 * Phase 3: assemble + publish the public data blob
	 * -------------------------------------------------------------------
	 */

	/**
	 * Store the final public data blob and mark the sync complete.
	 *
	 * @param array $state Current state.
	 */
	private static function phase_finalize( $state ) {
		// Public rows only: anonymous, exactly the fields the front-end reads.
		$public_students = array();
		foreach ( $state['students'] as $s ) {
			$public_students[] = array(
				'status'        => $s['status'],
				'is_graduate'   => (bool) $s['is_graduate'],
				'fieldOfStudy'  => $s['fieldOfStudy'],
				'total_strings' => (int) $s['total_strings'],
			);
		}

		$blob = array(
			'global'            => $state['global'],
			'translationTotals' => $state['translationTotals'],
			'growth'            => $state['growth'],
			'feedback'          => $state['feedback'],
			'students'          => $public_students,
		);

		update_option( WPCT_OPT_DATA, $blob, false );
		update_option( WPCT_OPT_PROFILES, self::profiles_tally( $state ), false );
		update_option( WPCT_OPT_LASTSYNC, time() );
		delete_option( WPCT_OPT_LASTERR );

		$state['phase'] = 'done';
		update_option( WPCT_OPT_STATE, $state, false );
	}

	/*
	---------------------------------------------------------------------
	 * Airtable transport
	 * -------------------------------------------------------------------
	 */

	/**
	 * Fetch every record from an Airtable table (paginated), requesting fields
	 * by ID. Falls back to fetching all fields if Airtable rejects the field
	 * list with a 422 (a mapped field was renamed/deleted), matching upstream.
	 *
	 * @param array  $settings  Plugin settings.
	 * @param string $table_id  Table id.
	 * @param array  $field_ids Field ids to request.
	 * @return array Records.
	 * @throws Exception On API failure.
	 */
	private static function airtable_all( $settings, $table_id, $field_ids ) {
		$records          = array();
		$offset           = '';
		$use_field_filter = ! empty( $field_ids );

		do {
			$args = array(
				'pageSize'              => 100,
				'returnFieldsByFieldId' => 'true',
			);
			if ( $use_field_filter ) {
				$args['fields'] = $field_ids;
			}
			if ( $offset ) {
				$args['offset'] = $offset;
			}

			$url = self::API_URL . '/' . rawurlencode( $settings['base_id'] ) . '/' . rawurlencode( $table_id )
				. '?' . self::build_query( $args );

			$resp = wp_remote_get(
				$url,
				array(
					'timeout' => 20,
					'headers' => array( 'Authorization' => 'Bearer ' . wpct_airtable_token() ),
				)
			);

			if ( is_wp_error( $resp ) ) {
				throw new Exception( 'Airtable request failed: ' . esc_html( $resp->get_error_message() ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );

			// 422 with a field filter: a requested field id is gone. Drop the
			// filter and restart this table so the build degrades gracefully.
			if ( 422 === $code && $use_field_filter ) {
				$use_field_filter = false;
				$records          = array();
				$offset           = '';
				continue;
			}

			$body = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( 200 !== $code ) {
				$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : ( 'HTTP ' . $code );
				throw new Exception( 'Airtable error: ' . esc_html( $msg ) );
			}

			if ( ! empty( $body['records'] ) ) {
				$records = array_merge( $records, $body['records'] );
			}
			$offset = isset( $body['offset'] ) ? $body['offset'] : '';
		} while ( $offset );

		return $records;
	}

	/**
	 * Build an Airtable query string, expanding array params (fields[]) correctly.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	private static function build_query( $args ) {
		$parts = array();
		foreach ( $args as $key => $value ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $v ) {
					$parts[] = rawurlencode( $key ) . '%5B%5D=' . rawurlencode( $v ); // One key[]=value pair per array value.
				}
			} else {
				$parts[] = rawurlencode( $key ) . '=' . rawurlencode( $value );
			}
		}
		return implode( '&', $parts );
	}

	/*
	---------------------------------------------------------------------
	 * Helpers (ports of the upstream Python helpers)
	 * -------------------------------------------------------------------
	 */

	/**
	 * Safely read a field value from an Airtable record.
	 *
	 * @param array  $record   Record.
	 * @param string $field_id Field id.
	 * @return mixed|null
	 */
	private static function fv( $record, $field_id ) {
		return isset( $record['fields'][ $field_id ] ) ? $record['fields'][ $field_id ] : null;
	}

	/**
	 * Extract the display name from a single-select value (array or scalar).
	 *
	 * Select names are third-party text, chosen by whoever administers the
	 * Airtable base, and some of them are rendered on the public dashboard, so
	 * they are stripped of markup here rather than trusted downstream.
	 *
	 * @param mixed $value Value.
	 * @return mixed|null
	 */
	private static function select_name( $value ) {
		if ( is_array( $value ) ) {
			$value = isset( $value['name'] ) ? $value['name'] : null;
		}
		return is_string( $value ) ? sanitize_text_field( $value ) : $value;
	}

	/**
	 * Normalize a select value for tolerant comparison (trim + casefold).
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	private static function status_key( $value ) {
		$name = self::select_name( $value );
		if ( ! is_string( $name ) ) {
			return null;
		}
		return strtolower( trim( $name ) );
	}

	/**
	 * Title-case a string, keeping Spanish prepositions lower and parenthesized
	 * acronyms upper, mirroring the upstream title_case().
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function title_case( $text ) {
		if ( ! $text ) {
			return $text;
		}
		$lower = array( 'de', 'del', 'la', 'las', 'los', 'el', 'en', 'y', 'e', 'al' );
		$words = preg_split( '/\s+/u', trim( $text ) );
		$out   = array();
		foreach ( $words as $i => $word ) {
			if ( false !== strpos( $word, '(' ) && false !== strpos( $word, ')' ) ) {
				$out[] = $word;
			} elseif ( 0 === $i ) {
				$out[] = self::py_capitalize( $word );
			} elseif ( in_array( mb_strtolower( $word, 'UTF-8' ), $lower, true ) ) {
				$out[] = mb_strtolower( $word, 'UTF-8' );
			} else {
				$out[] = self::py_capitalize( $word );
			}
		}
		return implode( ' ', $out );
	}

	/**
	 * Python str.capitalize(): first char upper, the rest lower.
	 *
	 * @param string $word Word.
	 * @return string
	 */
	private static function py_capitalize( $word ) {
		if ( '' === $word ) {
			return $word;
		}
		return mb_strtoupper( mb_substr( $word, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_strtolower( mb_substr( $word, 1, null, 'UTF-8' ), 'UTF-8' );
	}

	/**
	 * Extract a WordPress.org username from a profile URL.
	 *
	 * @param mixed $url Raw value.
	 * @return string|null
	 */
	private static function extract_wp_username( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || false === strpos( $url, 'profiles.wordpress.org' ) ) {
			return null;
		}
		$parts = explode( '/', rtrim( $url, '/' ) );
		$last  = end( $parts );
		return $last ? $last : null;
	}

	/**
	 * Parse an ISO date/datetime string to ['y','m','d'] or null.
	 *
	 * @param mixed $s Value.
	 * @return array|null
	 */
	private static function parse_iso_date( $s ) {
		if ( ! is_string( $s ) || strlen( $s ) < 10 ) {
			return null;
		}
		$y = (int) substr( $s, 0, 4 );
		$m = (int) substr( $s, 5, 2 );
		$d = (int) substr( $s, 8, 2 );
		if ( $m < 1 || $m > 12 || $d < 1 || $d > 31 ) {
			return null;
		}
		return array(
			'y' => $y,
			'm' => $m,
			'd' => $d,
		);
	}

	/**
	 * YYYY-MM bucket for a parsed date.
	 *
	 * @param array|null $d Parsed date.
	 * @return string|null
	 */
	private static function month_key( $d ) {
		return $d ? sprintf( '%04d-%02d', $d['y'], $d['m'] ) : null;
	}

	/**
	 * Normalize an email for matching.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private static function norm_email( $email ) {
		return strtolower( trim( (string) $email ) );
	}

	/**
	 * Normalize a name for matching (collapse whitespace, lowercase).
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function norm_name( $name ) {
		return trim( preg_replace( '/\s+/u', ' ', mb_strtolower( (string) $name, 'UTF-8' ) ) );
	}

	/**
	 * Record a sync failure.
	 *
	 * @param string $message Error message.
	 */
	private static function fail( $message ) {
		update_option( WPCT_OPT_LASTERR, $message );
		$state          = get_option( WPCT_OPT_STATE, array() );
		$state          = is_array( $state ) ? $state : array();
		$state['phase'] = 'error';
		update_option( WPCT_OPT_STATE, $state, false );
		// A sync that has stopped is not picked up again by the watchdog.
		wp_clear_scheduled_hook( WPCT_CRON_RUN );
	}
}
