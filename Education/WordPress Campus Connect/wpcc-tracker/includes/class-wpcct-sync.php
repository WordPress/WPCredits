<?php
/**
 * Daily sync. Reads the Campus Connect snapshot this site holds for the reporting
 * spine and the WordCamps table for coordinates, joins them on WordCamp ID, and
 * stores the normalised blob in wpcct_data.
 *
 * @package WPCC_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCCT_Sync {

	/**
	 * Where the reporting spine is read from.
	 *
	 * The only place: a plugin on this site is asked for a snapshot it has
	 * already read from WordCamp Central. There used to be a second path, two
	 * hops through an Airtable base; that base has no writer left, so 2.0.0
	 * removed it. The constant stays because the blob records which path built
	 * it, and a blob built before the switch truthfully says the other one.
	 */
	const SOURCE_CONNECTOR = 'connector';

	/**
	 * Filter a provider answers with its Campus Connect snapshot.
	 *
	 * Owned by campus-connect-central-feed, which documents the contract. A
	 * filter rather than a class call so this plugin does not depend on that
	 * one being loaded, or loaded first.
	 */
	const PROVIDER_FILTER = 'wcac_campus_connect_export';

	/**
	 * Action the provider fires once it has stored a new snapshot.
	 *
	 * Listening to it is what keeps the published figures close to the snapshot
	 * behind them. Without it this plugin learns about a new snapshot on its own
	 * daily run, and on a site whose cron only runs when something asks it to,
	 * that can be the best part of a day later.
	 *
	 * Owned by campus-connect-central-feed as WCAC_Campus_Snapshot::UPDATED_ACTION.
	 * The name is a contract between two plugins that cannot see each other's
	 * code, so both sides assert the literal in their own suite: a rename that
	 * slipped through would stop the dashboard updating and report nothing.
	 */
	const PROVIDER_UPDATED_ACTION = 'wcac_campus_snapshot_updated';

	/**
	 * Fewest events that can be a real reading of the report.
	 *
	 * The report has carried between 142 and 177 rows. A handful means a
	 * filter, a renamed field or a broken provider, not a shrunken programme,
	 * and publishing it would blank the dashboard. Applied to both sources, so
	 * neither path can be the lenient one.
	 */
	const MIN_ROWS = 50;

	/**
	 * Option holding the current/last sync's progress. A plain (non-autoload)
	 * option rather than a transient: WordPress always writes an option's
	 * value to the wp_options table on update() regardless of whether an
	 * external object cache is active, whereas set_transient()/get_transient()
	 * skip the DB entirely and live only in the object cache once a
	 * persistent external cache is present (as it is on the target host).
	 * Using a plain option guarantees a durable, DB-backed write that any
	 * PHP worker process can read, independent of that assumption.
	 */
	const OPT_PROGRESS = 'wpcct_sync_progress';

	/**
	 * Option holding a short-lived run lock. Two syncs must never overlap:
	 * they share the single OPT_PROGRESS record, so run B's 'starting'
	 * re-stamps started_at and run A's poller sees the stage go backwards,
	 * and whichever run finishes last silently wins the stored blob.
	 */
	const OPT_LOCK = 'wpcct_sync_lock';

	/**
	 * The settings option versions before 2.0.0 stored.
	 *
	 * Nothing reads it any more. It is named here only so the upgrade can
	 * delete it.
	 *
	 * @var string
	 */
	const OPT_SETTINGS = 'wpcct_settings';

	/**
	 * The plugin version the last upgrade ran for.
	 *
	 * @var string
	 */
	const OPT_VERSION = 'wpcct_version';

	/**
	 * Seconds after which a held lock is treated as abandoned. A sync that
	 * dies hard (fatal, worker killed) never reaches release_lock(), so the
	 * lock must expire on its own or manual sync is wedged forever. Well
	 * above a realistic run, well below "come back tomorrow": 15 minutes.
	 */
	const LOCK_TTL = 900;

	/** Ordered stage keys, used to compute a discrete step position. */
	const STAGES = array( 'starting', 'events', 'coords', 'saving', 'done' );

	/** @var WPCCT_Sync|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( WPCCT_CRON_SYNC, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'init', array( __CLASS__, 'maybe_schedule' ) );
		add_action( self::PROVIDER_UPDATED_ACTION, array( __CLASS__, 'on_provider_update' ) );
	}

	/**
	 * Rebuild as soon as the provider has stored a new snapshot.
	 *
	 * Inline, in the provider's own request, rather than by scheduling a run
	 * for "now". A single event would wait for the next time cron is asked to
	 * run, which on this site is the problem being solved rather than the
	 * solution. On the connector source the rebuild costs no HTTP at all -- it
	 * reads a filter and normalises 180-odd rows -- so doing it here is cheap
	 * enough to be the obvious choice.
	 *
	 * The daily schedule stays. This makes it a backstop rather than the only
	 * way figures ever refresh.
	 *
	 * @param array $summary read_at, rows and coords, for the log. Unused here:
	 *                       run() reads the snapshot itself rather than trusting
	 *                       a payload it did not fetch.
	 * @return void
	 */
	public static function on_provider_update( $summary = array() ) {
		// Deliberately not reported on failure beyond what run() already does:
		// it sets the last-error option and the progress record, which the
		// settings screen renders, and a second channel would only disagree.
		self::run();
	}

	/**
	 * The blob the front end renders. Falls back to the bundled seed so the
	 * plugin is never blank before its first sync.
	 *
	 * @return array
	 */
	public static function data() {
		$data = get_option( WPCCT_OPT_DATA, array() );
		if ( is_array( $data ) && ! empty( $data['totals'] ) ) {
			return $data;
		}

		$seed = WPCCT_DIR . 'data/seed.json';
		if ( is_readable( $seed ) ) {
			$decoded = json_decode( file_get_contents( $seed ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		return array();
	}

	/**
	 * Write the current sync progress. A plain option write (see OPT_PROGRESS)
	 * so it is visible to any other PHP worker process reading it, not just
	 * this one.
	 *
	 * `started_at` is stamped fresh only when a new run begins (stage
	 * 'starting') and carried forward unchanged on every later call within
	 * the same run, so a poller can tell a fresh run's early progress apart
	 * from a stale leftover from the previous run.
	 *
	 * @param string $stage   One of self::STAGES, or 'error'.
	 * @param string $message Human-readable status text.
	 * @param array  $counts  Optional stage-specific counters.
	 */
	public static function set_progress( $stage, $message, $counts = array() ) {
		$existing   = get_option( self::OPT_PROGRESS, array() );
		$started_at = ( 'starting' === $stage || empty( $existing['started_at'] ) )
			? time()
			: (int) $existing['started_at'];

		update_option(
			self::OPT_PROGRESS,
			array(
				'stage'      => $stage,
				'message'    => $message,
				'counts'     => is_array( $counts ) ? $counts : array(),
				'started_at' => $started_at,
				'updated_at' => time(),
			),
			false
		);
	}

	/**
	 * Read the current sync progress.
	 *
	 * @return array
	 */
	public static function get_progress() {
		$progress = get_option( self::OPT_PROGRESS, array() );
		if ( ! is_array( $progress ) || empty( $progress['stage'] ) ) {
			return array(
				'stage'      => 'idle',
				'message'    => '',
				'counts'     => array(),
				'started_at' => 0,
				'updated_at' => 0,
			);
		}

		return $progress;
	}

	/**
	 * Discard any stored progress. Called by run() itself, once it holds the
	 * lock, so a previous run's terminal state cannot linger past its
	 * usefulness - and so a refused concurrent run cannot clear the record of
	 * the run that is actually in flight.
	 */
	public static function clear_progress() {
		delete_option( self::OPT_PROGRESS );
	}

	/**
	 * Run a full sync.
	 *
	 * On failure the previous blob is left untouched - a broken sync degrades
	 * to stale data, never to an empty dashboard.
	 *
	 * @return true|WP_Error
	 */
	public static function run() {
		if ( ! self::acquire_lock() ) {
			/* Deliberately not routed through fail(): the run already in
			   flight owns the progress record and the last-error option, and
			   this one must not disturb either. Nor does it release the lock
			   on the way out - it never held it. */
			return new WP_Error(
				'wpcct_sync_running',
				__( 'A sync is already running. Wait for it to finish before starting another.', 'wpcc-tracker' )
			);
		}

		/* Only now that the lock is held - clearing before acquiring would let
		   a second admin's refused click delete the record belonging to the
		   run already in flight, dropping its poller back to a blank bar and
		   making the running sync restamp started_at on its next write. */
		self::clear_progress();
		self::set_progress( 'starting', __( 'Validating settings…', 'wpcc-tracker' ) );

		$read = self::read_from_connector();

		// Every refusal inside a reader has already gone through fail(), which
		// owns the error option, the progress record and the lock. Nothing is
		// left to do here but pass it back.
		if ( is_wp_error( $read ) ) {
			return $read;
		}

		self::set_progress(
			'saving',
			__( 'Normalising and saving…', 'wpcc-tracker' ),
			array(
				'events' => count( $read['rows'] ),
				'coords' => count( $read['coords'] ),
			)
		);

		$blob = WPCCT_Normalize::build( $read['rows'], $read['coords'], $read['source'] );

		if ( ! WPCCT_Normalize::is_plausible( $blob ) ) {
			/* The row-count floor in the reader counts records as they
			   arrive, which a field rename does not change: the Airtable table
			   is addressed by field name, so renaming one still delivers every
			   record - the rows simply lose that column. The same is true of a
			   snapshot whose provider has started emitting a column under a new
			   name. This guard reads the built blob instead. See
			   WPCCT_Normalize::is_plausible() for exactly what it does and does
			   not catch. */
			return self::fail(
				__( 'The connector snapshot returned records, but the normalised result is empty: either no event has a recognised Status, or no event country maps to a region.', 'wpcc-tracker' ),
				'saving'
			);
		}

		update_option( WPCCT_OPT_DATA, $blob, false );
		update_option( WPCCT_OPT_LASTSYNC, time(), false );
		delete_option( WPCCT_OPT_LASTERR );

		/* 'done' - and specifically its counts - is only ever written here,
		   after wpcct_data has actually been persisted above. Nothing reports
		   100%/done ahead of the real write.

		   The counts are the stored blob's own, not the inputs':
		   $read['rows'] counts every record the source returned, including the
		   denied and cancelled ones that never reach the blob, and
		   $read['coords'] counts every Campus Connect event with coordinates,
		   including cancelled and declined ones that are not drawn. Reporting
		   the inputs overstates both. */
		self::set_progress(
			'done',
			__( 'Sync complete.', 'wpcc-tracker' ),
			array(
				'events'  => count( $blob['events'] ),
				'markers' => count( $blob['markers'] ),
			)
		);

		self::release_lock();

		return true;
	}

	/** Object-cache group for the run lock. */
	const CACHE_GROUP = 'wpcct';

	/**
	 * Take the run lock, if it is free.
	 *
	 * Two layers, because neither is sufficient on its own:
	 *
	 * - wp_cache_add() is a genuine atomic test-and-set - both memcached and
	 *   Redis implement ADD as "fail if the key already exists" - but only
	 *   where a persistent object cache is installed (as it is on the target
	 *   host). On the default non-persistent cache it is per-request and so
	 *   always succeeds, which is why it cannot stand alone.
	 * - The option is durable and visible to every worker, but its write is
	 *   NOT atomic. add_option() would be no better than update_option() here:
	 *   it ends in an INSERT … ON DUPLICATE KEY UPDATE, so it cannot fail on
	 *   the unique key, and two workers that both read a free lock would both
	 *   come away believing they hold it.
	 *
	 * So: a real mutex wherever an external object cache is in play, and a
	 * best-effort one elsewhere, where the remaining race needs two workers to
	 * read the same free lock in the same instant. Losing that race yields the
	 * behaviour that existed before the lock, so it does not justify a heavier
	 * primitive.
	 *
	 * @return bool True when this process now holds the lock.
	 */
	private static function acquire_lock() {
		$now      = time();
		$ext_cache = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();

		if ( $ext_cache && ! wp_cache_add( self::OPT_LOCK, $now, self::CACHE_GROUP, self::LOCK_TTL ) ) {
			return false;
		}

		$held = (int) get_option( self::OPT_LOCK, 0 );

		if ( $held > 0 && ( $now - $held ) < self::LOCK_TTL ) {
			// The durable record says a run is still in flight; give back the
			// cache key just taken, or the lock would outlive that run.
			if ( $ext_cache ) {
				wp_cache_delete( self::OPT_LOCK, self::CACHE_GROUP );
			}
			return false;
		}

		// Either free, or abandoned by a run that died before releasing.
		update_option( self::OPT_LOCK, $now, false );

		return true;
	}

	/**
	 * Release the run lock, in both layers. Must be reached on every exit path
	 * from run() that acquired it - success returns here, failures via fail().
	 */
	private static function release_lock() {
		delete_option( self::OPT_LOCK );

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			wp_cache_delete( self::OPT_LOCK, self::CACHE_GROUP );
		}
	}

	/**
	 * Read the spine and the coordinates from a connector on this site.
	 *
	 * One hop instead of two. The provider has already read Central, mapped
	 * the statuses, decoded the entities and checked the volume, so there is
	 * nothing to fetch here and nothing to re-derive: this asks, checks the
	 * shape, and applies the same floor the Airtable path applies.
	 *
	 * No credential is involved. The provider holds the one that reads the
	 * report, and the coordinates it passes on came from a public route, which
	 * is why this plugin can publish a map without holding anything.
	 *
	 * @return array|WP_Error array( rows, coords, source ) or a refusal.
	 */
	private static function read_from_connector() {
		self::set_progress( 'events', __( 'Asking the connector for its Campus Connect snapshot…', 'wpcc-tracker' ) );

		/* A filter rather than a class call, so this plugin need not know
		   which plugin answers, need not load in any particular order, and
		   degrades to a named refusal rather than a fatal if the provider is
		   deactivated. */
		$read = WPCCT_Normalize::from_snapshot( apply_filters( self::PROVIDER_FILTER, null ) );

		if ( ! $read['ok'] ) {
			return self::fail( $read['error'], 'events' );
		}

		if ( count( $read['rows'] ) < self::MIN_ROWS ) {
			return self::fail(
				sprintf(
					/* translators: 1: number of rows offered. 2: the floor. */
					__( 'The connector offered only %1$d events, against a floor of %2$d; refusing to overwrite good data.', 'wpcc-tracker' ),
					count( $read['rows'] ),
					self::MIN_ROWS
				),
				'events'
			);
		}

		self::set_progress(
			'coords',
			__( 'Reading coordinates from the snapshot…', 'wpcc-tracker' ),
			array( 'events' => count( $read['rows'] ) )
		);

		return array(
			'rows'   => $read['rows'],
			'coords' => $read['coords'],
			'source' => array(
				// The snapshot states once when Central was read. There is no
				// createdTime equivalent and none is needed: this path has no
				// hand-imported rows to distinguish from refreshed ones.
				'synced'  => $read['read_at'],
				'created' => '',
				'via'     => 'connector',
			),
		);
	}

	/**
	 * Record a failure without disturbing the last good blob, and surface it
	 * through the progress store so a poller sees exactly which stage failed
	 * and stops - it must never sit waiting on a stage that has died.
	 *
	 * Every failing exit from run() goes through here, so this is also where
	 * the run lock is released.
	 *
	 * @param string $message Message.
	 * @param string $stage   Stage that was in progress when the failure
	 *                        happened (one of self::STAGES).
	 * @return WP_Error
	 */
	private static function fail( $message, $stage = 'starting' ) {
		update_option( WPCCT_OPT_LASTERR, $message, false );
		self::set_progress( 'error', $message, array( 'failed_stage' => $stage ) );
		self::release_lock();

		return new WP_Error( 'wpcct_sync', $message );
	}

	/**
	 * Hook name used before the sync moved from weekly to daily.
	 *
	 * Kept only so an install carrying the old event can have it retired; the
	 * hook itself is no longer registered, so a stale event would otherwise fire
	 * into nothing forever.
	 */
	const LEGACY_CRON_HOOK = 'wpcct_cron_weekly';

	/**
	 * Clear what an older version left behind, once per version.
	 *
	 * This cannot live in activate() or deactivate(). An in-place upgrade keeps
	 * the same folder, so WordPress runs neither: the new files simply replace
	 * the old ones and the plugin stays active. Without this, wpcct_settings
	 * survives for ever, and with it any Airtable personal access token ever
	 * saved through the form 2.0.0 removed -- autoloaded on every request, with
	 * no screen left that can show it and no code left that will read it. A
	 * credential nobody can see is worse than one on a form.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( WPCCT_VERSION === get_option( self::OPT_VERSION ) ) {
			return;
		}

		delete_option( self::OPT_SETTINGS );

		update_option( self::OPT_VERSION, WPCCT_VERSION, false );
	}

	/**
	 * Make sure the recurring sync is scheduled, once a day.
	 *
	 * Runs on every request but costs two cached option reads in the common
	 * case. It covers three situations in one pass: a fresh activation, an
	 * install still carrying the pre-daily weekly event, and a site whose event
	 * was lost (a cron table reset, or a restore from a backup taken while the
	 * plugin was inactive).
	 */
	public static function maybe_schedule() {
		// Retire the pre-daily hook if it is still on the schedule.
		if ( wp_next_scheduled( self::LEGACY_CRON_HOOK ) ) {
			wp_unschedule_hook( self::LEGACY_CRON_HOOK );
		}

		$event = wp_get_scheduled_event( WPCCT_CRON_SYNC );

		/*
		 * An event already scheduled on some other recurrence -- an install that
		 * predates this change, or one whose schedule was altered by hand -- is
		 * cleared so it can be replaced, rather than left running at the wrong
		 * interval.
		 */
		if ( $event && 'daily' !== $event->schedule ) {
			wp_unschedule_hook( WPCCT_CRON_SYNC );
			$event = false;
		}

		if ( ! $event ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', WPCCT_CRON_SYNC );
		}
	}

	/**
	 * Schedule the daily sync. Called on activation.
	 */
	public static function activate() {
		self::maybe_schedule();
	}

	/**
	 * Clear the schedule. Called on deactivation.
	 */
	public static function deactivate() {
		wp_unschedule_hook( WPCCT_CRON_SYNC );
		wp_unschedule_hook( self::LEGACY_CRON_HOOK );
	}
}
