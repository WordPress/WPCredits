<?php
/**
 * Sync engine: takes the program's graduates from the WPCredits Program Manager on the same site,
 * reads each one's contribution impact from their WordPress.org profile, and stores the totals and
 * each profile's figures. It stores no name: who is shown is asked when a page is drawn, and
 * `ranked()` puts the figures to them.
 *
 * The sync is resumable: each invocation works within a wall-clock budget and, if
 * there is more to do, reschedules itself immediately. This keeps every request
 * short so it survives restrictive host timeouts (e.g. WordPress.com).
 *
 * @package Student_Impact
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SI_Sync {

	/** Wall-clock budget (seconds) per invocation before yielding. */
	const TIME_BUDGET = 18;

	/** Profiles scraped per invocation cap (belt-and-suspenders with the time budget). */
	const BATCH_CAP = 40;

	/** HTTP timeout per profile fetch. */
	const HTTP_TIMEOUT = 8;

	/**
	 * Composite ranking weights: impact and contributions, half each. Hours are
	 * not read, ranked or shown (they are hard to measure). Weights sum to 1.0.
	 */
	const RANK_W_IMPACT  = 0.5;
	const RANK_W_CONTRIB = 0.5;

	/**
	 * A sync that still cannot read more than this share of the profiles, after its retries,
	 * publishes nothing and keeps the previous figures. Within it, a profile that could not be read
	 * keeps what the last sync read of it (see KEEP_FOR), or is left out of the figures; it is never
	 * counted as one with no contributions.
	 */
	const MAX_FAILED_SHARE = 0.02;

	/**
	 * Seconds a profile's last reading stands in for one that cannot be read: thirty days, four
	 * weekly syncs. After that the profile is left out until it answers again.
	 */
	const KEEP_FOR = 2592000;

	/** How many times the profiles that failed are read again before the totals. */
	const RETRY_ROUNDS = 2;

	/** Seconds to wait before the profiles that failed are read again. */
	const RETRY_DELAY = 60;

	/** Seconds after which a step that never came back is taken up again. */
	const STEP_TIMEOUT = 300;

	/** A run whose steps stop halfway this many times in a row ends as failed. */
	const MAX_LOST_STEPS = 3;

	/** The event that watches over a run: its argument in the queue, and the name of how often it comes. */
	const WATCH = 'si_watch';

	/** Holds the time a step began and a word of its own, so that two steps never work at the same time. */
	const OPT_LOCK = 'si_sync_lock';

	/**
	 * The weekly run: a new sync from the start, whatever state the last one was left in.
	 */
	public static function weekly() {
		self::start();
		self::run_step();
	}

	/**
	 * Kick off a fresh sync (called by the "Sync now" button and the weekly run).
	 * Resets state and schedules an immediate background run.
	 */
	public static function start() {
		// The watch comes first: from the moment a run is on record, something goes on with it.
		if ( ! self::watch() ) {
			self::fail( self::no_watch() );
			return;
		}
		update_option(
			SI_OPT_STATE,
			array(
				'run'        => wp_generate_uuid4(),
				'phase'      => 'fetch',
				'candidates' => array(),
				'cursor'     => 0,
				'results'    => array(),
				'started'    => time(),
			),
			false
		);
		delete_option( SI_OPT_LASTERR );
		delete_option( 'si_data' ); // The names a version before 1.8.4 stored, if the site went back to one.
		self::schedule_next();
	}

	/**
	 * Forget a person who was erased: their reading, and what a sync holds of them.
	 *
	 * A step may have them in hand at this moment, so a run that is going on gets a new name. That
	 * step then saves nothing, and the watch goes on from what is stored here.
	 *
	 * @param string $username WordPress.org username, in lower case.
	 */
	public static function forget( $username ) {
		$profiles = get_option( SI_OPT_PROFILES, array() );
		if ( is_array( $profiles ) && isset( $profiles[ $username ] ) ) {
			unset( $profiles[ $username ] );
			update_option( SI_OPT_PROFILES, $profiles, false );
		}

		$state = self::stored_state();
		if ( ! $state ) {
			return;
		}
		$others = static function ( $rows ) use ( $username ) {
			return array_filter(
				is_array( $rows ) ? $rows : array(),
				static function ( $row ) use ( $username ) {
					return ( $row['username'] ?? '' ) !== $username;
				}
			);
		};
		foreach ( array( 'candidates', 'results', 'failed' ) as $part ) {
			if ( ! isset( $state[ $part ] ) ) {
				continue;
			}
			if ( 'candidates' === $part ) {
				// The next profile stays the next one.
				$state['cursor'] = count( $others( array_slice( $state[ $part ], 0, (int) ( $state['cursor'] ?? 0 ) ) ) );
			}
			$state[ $part ] = array_values( $others( $state[ $part ] ) );
		}
		if ( self::is_running() ) {
			$state['run'] = wp_generate_uuid4();
		}
		update_option( SI_OPT_STATE, $state, false );
	}

	/**
	 * How often the watch comes: a little less often than a step may take. The plugin's file adds it
	 * to WordPress's schedules.
	 *
	 * @param array $schedules WordPress's schedules.
	 * @return array
	 */
	public static function add_schedule( $schedules ) {
		$schedules[ self::WATCH ] = array(
			'interval' => self::STEP_TIMEOUT + 30,
			'display'  => __( 'While Student Impact syncs', 'student-impact' ),
		);
		return $schedules;
	}

	/**
	 * Have the run watched until its end: a step every few minutes, which does nothing while another
	 * one works or waits for its time, and goes on with the run when none does. WordPress queues a
	 * repeating event again before it runs it, so the watch is there also when a process is killed.
	 *
	 * @return bool Whether it is in the queue.
	 */
	private static function watch() {
		if ( ! wp_next_scheduled( SI_CRON_RUN, array( self::WATCH ) ) ) {
			wp_schedule_event( time() + self::STEP_TIMEOUT + 30, self::WATCH, SI_CRON_RUN, array( self::WATCH ) );
		}
		return false !== wp_next_scheduled( SI_CRON_RUN, array( self::WATCH ) );
	}

	/**
	 * What the settings page says when WordPress does not take the watch into its queue.
	 *
	 * @return string
	 */
	private static function no_watch() {
		return __( 'WordPress could not plan the steps of the sync, so the previous figures were kept. Try Sync now again.', 'student-impact' );
	}

	/**
	 * Schedule the next sync step and nudge WP-Cron to run it. It takes the place of the next step
	 * already queued, since WordPress refuses a second one within ten minutes of the first; the
	 * watch stays in the queue, and goes on with the run if WordPress refuses this one.
	 *
	 * @param int $delay Seconds from now.
	 */
	private static function schedule_next( $delay = 0 ) {
		wp_clear_scheduled_hook( SI_CRON_RUN );
		wp_schedule_single_event( time() + $delay, SI_CRON_RUN );
		if ( 0 === $delay && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Take the lock, or take over one whose step never came back. The table itself decides between
	 * two steps that ask in the same moment, so the lock is read and written there, past the options.
	 *
	 * @return string The lock's value, this step's own; '' while another step is at work.
	 */
	private static function lock() {
		global $wpdb;
		$mine = time() . ':' . wp_generate_uuid4();

		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", self::OPT_LOCK, $mine ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$held = self::lock_held();
		if ( $held !== $mine && (int) $held <= time() - self::STEP_TIMEOUT ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, self::OPT_LOCK, $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$held = self::lock_held();
		}
		return $held === $mine ? $mine : '';
	}

	/**
	 * The lock's value in the table, '' when there is none.
	 *
	 * @return string
	 */
	private static function lock_held() {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPT_LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Let go of the lock, if it is still this step's own.
	 *
	 * @param string $mine What `lock()` gave.
	 */
	private static function unlock( $mine ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::OPT_LOCK, $mine ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The state as it is now, not as this process read it before.
	 *
	 * @return array
	 */
	private static function stored_state() {
		wp_cache_delete( SI_OPT_STATE, 'options' );
		$stored = get_option( SI_OPT_STATE, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Whether a step may still save, publish and change the queue: its run is the one on record (a
	 * newer "Sync now" puts its own in its place), and no other step took its lock over.
	 *
	 * @param array  $state The state the step works on.
	 * @param string $mine  What `lock()` gave.
	 * @return bool
	 */
	private static function may_write( $state, $mine ) {
		return ( self::stored_state()['run'] ?? '' ) === ( $state['run'] ?? '' ) && self::lock_held() === $mine;
	}

	/**
	 * True while a sync is in progress.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = get_option( SI_OPT_STATE, array() );
		return is_array( $state ) && ! empty( $state['phase'] ) && ! in_array( $state['phase'], array( 'done', 'error' ), true );
	}

	/**
	 * Human-readable progress string for the admin screen.
	 *
	 * @return string
	 */
	public static function progress_label() {
		$state = get_option( SI_OPT_STATE, array() );
		if ( ! is_array( $state ) || empty( $state['phase'] ) ) {
			return '';
		}
		switch ( $state['phase'] ) {
			case 'fetch':
				return __( 'Reading the list of graduates…', 'student-impact' );
			case 'scrape':
				$total = count( $state['candidates'] );
				$done  = (int) $state['cursor'];
				/* translators: 1: profiles processed, 2: total profiles. */
				return sprintf( __( 'Reading WordPress.org profiles (%1$d / %2$d)…', 'student-impact' ), $done, $total );
			case 'totals':
				return __( 'Adding up the figures…', 'student-impact' );
			default:
				return '';
		}
	}

	/**
	 * One step of a sync in progress. With none in progress it does nothing but end a watch left
	 * over: a step that is still queued when a sync ends, or fails, must not begin another one.
	 */
	public static function run_step() {
		if ( ! self::is_running() ) {
			wp_clear_scheduled_hook( SI_CRON_RUN, array( self::WATCH ) );
			return;
		}
		if ( wp_next_scheduled( SI_CRON_RUN ) > time() ) {
			return; // The next step has its time, after a pause; the watch came before it.
		}
		$mine = self::lock();
		if ( '' === $mine ) {
			return; // Another step is at work. If it never comes back, the watch goes on.
		}

		$state = self::stored_state();
		try {
			$state['lost'] = 1 + (int) ( $state['lost'] ?? 0 );
			if ( $state['lost'] > self::MAX_LOST_STEPS ) {
				throw new Exception( esc_html__( 'The sync stopped halfway several times, so the previous figures were kept.', 'student-impact' ) );
			}
			if ( ! self::watch() ) {
				throw new Exception( esc_html( self::no_watch() ) );
			}
			if ( ! self::may_write( $state, $mine ) ) {
				return;
			}
			update_option( SI_OPT_STATE, $state, false );

			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$deadline = time() + self::TIME_BUDGET;

			if ( 'fetch' === $state['phase'] ) {
				$state = self::phase_fetch( $state );
			}
			$round = $state['round'] ?? 0;
			if ( 'scrape' === $state['phase'] ) {
				$state = self::phase_scrape( $state, $deadline );
			}
			$published = 'totals' === $state['phase'] ? self::phase_totals( $state ) : null;

			// A newer run began meanwhile, or another step took this one's place: it saves and publishes nothing.
			if ( self::may_write( $state, $mine ) ) {
				$state['lost'] = 0;
				if ( null === $published ) {
					update_option( SI_OPT_STATE, $state, false );
					self::schedule_next( $state['round'] > $round ? self::RETRY_DELAY : 0 );
				} else {
					self::publish( $published, $state );
				}
			}
		} catch ( Throwable $e ) {
			if ( self::may_write( $state, $mine ) ) {
				self::fail( $e->getMessage() );
			}
		} finally {
			self::unlock( $mine );
		}
	}

	/**
	 * Phase 1: take the list of graduates from the site.
	 *
	 * @param array $state Current sync state.
	 * @return array Updated state.
	 * @throws Exception When the site gives no list that can be used.
	 */
	private static function phase_fetch( $state ) {
		$site = si_site_graduates();
		if ( null === $site ) {
			throw new Exception( esc_html__( 'The WPCredits Program Manager gave no list of graduates, so the previous figures were kept. Check that the plugin is active and that the site keeps the student records.', 'student-impact' ) );
		}

		// The figures need no name, so a run keeps none, neither on the way nor at its end.
		$state['candidates'] = array();
		foreach ( $site['graduates'] as $graduate ) {
			$state['candidates'][] = array( 'username' => $graduate['username'] );
		}
		$state['grad_count'] = $site['count'];
		$state['failed']     = array();
		$state['missing']    = 0;
		$state['round']      = 0;
		$state['cursor']     = 0;
		$state['results']    = array();
		$state['phase']      = 'scrape';
		return $state;
	}

	/**
	 * Phase 2: read the WordPress.org profiles within the time budget, then once more those that
	 * failed. A username with no profile is left out: there is nothing to read again, or to keep.
	 *
	 * @param array $state    Current sync state.
	 * @param int   $deadline Unix time to stop by.
	 * @return array Updated state.
	 */
	private static function phase_scrape( $state, $deadline ) {
		$processed = 0;

		while ( $state['cursor'] < count( $state['candidates'] ) && time() < $deadline && $processed < self::BATCH_CAP ) {
			$cand    = $state['candidates'][ $state['cursor'] ];
			$metrics = self::scrape_profile( $cand['username'] );
			if ( null === $metrics ) {
				$state['failed'][] = $cand;
			} elseif ( array() === $metrics ) {
				++$state['missing'];
			} else {
				$state['results'][] = array_merge( $cand, $metrics, array( 'read' => time() ) );
			}
			++$state['cursor'];
			++$processed;
		}

		if ( $state['cursor'] >= count( $state['candidates'] ) ) {
			if ( $state['failed'] && $state['round'] < self::RETRY_ROUNDS ) {
				$state['candidates'] = $state['failed'];
				$state['failed']     = array();
				$state['cursor']     = 0;
				++$state['round'];
			} else {
				$state['phase'] = 'totals';
			}
		}
		return $state;
	}

	/**
	 * Phase 3: the totals, and each profile's figures.
	 *
	 * @param array $state Current sync state.
	 * @return array `totals` and `profiles` (each profile's reading, for the showcase and for a later
	 *               sync that cannot read it), to publish together.
	 * @throws Exception When the figures would not be the graduates' own.
	 */
	private static function phase_totals( $state ) {
		$rows   = $state['results'];
		$failed = count( $state['failed'] );
		$all    = count( $rows ) + $failed;

		if ( $failed && $failed / $all > self::MAX_FAILED_SHARE ) {
			throw new Exception(
				sprintf(
					/* translators: 1: profiles that could not be read, 2: profiles in all. */
					esc_html__( 'WordPress.org did not answer for %1$d of %2$d profiles, so the previous figures were kept.', 'student-impact' ),
					(int) $failed,
					(int) $all
				)
			);
		}
		if ( ! array_filter( array_column( $rows, 'panel' ) ) ) {
			throw new Exception( esc_html__( 'No profile showed a Recent impact panel, so the previous figures were kept. WordPress.org may have changed its profile page.', 'student-impact' ) );
		}

		// Both checks above look at today's readings only. From here on, a profile that could not be
		// read counts with what the last sync read of it.
		$rows = array_merge( $rows, self::kept_rows( $state['failed'] ) );

		// What each profile said and when, for a later sync that cannot read it. Rebuilt whole, so a
		// graduate who left the list, or whose reading is too old, drops out. A row saved by a version
		// before 1.8.2 has no time: the run's start is the earliest it can have been read.
		$began    = (int) ( $state['started'] ?? time() );
		$profiles = array();
		foreach ( $rows as $r ) {
			$profiles[ $r['username'] ] = array_intersect_key( $r, self::empty_metrics() ) + array( 'read' => (int) ( $r['read'] ?? $began ) );
		}

		// Aggregate totals across ALL graduates, not only the ones who agreed to be shown.
		$sum_contrib = 0;
		$sum_impact  = 0;
		$sum_high    = 0;
		$active      = 0;
		foreach ( $rows as $r ) {
			$sum_contrib += (int) $r['contributions'];
			$sum_impact  += (int) $r['score'];
			$sum_high    += (int) $r['high'];
			if ( (int) $r['recent90'] > 0 ) {
				$active++;
			}
		}
		return array(
			'profiles' => $profiles,
			'totals'   => array(
				'students'      => isset( $state['grad_count'] ) ? (int) $state['grad_count'] : count( $rows ),
				'profiles'      => count( $rows ),
				'contributions' => $sum_contrib,
				'impact'        => $sum_impact,
				'high'          => $sum_high,
				'active'        => $active,
			),
		);
	}

	/**
	 * Graduates as the showcase lists them: each with the figures the last sync read, ranked. The
	 * only place that ranks. One whose profile no sync has read yet is left out.
	 *
	 * Impact and contributions are scaled by the best of every profile read, not of the graduates
	 * given, so two people stand in the same order whoever else is shown.
	 *
	 * @param array[] $graduates Each `name`, `username` and `team`.
	 * @return array[] Rows for the cards, first to last.
	 */
	public static function ranked( $graduates ) {
		$stored   = get_option( SI_OPT_PROFILES, array() );
		$readings = array();
		$max_s    = 1;
		$max_c    = 1;
		foreach ( is_array( $stored ) ? $stored : array() as $username => $last ) {
			$last = self::whole_reading( $last );
			if ( null !== $last ) {
				$readings[ $username ] = $last;
				$max_s                 = max( $max_s, $last['score'] );
				$max_c                 = max( $max_c, $last['contributions'] );
			}
		}

		$rows = array();
		foreach ( $graduates as $graduate ) {
			$username = $graduate['username'];
			if ( ! isset( $readings[ $username ] ) ) {
				continue;
			}
			$r      = $readings[ $username ];
			$rows[] = array(
				'rank'          => 0,
				'name'          => $graduate['name'],
				'username'      => $username,
				'url'           => 'https://profiles.wordpress.org/' . $username . '/',
				'avatar'        => $r['avatar'],
				'team'          => $graduate['team'],
				'score'         => $r['score'],
				'contributions' => $r['contributions'],
				'high'          => $r['high'],
				'recent90'      => $r['recent90'],
				'composite'     => round( 100 * ( self::RANK_W_IMPACT * ( $r['score'] / $max_s ) + self::RANK_W_CONTRIB * ( $r['contributions'] / $max_c ) ), 1 ),
			);
		}

		// Sort by composite, then impact, then contributions.
		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['composite'] !== $b['composite'] ) {
					return $b['composite'] <=> $a['composite'];
				}
				if ( $a['score'] !== $b['score'] ) {
					return $b['score'] <=> $a['score'];
				}
				return $b['contributions'] <=> $a['contributions'];
			}
		);
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['rank'] = $i + 1;
		}
		return $rows;
	}

	/**
	 * Put a finished run's figures on the page and end the run.
	 *
	 * @param array $figures What `phase_totals()` gave.
	 * @param array $state   The run's state.
	 */
	private static function publish( $figures, $state ) {
		update_option( SI_OPT_TOTALS, $figures['totals'] );
		// After the figures: a publish that stops before here leaves the readings those of the last one.
		update_option( SI_OPT_PROFILES, $figures['profiles'], false );
		update_option( SI_OPT_LASTSYNC, time() );
		delete_option( SI_OPT_LASTERR );

		$state['phase'] = 'done';
		update_option( SI_OPT_STATE, $state, false );
		wp_unschedule_hook( SI_CRON_RUN );
	}

	/**
	 * Read a single WordPress.org profile: its impact figures and its avatar.
	 *
	 * Null and "no contributions" are two answers. A whole profile without the panel has none
	 * recorded; a page that is no profile, such as a notice of maintenance sent as a good answer, or
	 * one that came in half, says nothing.
	 *
	 * @param string $username WordPress.org username.
	 * @return array|null The figures; an empty array when WordPress.org has no such profile; null when it could
	 *                    not be read.
	 */
	private static function scrape_profile( $username ) {
		$out = self::empty_metrics();

		$resp = wp_remote_get(
			'https://profiles.wordpress.org/' . rawurlencode( $username ) . '/',
			array(
				'timeout'    => self::HTTP_TIMEOUT,
				'user-agent' => 'Student-Impact/' . SI_VERSION . '; ' . home_url(),
			)
		);
		$code = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
		if ( 404 === $code ) {
			return array();
		}
		$html = 200 === $code ? (string) wp_remote_retrieve_body( $resp ) : '';
		$text = self::panel_text( $html );
		if ( null === $text ) {
			return null;
		}

		// Avatar (gravatar hash).
		if ( preg_match( '#gravatar\.com/avatar/([a-f0-9]+)#', $html, $m ) ) {
			$out['avatar'] = 'https://secure.gravatar.com/avatar/' . $m[1] . '?s=224&d=mm&r=g';
		}

		if ( '' === $text ) {
			return $out;
		}

		$d365 = self::parse_window( $text, 'Last 12 months' );
		$d90  = self::parse_window( $text, 'Last 90 days' );
		if ( ! $d365 || ! $d90 ) {
			return null; // A panel this cannot read is no zero.
		}

		$out['panel']         = true;
		$out['score']         = $d365['score'];
		$out['contributions'] = $d365['contributions'];
		$out['high']          = $d365['high'];
		$out['recent90']      = $d90['contributions'];
		return $out;
	}

	/**
	 * The figures of a whole profile with nothing on it: also the list of what a reading holds.
	 *
	 * @return array
	 */
	private static function empty_metrics() {
		return array(
			'panel'         => false,
			'score'         => 0,
			'contributions' => 0,
			'high'          => 0,
			'recent90'      => 0,
			'avatar'        => '',
		);
	}

	/**
	 * Rows for the profiles that could not be read, from what the last sync read of them, within
	 * KEEP_FOR and not after now. A profile with no reading that can be used gets no row.
	 *
	 * @param array $failed The graduates whose profiles could not be read.
	 * @return array Rows as `phase_scrape()` makes them.
	 */
	private static function kept_rows( $failed ) {
		$stored = get_option( SI_OPT_PROFILES, array() );
		$now    = time();
		$rows   = array();
		foreach ( is_array( $stored ) ? $failed : array() as $cand ) {
			$name = is_array( $cand ) ? ( $cand['username'] ?? '' ) : '';
			$last = is_string( $name ) && '' !== $name && isset( $stored[ $name ] ) ? self::whole_reading( $stored[ $name ] ) : null;
			if ( null !== $last && $last['read'] <= $now && $last['read'] >= $now - self::KEEP_FOR ) {
				$rows[] = array_merge( $cand, $last );
			}
		}
		return $rows;
	}

	/**
	 * A stored reading, when it is whole: a time, and every figure there, of its own kind, and none
	 * below zero. Anything else is no reading.
	 *
	 * @param mixed $last What is stored for a profile.
	 * @return array|null The figures and `read`, the time they were read; null for no reading.
	 */
	private static function whole_reading( $last ) {
		if ( ! is_array( $last ) || ! isset( $last['read'] ) || ! is_int( $last['read'] ) ) {
			return null;
		}
		$out = array();
		foreach ( self::empty_metrics() as $key => $empty ) {
			if ( ! array_key_exists( $key, $last ) || gettype( $last[ $key ] ) !== gettype( $empty ) || ( is_int( $empty ) && $last[ $key ] < 0 ) ) {
				return null;
			}
			$out[ $key ] = $last[ $key ];
		}
		$out['read'] = $last['read'];
		return $out;
	}

	/**
	 * The words of a profile's "Recent impact" panel, read tag by tag with WordPress's own HTML reader.
	 * Only the panel is read: what a person writes on the profile can hold the same words.
	 *
	 * The words are joined with a space, because the panel puts a number and its label in two tags
	 * with nothing between them: `<span class="n">77</span><span class="u">contributions</span>`.
	 *
	 * @param string $html The page.
	 * @return string|null The words; '' for a whole profile with no panel; null for a page that is no
	 *                     profile, or did not come whole.
	 */
	private static function panel_text( $html ) {
		$page       = new WP_HTML_Tag_Processor( $html );
		$is_profile = false;
		$is_whole   = false;
		$panel      = '';
		$depth      = 0; // Sections open from the panel on: 0 outside of it.
		$templates  = 0; // Templates open: a browser does not show what they hold.

		while ( $page->next_token() ) {
			$token = $page->get_token_name();

			if ( 'TEMPLATE' === $token ) {
				$templates = max( 0, $templates + ( $page->is_tag_closer() ? -1 : 1 ) );
			} elseif ( $templates > 0 ) {
				continue;
			} elseif ( 'HTML' === $token && $page->is_tag_closer() ) {
				$is_whole = true;
			} elseif ( $depth > 0 ) {
				if ( '#text' === $token ) {
					$panel .= ' ' . $page->get_modifiable_text();
				} elseif ( 'SECTION' === $token ) {
					$depth += $page->is_tag_closer() ? -1 : 1;
				}
			} elseif ( 'LINK' === $token ) {
				$rel        = preg_split( '/\s+/', strtolower( (string) $page->get_attribute( 'rel' ) ) );
				$is_profile = $is_profile || ( in_array( 'canonical', $rel, true ) && preg_match( '#^\s*https://profiles\.wordpress\.org/[^/?\#]+/?\s*$#i', (string) $page->get_attribute( 'href' ) ) );
			} elseif ( 'SECTION' === $token && '' === $panel && ! $page->is_tag_closer() && $page->has_class( 'wp-p2-impact' ) ) {
				$depth = 1;
				$panel = ' ';
			}
		}

		if ( ! $is_profile || ! $is_whole || $depth > 0 || $templates > 0 ) {
			return null;
		}
		return preg_replace( '/\s+/u', ' ', $panel ); // Null when its characters are broken.
	}

	/**
	 * Parse one "Recent impact" time window from flattened profile text.
	 *
	 * @param string $text  Flattened text.
	 * @param string $label Window label, e.g. "Last 12 months".
	 * @return array|null
	 */
	private static function parse_window( $text, $label ) {
		$pattern = '/' . preg_quote( $label, '/' )
			. '\s+([\d,]+)\s+contributions?\s+high\s+([\d,]+)\s+medium\s+([\d,]+)\s+score\s+([\d,]+)/i';
		if ( ! preg_match( $pattern, $text, $m ) ) {
			return null;
		}
		return array(
			'contributions' => (int) str_replace( ',', '', $m[1] ),
			'high'          => (int) str_replace( ',', '', $m[2] ),
			'medium'        => (int) str_replace( ',', '', $m[3] ),
			'score'         => (int) str_replace( ',', '', $m[4] ),
		);
	}

	/**
	 * Record a sync failure and end the run: no step of it stays queued. The queue is emptied last,
	 * so that a process killed on the way leaves a run that has ended, or one that goes on.
	 *
	 * @param string $message Error message.
	 */
	private static function fail( $message ) {
		update_option( SI_OPT_LASTERR, $message );
		$state          = get_option( SI_OPT_STATE, array() );
		$state          = is_array( $state ) ? $state : array();
		$state['phase'] = 'error';
		update_option( SI_OPT_STATE, $state, false );
		wp_unschedule_hook( SI_CRON_RUN );
	}
}
