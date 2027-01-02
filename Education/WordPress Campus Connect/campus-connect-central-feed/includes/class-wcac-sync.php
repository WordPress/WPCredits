<?php
/**
 * Reads the Campus Connect report and stores it for the dashboard.
 *
 * @package Campus_Connect_Central_Feed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the Campus Connect Details report once a day and stores the result.
 *
 * One read, stored as a snapshot the dashboard on this site reads. Everything
 * else this class used to do -- five other syncs, a job queue drained against a
 * time budget, and writes to a second system -- has gone. What is left of that
 * machinery is the guards, which still matter: a snapshot that replaces a good
 * reading with a bad one is as damaging as a bad write was, and harder to spot,
 * because the dashboard simply shows the wrong number.
 */
class WCAC_Sync {

	const OPT_STATE = 'wcac_state';

	// The read's lock, so two runs cannot read and store at once. It used to be
	// kept separate from a general sync lock, which no longer exists.
	const CC_LOCK = 'wcac_cc_running';

	// Seconds that marker survives. Long enough for a slow report; short enough
	// that a process killed mid-read holds the next one back by only a quarter
	// of an hour.
	const CC_LOCK_TTL = 900;

	// Rows CREATED in one run before the job latches off. The destination is
	// hand-curated and this connector has no delete verb, so creation is the
	// one direction a later run cannot undo. Small on purpose: a real batch of
	// new events is accepted in one command, a wrong one is permanent.
	/**
	 * Source API client.
	 *
	 * @var WCAC_Source
	 */
	protected $source;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->source = new WCAC_Source();
	}

	/* ---------------------------------------------------------------------
	 * Queue primitives
	 * ------------------------------------------------------------------ */

	/* ---------------------------------------------------------------------
	 * State
	 * ------------------------------------------------------------------ */

	/**
	 * Read the run state.
	 *
	 * The cc_* keys belong to the Campus Connect job. They live inside
	 * wcac_state rather than an option row of their own so that uninstall.php,
	 * which already deletes wcac_state, keeps cleaning up after them.
	 *
	 * @return array
	 */
	public function state() {
		$state = get_option( self::OPT_STATE, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'errors'             => 0,
				'cc_block'           => 0,
				'cc_block_why'       => '',
				'cc_block_kind'      => '',
				'cc_fails'           => 0,
				'cc_last_ok'         => 0,
				'cc_last_error'      => '',
				'cc_last_rows'       => 0,
				'cc_high_rows'       => 0,
				'cc_keys'            => array(),
				'cc_series'          => 0,
				'cc_unmapped'        => array(),
				'cc_absent'          => array(),
				'cc_zeroes'          => array(),
				'cc_zeroes_set'      => 0,
				'cc_growth_once'     => 0,
				'cc_snapshot_at'     => '',
				'cc_snapshot_rows'   => 0,
				'cc_snapshot_coords' => 0,
				'cc_snapshot_error'  => '',
			)
		);
	}

	/**
	 * Merge values into the run state.
	 *
	 * @param array $patch Values to set.
	 * @return void
	 */
	protected function set_state( array $patch ) {
		update_option( self::OPT_STATE, array_merge( $this->state(), $patch ), false );
	}

	/**
	 * Add to the cumulative error count.
	 *
	 * @param int $errors Errors to add.
	 * @return void
	 */
	protected function tally( $errors = 0 ) {
		$state = $this->state();

		$this->set_state(
			array(
				'errors' => $state['errors'] + $errors,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Enqueueing
	 * ------------------------------------------------------------------ */

	/* ---------------------------------------------------------------------
	 * Draining
	 * ------------------------------------------------------------------ */

	/**
	 * The HTTP status carried by a source error, if any.
	 *
	 * @param WP_Error $error Error object.
	 * @return int Zero when the error was not an HTTP response.
	 */
	protected function error_status( WP_Error $error ) {
		$data = $error->get_error_data();

		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	}

	/**
	 * Whether a Campus Connect job is running in this or another process.
	 *
	 * @return bool
	 */
	protected function cc_running() {
		return (bool) get_transient( self::CC_LOCK );
	}

	/**
	 * Is a Campus Connect block in force?
	 *
	 * A latch, not a timeout. It is cleared by an acknowledged operator action
	 * and by nothing on a clock: the destination table has no delete verb, so a
	 * block released by a wall clock releases it onto an unattended run.
	 *
	 * Public and static because the admin screen and the CLI both need this
	 * verdict and both used to hand-copy the formula. One rule, one place.
	 *
	 * @param array $state Run state.
	 * @return bool
	 */
	public static function cc_block_active( array $state ) {
		return isset( $state['cc_block'] ) && (int) $state['cc_block'] > 0;
	}

	/**
	 * Is the Campus Connect job currently blocked?
	 *
	 * A latch, not a timeout: nothing on a clock clears it. cc_block_active()
	 * owns the rule; this is the instance-side reader, and campus_connect_run()
	 * is the one caller that changes behaviour on it.
	 *
	 * @return bool
	 */
	protected function cc_blocked() {
		return self::cc_block_active( $this->state() );
	}

	/**
	 * The stored reason, for display.
	 *
	 * Never contains a credential or the Central username: these strings are
	 * printed on the admin screen and pasted into support tickets.
	 *
	 * @return string
	 */
	protected function cc_block_reason() {
		$state = $this->state();

		return (string) $state['cc_block_why'];
	}

	/**
	 * Latch the Campus Connect job off.
	 *
	 * $kind decides which surfaces are allowed to clear it. An 'access' block is
	 * about the credential or the transport, so credential-shaped evidence -- a
	 * successful Central test, a saved password -- is a real answer to it. A
	 * 'data' block is about what the report contained, or about what a run wrote
	 * into a table with no delete verb, and nothing a credential can prove says
	 * anything about that; only an acknowledged operator action clears one. See
	 * clear_campus_block().
	 *
	 * 'data' is the default, so a call site added later that forgets the
	 * argument fails safe.
	 *
	 * @param string $why  Operator-facing reason.
	 * @param string $kind 'access' for a credential- or transport-shaped block,
	 *                     'data' for anything about the report or the writes.
	 * @return void
	 */
	protected function cc_block( $why, $kind = 'data' ) {
		$why  = (string) $why;
		$kind = 'access' === $kind ? 'access' : 'data';

		$this->set_state(
			array(
				'cc_block'      => time(),
				'cc_block_why'  => $why,
				'cc_block_kind' => $kind,
			)
		);

		WCAC_Logger::log( 'error', 'Campus Connect sync blocked. ' . $why );
	}

	/**
	 * Clear the latch and the consecutive-failure counter.
	 *
	 * Reached only from clear_campus_block(), which answers an access-shaped
	 * block with credential-shaped evidence, and from queue_campus_now() when
	 * its caller passes an operator acknowledgement. Neither enqueue path calls
	 * it, and no clock calls it: a latch set by the volume guard, the creates
	 * guard, the zero-write alarm or the contract check stands until a
	 * person discards it. That is what makes cc_fails able to reach five and
	 * what makes a block outlast every later tick rather than the next one.
	 *
	 * The kind is cleared with the latch. Leaving a stale 'access' behind would
	 * let a later data-shaped block be cleared by a successful credential test.
	 *
	 * Writes nothing when there is nothing to clear, so a repeated press does
	 * not rewrite wcac_state.
	 *
	 * @return void
	 */
	protected function cc_unblock() {
		$state = $this->state();

		if ( ! $state['cc_block'] && '' === (string) $state['cc_block_why'] && '' === (string) $state['cc_block_kind'] && ! $state['cc_fails'] ) {
			return;
		}

		$this->set_state(
			array(
				'cc_block'      => 0,
				'cc_block_why'  => '',
				'cc_block_kind' => '',
				'cc_fails'      => 0,
			)
		);
	}

	/**
	 * Clear an access-shaped latch from outside the class.
	 *
	 * Hooked to wcac_central_credential_changed from the plugin bootstrap, so
	 * fixing the credential re-arms the job without a settings-form save. It is
	 * deliberately NOT called on every WCAC_Settings::save(): an operator
	 * editing an unrelated field must not put a 401ing job back into rotation,
	 * least of all when browser autofill may just have replaced the password.
	 *
	 * Credential-shaped evidence clears credential-shaped blocks and nothing
	 * else. A successful Central identity probe says nothing about a volume,
	 * zero-write or contract block, and those are the blocks that stand between
	 * an unattended run and a good snapshot being replaced by a bad one.
	 * `wp wcac central-check` is a plausible nightly crontab line; without this
	 * split it would clear a creates block on evidence about something else, and
	 * an unattended clear is indistinguishable from an expiry. Only the two
	 * acknowledged surfaces clear those: the admin "Clear the block and sync
	 * Campus Connect now" button and `wp wcac campus-connect --run
	 * --clear-block`.
	 *
	 * A block written before this key existed carries no kind and is treated as
	 * data, which is the safe reading.
	 *
	 * @return bool True when a block was cleared or none was set.
	 */
	public function clear_campus_block() {
		$state = $this->state();

		if ( ! self::cc_block_active( $state ) ) {
			/*
			 * Nothing is blocked, so there is nothing to clear -- and falling
			 * through to cc_unblock() here would zero cc_fails. central-check
			 * calls this, and a nightly test is a plausible crontab line, so
			 * that fall-through reset the counter every night and made the
			 * five-in-a-row latch unreachable again. The five-count is the
			 * whole of the wait-and-see mechanism now the latch has no expiry.
			 */
			return true;
		}

		if ( 'access' !== (string) $state['cc_block_kind'] ) {
			return false;
		}

		$this->cc_unblock();

		return true;
	}

	/**
	 * Count this run's zeroes, log what they say, and hold the baseline.
	 *
	 * The baseline is NOT advanced by a run that raised the alarm, unless the
	 * operator accepted that run. Writing it there made the alarm one-shot: the
	 * run that warned became the baseline the next run was measured against, so
	 * a regression sending 0 for every row warned once and then logged info for
	 * ever while it went on overwriting.
	 *
	 * @param array $zeroing  Row id => the fields that row carries a zero for.
	 * @param bool  $accepted Whether the operator accepted this run.
	 * @return void
	 */
	protected function cc_zero_profile( array $zeroing, $accepted ) {
		$state  = $this->state();
		$zeroes = array();

		foreach ( $zeroing as $fields ) {
			foreach ( (array) $fields as $field ) {
				$zeroes[ $field ] = isset( $zeroes[ $field ] ) ? $zeroes[ $field ] + 1 : 1;
			}
		}

		$seeded   = ! empty( $state['cc_zeroes_set'] );
		$baseline = isset( $state['cc_zeroes'] ) && is_array( $state['cc_zeroes'] ) ? $state['cc_zeroes'] : array();
		$tripped  = self::zero_profile_trips( $zeroes, $baseline, $seeded );
		$parts    = array();

		foreach ( $zeroes as $field => $count ) {
			$parts[] = sprintf( '%s (%d)', $field, $count );
		}

		if ( ! $seeded || ! $tripped || $accepted ) {
			$this->set_state(
				array(
					'cc_zeroes'     => $zeroes,
					'cc_zeroes_set' => 1,
				)
			);
		}

		if ( ! $seeded ) {
			if ( ! empty( $zeroes ) ) {
				WCAC_Logger::log(
					'info',
					sprintf(
						'Campus Connect read a zero for %d cell(s). There was no previous profile to compare against, so this run sets the baseline: %s.',
						array_sum( $zeroes ),
						implode( ', ', $parts )
					)
				);
			}

			return;
		}

		if ( $tripped ) {
			$risen = array();

			foreach ( $zeroes as $field => $count ) {
				$before = isset( $baseline[ $field ] ) ? (int) $baseline[ $field ] : 0;

				if ( (int) $count > $before ) {
					$risen[] = sprintf( '%s %d -> %d', $field, $before, $count );
				}
			}

			WCAC_Logger::log(
				'warn',
				sprintf(
					'Campus Connect zeroes are up on the last accepted run: %s. A zero was read for %d cell(s) in all: %s.',
					implode( ', ', $risen ),
					array_sum( $zeroes ),
					implode( ', ', $parts )
				)
			);
		}
	}

	/**
	 * Which coordinate map to store, when the coordinate read may have failed.
	 *
	 * The rows are the figures. Coordinates carry none: they are WordCamp ID =>
	 * lat, lng and site, joined per row by the dashboard. So a failure here must
	 * not cost the day's rows, which have already been fetched, mapped, and put
	 * through every guard. Reusing the previous map is safe because of how it is
	 * joined: a camp that had a point keeps it, a camp added today has none and
	 * is simply not placed -- already what happens to any camp the public route
	 * does not carry -- and an entry for a row that has gone is never read.
	 *
	 * An empty array from a successful read is treated as a failure too. The
	 * route answering with nothing is far more likely to be the route having a
	 * bad day than every WordCamp losing its location at once, and storing that
	 * would blank the map rather than leave it a day old.
	 *
	 * @param array|WP_Error $fetched  What the coordinate read returned.
	 * @param array          $previous The stored snapshot's coordinate map.
	 * @return array array( 'coords' => array, 'reused' => bool )
	 */
	public static function coords_to_store( $fetched, array $previous ) {
		if ( is_array( $fetched ) && ! empty( $fetched ) ) {
			return array(
				'coords' => $fetched,
				'reused' => false,
			);
		}

		return array(
			'coords' => $previous,
			'reused' => true,
		);
	}

	/**
	 * Has the zero-write profile risen since the last accepted run?
	 *
	 * The one unbounded overwrite path left. A report regression that starts
	 * sending 0 for every row passes the volume guard (the row count has not
	 * moved), the row floor, the collapse ratio and the key-set check, and
	 * would blank every curated count on the dashboard with nothing logged at
	 * any level. Naming the fields puts it in the log the moment it happens
	 * rather than in a downstream dashboard a week later.
	 *
	 * Compared against the previous profile, not against zero, because a zero
	 * is the ordinary state of a boolean column: Series Event is 0 on every
	 * camp that is not part of a series, which is nearly all of them, so a
	 * count that does not move cannot be the alarm. A field that is new, or
	 * above where it was, is.
	 *
	 * @param array $now      Field name => how many rows carry a zero for it.
	 * @param array $baseline The same, from the last accepted run.
	 * @param bool  $seeded   Whether a baseline has ever been recorded. Without
	 *                        it the first healthy run of every install compares
	 *                        against nothing, finds every field above 0 and
	 *                        warns, which is how an operator learns to read
	 *                        this line as noise.
	 * @return bool
	 */
	public static function zero_profile_trips( array $now, array $baseline, $seeded ) {
		if ( ! $seeded ) {
			return false;
		}

		foreach ( $now as $field => $count ) {
			$before = isset( $baseline[ $field ] ) ? (int) $baseline[ $field ] : 0;

			if ( (int) $count > $before ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Clear a block of any kind, because the operator has acknowledged it.
	 *
	 * clear_campus_block() is the credential hook: it clears an access-shaped
	 * block once a working credential proves the cause is gone, and refuses
	 * anything data-shaped, because no amount of re-testing a credential says
	 * the report stopped growing. The two acknowledged surfaces need the
	 * opposite -- the admin's "Clear the block and sync Campus Connect now" and
	 * `wp wcac campus-connect --run --clear-block` are the operator saying they
	 * have looked. Pointing those at the credential hook left every data-shaped
	 * block permanent: the volume guard, an HTTP 403, five empty reports in a
	 * row, and "every row was dropped for want of an ID". There was no surface
	 * left anywhere that could clear one.
	 *
	 * @return bool Whether a block was standing and has been cleared.
	 */
	public function discard_campus_block() {
		if ( ! self::cc_block_active( $this->state() ) ) {
			return false;
		}

		$this->cc_unblock();

		return true;
	}

	/**
	 * Accept one report that has grown past the volume guard.
	 *
	 * Set by `wp wcac campus-connect --run --clear-block --accept-growth` and consumed by the
	 * next cc_volume_ok(). It is state rather than a job-payload key so that
	 * job_campus_connect() stays argument-free and run_job() keeps calling it
	 * with nothing.
	 *
	 * One "I have reviewed this run" covers both readings of the same report:
	 * the row count here and the zero-write profile it leaves behind. A third
	 * used to sit beside them, counting the rows a run created in the base.
	 * Splitting them into separate flags
	 * would mean an operator who accepted a bigger report still had to answer
	 * for the creates and the zeroes that came with it, from a second and third
	 * command that do not exist.
	 *
	 * @return void
	 */
	public function allow_campus_growth_once() {
		$this->set_state( array( 'cc_growth_once' => 1 ) );
	}


	/**
	 * Record one successful Campus Connect read.
	 *
	 * Clears the latch and its reason, because a read that got through is the
	 * evidence the cause is gone. cc_last_error is owned here too: leaving it
	 * alone let the error row keep showing a stale string from an unrelated
	 * earlier failure long after the run that wrote it.
	 *
	 * It used to carry a second half, counting runs where the report arrived
	 * but some rows failed to write, and latching after five. Nothing writes
	 * rows anywhere any more, so that half was unreachable -- its one caller
	 * could only pass zero failed chunks -- and the counter it kept could only
	 * ever read 0 on the screen that rendered it.
	 *
	 * @param int $read Rows the report returned.
	 * @return void
	 */
	protected function cc_ok( $read ) {
		$state = $this->state();
		$high  = (int) $state['cc_high_rows'];

		$this->set_state(
			array(
				'cc_fails'      => 0,
				'cc_block'      => 0,
				'cc_block_why'  => '',
				'cc_block_kind' => '',
				'cc_last_ok'    => time(),
				'cc_last_rows'  => (int) $read,
				'cc_last_error' => '',
				// Seeded on the first successful run and then left where it is.
				// Raising it to every accepted run's row count made the volume
				// guard ratchet instead of guard: from 142 its ceiling ran 213,
				// 320, 480, 720, 1080, 1620, so six accepted runs reached the
				// number cc_volume_ok() was written to refuse, with nothing
				// blocked and nothing logged on the way. The mark now moves only
				// where an operator has explicitly accepted a bigger report, in
				// cc_volume_ok().
				'cc_high_rows'  => $high > 0 ? $high : (int) $read,
			)
		);
	}

	/**
	 * Classify, count and record one Campus Connect failure.
	 *
	 * Every failure path goes through here. Causes that a retry cannot answer
	 * -- no credential, insecure transport, HTTP 401, HTTP 403 -- latch at
	 * once; everything else, including a route that 404s and a redirect that
	 * loses the credential, latches only after five consecutive failures, so
	 * the job neither loops forever into a 200-entry log ring nor gives up on a
	 * blip. The five-count is the whole of the wait-and-see mechanism now that
	 * the latch has no expiry, which is why the 404 and the 3xx sit on it.
	 *
	 *
	 * @param WP_Error $error Failure.
	 * @return void
	 */
	protected function cc_fail( WP_Error $error ) {
		$data   = $error->get_error_data();
		$data   = is_array( $data ) ? $data : array();
		$code   = (string) $error->get_error_code();
		$status = $this->error_status( $error );
		$state  = $this->state();
		$fails  = (int) $state['cc_fails'] + 1;

		$this->tally( 1 );

		$why = '';

		if ( 'wcac_central_no_credential' === $code ) {
			$why = 'No Central credential is configured, so the Campus Connect report cannot be requested.';
		} elseif ( 'wcac_central_insecure' === $code ) {
			$why = $error->get_error_message();
		} elseif ( 401 === $status ) {
			$why = 'Central rejected the credential (HTTP 401). Three things cause this: the username or application password is wrong, the password was revoked, or this host strips the Authorization header before PHP sees it. Run "wp wcac central-check" to tell them apart.';
		} elseif ( 403 === $status ) {
			$why = 'Authenticated, but that Central account holds neither the campus_connect_viewer subrole nor view_wordcamp_reports (HTTP 403). Ask for campus_connect_viewer, which opens this one report and nothing else.';
		} elseif ( 404 === $status ) {
			$why = 'The Campus Connect report route is not there (HTTP 404). It may have been renamed.';
		} elseif ( $status >= 300 && $status < 400 ) {
			$why = sprintf( 'Central redirected the request (HTTP %d) and the credential was not followed to the new host. Check the Source site setting.', $status );
		}

		/*
		 * A 404 and a redirect are the two classified causes a retry can still
		 * answer, so they ride the five-in-a-row counter rather than latching on
		 * sight. Removing the twelve-hour expiry took away the only retry they
		 * ever had; the arming rule absorbs that instead. Neither writes a row on
		 * any of those five runs, so the wait costs nothing in the destination
		 * table, and cc_fails climbs visibly on the status screen throughout.
		 * What is left latching immediately -- no credential, insecure transport,
		 * 401, 403 -- is exactly the set a retry cannot fix. Of those only the
		 * first three are recorded as 'access': a 403 says the credential is
		 * fine and the account lacks the capability, so a credential test is no
		 * evidence against it.
		 *
		 * $reason still prefers the classified sentence, so the operator reads
		 * the same explanation on run 1 as before; only the latch is deferred.
		 */
		$immediate = '' !== $why && 404 !== $status && ! ( $status >= 300 && $status < 400 );

		/*
		 * Only a credential-shaped fault may be stood down by a credential
		 * test. A 403 concedes in its own reason string that the password is
		 * fine and the ACCOUNT lacks the capability; a 404 or a redirect is a
		 * route problem. central-check proves exactly one thing -- that the
		 * credential authenticates -- so letting it clear those meant a
		 * nightly cron stood the block down on evidence about something else.
		 */
		$credential_shaped = 'wcac_central_no_credential' === $code
			|| 'wcac_central_insecure' === $code
			|| 401 === $status;
		$reason    = '' !== $why ? $why : $error->get_error_message();

		$this->set_state(
			array(
				'cc_fails'      => $fails,
				'cc_last_error' => $reason,
			)
		);

		// Status code and route only. The Central username is a third party's
		// WordPress.org login and log lines are pasted into public issues.
		WCAC_Logger::log(
			'error',
			sprintf(
				'Campus Connect sync failed at wordcamp-reports/v1/campus-connect-details (%s, HTTP %d): %s',
				$code,
				$status,
				$reason
			)
		);

		if ( $immediate ) {
			$this->cc_block( $why, $credential_shaped ? 'access' : 'data' );

			return;
		}

		if ( $fails >= 5 ) {
			/*
			 * cc_fail() funnels far more than credential faults -- an empty
			 * report, a lost ID key, a zero-write profile all arrive here.
			 * Hard-coding 'access' let central-check stand those down on
			 * evidence about the credential, which says nothing about them.
			 * $why is non-empty only for the classified access-shaped causes.
			 */
			$this->cc_block( sprintf( 'Campus Connect has failed five times in a row and will not run again until that is cleared. Last reason: %s', $reason ), $credential_shaped ? 'access' : 'data' );
		}
	}

	/**
	 * Write the snapshot the dashboard reads.
	 *
	 * Two sources, and only one of them needs a credential. The rows are the
	 * report rows this run already fetched, mapped and volume-checked. The
	 * coordinates come from Central's public WordCamps route, which answers an
	 * anonymous request, so the map survives a lapsed report credential.
	 *
	 * A coordinate failure is logged, cc_snapshot_error is set, and the previous
	 * snapshot is kept whole. Note what that means now that nothing else is
	 * written: this run's rows are discarded with the failed coordinates, so a
	 * transient failure of the public route costs the whole read until tomorrow.
	 * It was a cheaper trade when a write to a second system happened anyway.
	 *
	 * @param array $records Mapped rows, keyed by WordCamp ID.
	 * @return void
	 */
	protected function write_campus_snapshot( array $records ) {
		$fetched  = $this->source->campus_coords();
		$stored_c = WCAC_Campus_Snapshot::get();
		$previous = isset( $stored_c['coords'] ) && is_array( $stored_c['coords'] ) ? $stored_c['coords'] : array();
		$decision = self::coords_to_store( $fetched, $previous );
		$coords   = $decision['coords'];
		$why      = is_wp_error( $fetched ) ? $fetched->get_error_message() : 'the route returned no coordinates';

		if ( $decision['reused'] ) {
			WCAC_Logger::log(
				'warn',
				sprintf(
					'Campus Connect coordinates could not be read (%1$s). The rows are stored with %2$s, so the figures are current and the map may be a day behind.',
					$why,
					$previous ? sprintf( 'the %d coordinate(s) from the last good read', count( $previous ) ) : 'no coordinates, because none have been stored yet'
				)
			);
		}

		$snapshot = WCAC_Mapper::campus_snapshot( array_values( $records ), $coords, WCAC_Mapper::read_stamp() );
		$stored   = WCAC_Campus_Snapshot::store( $snapshot );

		if ( is_wp_error( $stored ) ) {
			// Not tallied as a read error: the report itself arrived fine. What
			// failed is this plugin's refusal to publish a reading it does not
			// believe, which is the guard working rather than the read breaking.
			WCAC_Logger::log( 'error', 'Campus Connect snapshot refused: ' . $stored->get_error_message() );

			$this->set_state( array( 'cc_snapshot_error' => $stored->get_error_message() ) );

			return;
		}

		$this->set_state(
			array(
				'cc_snapshot_at'     => gmdate( 'c' ),
				'cc_snapshot_rows'   => count( $snapshot['rows'] ),
				'cc_snapshot_coords' => count( $snapshot['coords'] ),
				// Not cleared on a reused map: the rows are current but the
				// coordinates are not, and the screen should say which.
				'cc_snapshot_error'  => $decision['reused']
					? sprintf( 'Coordinates could not be read (%s). The rows below are current; the map is from the last good read.', $why )
					: '',
			)
		);

		WCAC_Logger::log(
			'info',
			sprintf(
				'Campus Connect snapshot updated: %d event row(s), %d coordinate(s).',
				count( $snapshot['rows'] ),
				count( $snapshot['coords'] )
			)
		);

		/*
		 * Told last, after the state and the log, so anything that rebuilds on
		 * this signal sees a snapshot that is already stored and already
		 * accounted for. Fire-and-forget: if nothing listens, nothing happens,
		 * and this job neither knows nor cares.
		 */
		do_action(
			WCAC_Campus_Snapshot::UPDATED_ACTION,
			array(
				'read_at' => $snapshot['read_at'],
				'rows'    => count( $snapshot['rows'] ),
				'coords'  => count( $snapshot['coords'] ),
			)
		);
	}

	protected function cc_volume_ok( $incoming, $accepted = false ) {
		$incoming = (int) $incoming;
		$state    = $this->state();
		$high     = (int) $state['cc_high_rows'];

		if ( $accepted ) {
			// The flag itself is consumed at run entry, not here: this guard
			// sits behind six early returns, and clearing it only on arrival
			// left it armed and invisible whenever one of those fired first.
			$this->set_state( array( 'cc_high_rows' => $incoming ) );

			return true;
		}

		if ( $high < 1 ) {
			return true;
		}

		$ceiling = max( $high + 50, (int) ceil( $high * 1.5 ) );

		if ( $incoming <= $ceiling ) {
			return true;
		}

		WCAC_Logger::log(
			'error',
			sprintf(
				'Campus Connect report returned %d rows against a high-water mark of %d (ceiling %d). Nothing was written.',
				$incoming,
				$high,
				$ceiling
			)
		);

		$this->cc_block(
			sprintf(
				'The Campus Connect report jumped from %d rows to %d in one run. Check the report on Central, then accept it with: wp wcac campus-connect --run --clear-block --accept-growth',
				$high,
				$incoming
			)
		);

		return false;
	}

	/**
	 * Read Campus Connect once and store the snapshot. Fired by WP-Cron.
	 *
	 * The only entry point there is. The queue this job used to ride on set the
	 * running lock; this method owns it, or cc_running()
	 * would be reading a transient nothing ever writes and two ticks could
	 * overlap on one read of Central.
	 *
	 * The lock is released in a finally block: a fatal part-way through a read
	 * would otherwise leave it held for its whole TTL and skip every tick until
	 * it expired.
	 *
	 * @return bool True if this call ran the read, false if another holds the lock.
	 */
	public function run_daily() {
		if ( $this->cc_running() ) {
			WCAC_Logger::log( 'info', 'Campus Connect: a read is already running, so this tick did nothing.' );

			return false;
		}

		set_transient( self::CC_LOCK, 1, self::CC_LOCK_TTL );

		try {
			$this->campus_connect_run();
		} finally {
			delete_transient( self::CC_LOCK );
		}

		return true;
	}

	protected function campus_connect_run() {
		if ( $this->cc_blocked() ) {
			// Gating only the enqueue is not enough: jobs already sitting in
			// a read begun before the latch armed would still finish, and three presses
			// of "Sync changes now" would mean three more rejected Basic auth
			// attempts against a third party's server.
			WCAC_Logger::log( 'warn', 'Campus Connect job skipped: the sync is blocked. ' . $this->cc_block_reason() );

			return;
		}

		/*
		 * Consume --accept-growth here, before any early return can strand it.
		 * The flag waives three separate guards (volume, creates and the zero
		 * profile), and it used to survive a run that never reached them -- a
		 * maintenance page, an empty report, a source error. It would then sit
		 * armed and invisible, since no surface renders it, and silence all
		 * three guards on some later unattended run the operator never saw.
		 * Reading it once per run means it can only ever waive the run the
		 * operator was actually looking at.
		 */
		$accepted = ! empty( $this->state()['cc_growth_once'] );

		if ( $accepted ) {
			$this->set_state( array( 'cc_growth_once' => 0 ) );
		}

		$state = $this->state();


		$rows = $this->source->campus_connect();

		if ( is_wp_error( $rows ) ) {
			$this->cc_fail( $rows );

			return;
		}

		// Zero rows is never a legitimate answer for a table with 142 curated
		// members, and it is what a maintenance page or a broken report query
		// looks like once the envelope check has passed. Routed through
		// cc_fail() so it latches rather than repeating forever.
		if ( empty( $rows ) ) {
			$this->cc_fail( new WP_Error( 'wcac_central_empty', 'Campus Connect report returned no rows; nothing written.' ) );

			return;
		}

		$keys = WCAC_Mapper::campus_key_report( $rows );

		if ( in_array( 'ID', $keys['missing'], true ) ) {
			$this->cc_fail( new WP_Error( 'wcac_central_contract', 'The report no longer contains an ID key; every row would be dropped.' ) );

			return;
		}

		if ( ! empty( $keys['missing'] ) ) {
			WCAC_Logger::log(
				'warn',
				sprintf(
					'Campus Connect report is missing %d documented key(s): %s. Those columns will not update.',
					count( $keys['missing'] ),
					implode( ', ', $keys['missing'] )
				)
			);
		}

		if ( ! empty( $keys['unexpected'] ) ) {
			WCAC_Logger::log(
				'info',
				sprintf(
					'Campus Connect report carries %d key(s) this plugin does not map: %s.',
					count( $keys['unexpected'] ),
					implode( ', ', $keys['unexpected'] )
				)
			);
		}

		// A rename is otherwise a permanent, completely silent no-op -- City
		// and Country would simply stop updating and the run would still report
		// "142 updated". Comparing against the stored set is also the only
		// thing that can see the 13-vs-14 key capability difference in BOTH
		// directions.
		$known = is_array( $state['cc_keys'] ) ? $state['cc_keys'] : array();

		if ( ! empty( $known ) && $known !== $keys['observed'] ) {
			$gone  = array_values( array_diff( $known, $keys['observed'] ) );
			$fresh = array_values( array_diff( $keys['observed'], $known ) );

			WCAC_Logger::log(
				'warn',
				sprintf(
					'Campus Connect report key set changed since the last run. Gone: %s. New: %s.',
					empty( $gone ) ? 'none' : implode( ', ', $gone ),
					empty( $fresh ) ? 'none' : implode( ', ', $fresh )
				)
			);
		}

		$allowed  = WCAC_Mapper::campus_allowed_status();
		$records  = array();
		$dupes    = array();
		$unmapped = array();
		$absent   = array();
		$zeroing  = array();
		$skipped  = 0;
		$blank    = 0;
		$dates    = 0;
		$ints     = 0;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				++$skipped;

				continue;
			}

			$mapped = WCAC_Mapper::campus_event( $row, $allowed );
			$dates += (int) $mapped['notes']['date_unparsed'];
			$ints  += (int) $mapped['notes']['int_unparsed'];
			$slug   = '' === $mapped['slug'] ? '(blank)' : $mapped['slug'];

			if ( 'unmapped' === $mapped['status'] ) {
				$unmapped[ $slug ] = isset( $unmapped[ $slug ] ) ? $unmapped[ $slug ] + 1 : 1;
			} elseif ( 'absent' === $mapped['status'] ) {
				$absent[ $slug ] = isset( $absent[ $slug ] ) ? $absent[ $slug ] + 1 : 1;
			} elseif ( 'missing' === $mapped['status'] ) {
				++$blank;
			}

			if ( $mapped['id'] < 1 ) {
				++$skipped;

				continue;
			}

			// De-duplicate on the WordCamp ID. Two rows carrying the same ID
			// would otherwise both reach the snapshot, where the later one wins
			// by position, so which of the two the dashboard shows would depend
			// on the order the report happened to send them in.
			if ( isset( $records[ $mapped['id'] ] ) ) {
				$dupes[] = $mapped['id'];
			}

			// Count what this row would zero. campus_int() returns int 0 and
			// campus_text() returns the string "0", and both are emitted
			// deliberately -- a wrong non-zero count has to be correctable back
			// down. Counting is the cheap half of that bargain.
			//
			// Collected per WordCamp ID, in step with $records, so a duplicated
			// ID counts once for the row that survives rather than once per row
			// read. An empty list is stored too, so a later duplicate carrying a
			// real count clears an earlier zero one.
			$zeroed = array();

			foreach ( $mapped['fields'] as $field => $value ) {
				if ( 0 === $value || '0' === $value ) {
					$zeroed[] = $field;
				}
			}

			$zeroing[ $mapped['id'] ] = $zeroed;
			$records[ $mapped['id'] ] = $mapped['fields'];
		}

		$this->set_state(
			array(
				'cc_unmapped' => $unmapped,
				'cc_absent'   => $absent,
			)
		);

		if ( ! empty( $dupes ) ) {
			WCAC_Logger::log(
				'warn',
				sprintf(
					'Campus Connect report carried %d duplicate WordCamp ID(s); the last row for each won: %s.',
					count( $dupes ),
					implode( ', ', array_unique( $dupes ) )
				)
			);
		}

		// A Campus Connect row with no post ID is not an ordinary condition.
		if ( $skipped > 0 ) {
			$this->tally( 1 );
			WCAC_Logger::log( 'error', sprintf( '%d Campus Connect row(s) had no usable ID and were dropped.', $skipped ) );
		}

		if ( empty( $records ) ) {
			$this->cc_block( 'Every Campus Connect row was dropped for want of an ID -- the report contract has changed.' );

			return;
		}

		/*
		 * One acceptance covers the row count, the rows this run creates and
		 * the zero-write profile it leaves behind, because all three are
		 * readings of the same report. $accepted was consumed at the top of
		 * this run; see campus_connect_run().
		 */
		if ( ! $this->cc_volume_ok( count( $rows ), $accepted ) ) {
			return;
		}

		$this->cc_zero_profile( $zeroing, $accepted );

		// Persisted here rather than at the point of comparison: a run refused
		// by the volume guard must not consume the key-drift baseline, or the
		// next run would compare against the refused run's key set and stay
		// silent about a rename that arrived in the same regression.
		$this->set_state(
			array(
				'cc_keys'   => $keys['observed'],
				'cc_series' => $keys['series'] ? 1 : 0,
			)
		);

		/*
		 * The dashboard's own copy, and the only thing this run writes. These
		 * rows have passed every guard above, so they are a good reading of the
		 * report. This is the whole point of the snapshot: the reporting path
		 * depends on nothing but this site.
		 */
		$this->write_campus_snapshot( $records );

		/*
		 * Reported as a clean run rather than a skip: the report was read in
		 * full, every guard above it passed, and the snapshot -- the only thing
		 * reading this run -- was written. The written count stays 0 because
		 * nothing is written anywhere else; it is the snapshot that matters.
		 */
		$this->cc_ok( count( $rows ) );

		WCAC_Logger::log(
			'info',
			sprintf( 'Campus Connect: %d row(s) read and the snapshot updated.', count( $rows ) )
		);
	}

}