<?php
/**
 * Students and mentors off Airtable - what the site still owes Airtable before the freeze (design 8.3, its last
 * paragraph), and the one way to write every waiting or failed registration at once.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `wp wpcredits people_owed [--write]`, the operator's look before the freeze.
 *
 * - **The counts are the guard's.** `lines()` reads `WPCPM_People_Guard::owed()`, the same four counts the switch
 *   refuses on, and says for each what to do while the record is not frozen; then whether either sync runs and when
 *   each is next due, in UTC. It prints counts and times only: no address, name or key.
 * - **`--write`** sends every waiting or failed registration, oldest first, through the registration process, as
 *   Write it now does one, and counts what each answered.
 * - **The freeze first, then the mode**, as every writer asks: while frozen nothing is tried, and the answer is the
 *   freeze's line for a press with nothing typed; once the site keeps the record nothing is owed to Airtable, and the
 *   command says so and writes nothing.
 *
 * Nothing hooks this class: only the command's wrapper calls it.
 */
final class WPCPM_People_Owed {

	/** What `process()` can answer, in the order `--write` prints them. */
	private const OUTCOMES = array( 'written', 'account', 'already', 'waiting', 'failed', 'busy', 'skipped' );

	/**
	 * What the site still owes Airtable, one line each, then the two syncs.
	 *
	 * @return string[]
	 */
	public static function lines(): array {
		$owed  = WPCPM_People_Guard::owed();
		$lines = array();

		$count = isset( $owed['registrations'] ) ? (int) $owed['registrations'] : 0;

		if ( $count > 0 ) {
			$lines[] = sprintf(
				/* translators: %d: how many registrations wait or failed. */
				_n( '%d registration is waiting or failed. Write it: Students > Registrations, Write it now, or wp wpcredits people_owed --write.', '%d registrations are waiting or failed. Write them: Students > Registrations, Write it now, or wp wpcredits people_owed --write.', $count, 'wpcredits-program-manager' ),
				$count
			);
		}

		$count = isset( $owed['mentor_rows'] ) ? (int) $owed['mentor_rows'] : 0;

		if ( $count > 0 ) {
			$lines[] = sprintf(
				/* translators: %d: how many mentors' Airtable rows are owed. */
				_n( '%d mentor row is owed. On the application\'s page, press Write the Airtable row again.', '%d mentor rows are owed. On each application\'s page, press Write the Airtable row again.', $count, 'wpcredits-program-manager' ),
				$count
			);
		}

		$count = isset( $owed['graduations'] ) ? (int) $owed['graduations'] : 0;

		if ( $count > 0 ) {
			$lines[] = sprintf(
				/* translators: %d: how many graduations are owed to Airtable. */
				_n( '%d graduation is owed. The Students waiting to graduate card says what Airtable lacks for each.', '%d graduations are owed. The Students waiting to graduate card says what Airtable lacks for each.', $count, 'wpcredits-program-manager' ),
				$count
			);
		}

		$count = isset( $owed['batches'] ) ? (int) $owed['batches'] : 0;

		if ( $count > 0 ) {
			// A batch being created cannot be canceled, and it goes on by itself, as the school's import page says. A batch
			// stopped part way is never counted (`WPCPM_People_Guard::owed()`): it owes Airtable nothing more.
			$lines[] = sprintf(
				/* translators: %d: how many school imports are being created. */
				_n( '%d school import is being created. It carries on by itself, and Continue on the school\'s import page picks it up now.', '%d school imports are being created. Each carries on by itself, and Continue on each school\'s import page picks it up now.', $count, 'wpcredits-program-manager' ),
				$count
			);
		}

		if ( array() === $lines ) {
			$lines[] = __( 'Nothing is owed to Airtable.', 'wpcredits-program-manager' );
		}

		$running = array();

		if ( WPCPM_Students_Sync::is_running() ) {
			$running[] = __( 'students', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Mentors_Sync::is_running() ) {
			$running[] = __( 'mentors', 'wpcredits-program-manager' );
		}

		if ( array() === $running ) {
			$lines[] = __( 'Neither sync is running.', 'wpcredits-program-manager' );
		}

		foreach ( $running as $sync ) {
			/* translators: %s: which sync, "students" or "mentors". */
			$lines[] = sprintf( __( 'The %s sync is running.', 'wpcredits-program-manager' ), $sync );
		}

		$next = (int) wp_next_scheduled( WPCPM_Students_Sync::CRON_AUTO );

		if ( $next > 0 ) {
			/* translators: %s: when the students sync next runs, in UTC, as "2026-12-27 06:00". */
			$lines[] = sprintf( __( 'The students sync is next due at %s UTC.', 'wpcredits-program-manager' ), gmdate( 'Y-m-d H:i', $next ) );
		} else {
			$lines[] = __( 'The students sync is not scheduled.', 'wpcredits-program-manager' );
		}

		$next = (int) wp_next_scheduled( WPCPM_Mentors_Sync::CRON_DAILY );

		if ( $next > 0 ) {
			/* translators: %s: when the mentors sync next runs, in UTC, as "2026-12-27 06:00". */
			$lines[] = sprintf( __( 'The mentors sync is next due at %s UTC.', 'wpcredits-program-manager' ), gmdate( 'Y-m-d H:i', $next ) );
		} else {
			$lines[] = __( 'The mentors sync is not scheduled.', 'wpcredits-program-manager' );
		}

		return $lines;
	}

	/**
	 * Write every waiting or failed registration now, oldest first, through the registration process.
	 *
	 * A registration held for an Administrator is tried as well, and keeps its hold: only Write it now takes it off.
	 *
	 * The command runs in one process that keeps its copy of the freeze's option, so each registration asks the
	 * freeze's own row first (`frozen_fresh()`): once it answers frozen, that registration and every one after it is
	 * counted waiting, as each answers while the record is frozen, and none is tried.
	 *
	 * @param WPCPM_Airtable|null $airtable The client, or null for the site's own.
	 * @return array|WP_Error What `process()` answered, outcome => how many, every outcome there; `wpcpm_people_frozen`
	 *                        while frozen, with the line for a press with nothing typed; `wpcpm_owed_site_mode` once the
	 *                        site keeps the record.
	 */
	public static function write( $airtable = null ) {
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			return new WP_Error( 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() );
		}

		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			return self::site_refusal();
		}

		$counts = array_fill_keys( self::OUTCOMES, 0 );
		$posts  = WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING, WPCPM_Student_Registration::STATE_FAILED ), 0, 'ASC' );

		$frozen = false;

		foreach ( $posts as $post ) {
			$frozen  = $frozen || self::frozen_fresh();
			$outcome = $frozen ? WPCPM_Student_Registration::STATE_WAITING : (string) WPCPM_Student_Registration_Process::process( (int) $post->ID, $airtable );

			if ( isset( $counts[ $outcome ] ) ) {
				++$counts[ $outcome ];
			}
		}

		return $counts;
	}

	/**
	 * `wp wpcredits people_owed [--write]`.
	 *
	 * @param array $args       Positional arguments; none.
	 * @param array $assoc_args `write` to write the waiting and failed registrations.
	 */
	public static function command( array $args, array $assoc_args ): void {
		if ( ! empty( $assoc_args['write'] ) ) {
			$counts = self::write();

			if ( is_wp_error( $counts ) ) {
				WP_CLI::error( $counts->get_error_message() );
				return;
			}

			foreach ( self::outcome_lines( $counts ) as $line ) {
				WP_CLI::log( $line );
			}

			return;
		}

		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			WP_CLI::error( self::site_refusal()->get_error_message() );
			return;
		}

		foreach ( self::lines() as $line ) {
			WP_CLI::log( $line );
		}
	}

	/**
	 * What `--write` did, one line for each outcome counted.
	 *
	 * @param array $counts What `write()` answered.
	 * @return string[]
	 */
	private static function outcome_lines( array $counts ) {
		$lines = array();

		foreach ( self::OUTCOMES as $outcome ) {
			$count = isset( $counts[ $outcome ] ) ? (int) $counts[ $outcome ] : 0;

			if ( $count > 0 ) {
				$lines[] = sprintf( self::outcome_text( $outcome, $count ), $count );
			}
		}

		if ( array() === $lines ) {
			$lines[] = __( 'No registration is waiting or failed, so nothing was written.', 'wpcredits-program-manager' );
		}

		return $lines;
	}

	/**
	 * One outcome's line, its singular or plural.
	 *
	 * @param string $outcome One of `OUTCOMES`.
	 * @param int    $count   How many.
	 * @return string With one `%d`.
	 */
	private static function outcome_text( $outcome, $count ) {
		switch ( $outcome ) {
			case 'written':
				/* translators: %d: how many registrations were written to Airtable. */
				return _n( '%d registration written.', '%d registrations written.', $count, 'wpcredits-program-manager' );
			case 'account':
				/* translators: %d: how many registrations were filed under an account that holds their address. */
				return _n( '%d registration filed: its address has an account already.', '%d registrations filed: their addresses have accounts already.', $count, 'wpcredits-program-manager' );
			case 'already':
				/* translators: %d: how many registrations were filed as registered already. */
				return _n( '%d registration filed: registered already.', '%d registrations filed: registered already.', $count, 'wpcredits-program-manager' );
			case 'waiting':
				/* translators: %d: how many registrations still wait for another try. */
				return _n( '%d registration still waiting. The hourly run tries it again.', '%d registrations still waiting. The hourly run tries them again.', $count, 'wpcredits-program-manager' );
			case 'failed':
				/* translators: %d: how many registrations could not be written. */
				return _n( '%d registration failed. Students > Registrations says why.', '%d registrations failed. Students > Registrations says why.', $count, 'wpcredits-program-manager' );
			case 'busy':
				/* translators: %d: how many registrations another request was settling at the time. */
				return _n( '%d registration not tried: another request holds its address. Run the command again.', '%d registrations not tried: other requests hold their addresses. Run the command again.', $count, 'wpcredits-program-manager' );
		}

		/* translators: %d: how many registrations were settled by another request before their try. */
		return _n( '%d registration settled meanwhile.', '%d registrations settled meanwhile.', $count, 'wpcredits-program-manager' );
	}

	/**
	 * Whether the record is frozen for the move, read from the freeze's own row (`WPCPM_People_Freeze::holds_fresh()`).
	 *
	 * @return bool
	 */
	private static function frozen_fresh() {
		if ( ! class_exists( 'WPCPM_People_Freeze' ) ) {
			return false;
		}

		return WPCPM_People_Freeze::holds_fresh();
	}

	/**
	 * The answer once the site keeps the record.
	 *
	 * @return WP_Error `wpcpm_owed_site_mode`.
	 */
	private static function site_refusal() {
		return new WP_Error( 'wpcpm_owed_site_mode', __( 'The site keeps the students\' and mentors\' record now, so nothing is owed to Airtable. Nothing was written.', 'wpcredits-program-manager' ) );
	}
}
