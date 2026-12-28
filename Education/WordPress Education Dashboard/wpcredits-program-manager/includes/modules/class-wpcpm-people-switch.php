<?php
/**
 * Students and mentors off Airtable - the switch of the students' and mentors' record (`people_on_site`): the one way
 * the setting changes, for the settings screen's save and the command line alike, and the way back.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One way to change the setting `people_on_site` (design 8.1), and one way off (design 8.9).
 *
 * - **Off to on** is never made by `change()`: the setting is turned on by `wp wpcredits people_switch` (`command()`,
 *   `run()`), in its seventh step, since the move runs in steps that must be able to resume. `change()` refuses it
 *   with the command's sentence, and the settings screen saves the rest of its tab.
 * - **On to off** goes through `off()`, which has no guard: it stamps every account changed on the site as kept, puts
 *   back what the switch's sixth step kept, turns the setting off, writes one history row, and then puts the site's
 *   registrations back to waiting. A refused row undoes the change. Made after the seventh step and before the last,
 *   it also does what the last step would have done for the way back: it tells the sitting's registered already
 *   registrations and lifts the sitting's freeze. Once nothing is left owed it sets the sitting aside (`earlier()`),
 *   so the switch can run again from its first step.
 * - **Before the seventh step is stamped** a sitting is given up through `abandon()` (`wp wpcredits people_switch
 *   --abandon`), which undoes the steps made, lifts the freeze and leaves the site as it was before the first.
 *
 * Only this class and `WPCPM_People`, which reads it, name the setting in a call: `bin/test-people-switch.php` reads
 * the source for that. `WPCPM_Settings::patch()` and `WPCPM_Settings::save()` themselves ask none of this.
 */
final class WPCPM_People_Switch {

	/**
	 * The switch's steps: step => array( 'at', 'by', 'facts' ), and `kept`, the values its sixth step changed; the
	 * fourth step's marker (`rebuilding`), kept with the sitting once that step began; and, while one is under way or
	 * was cut short, the marker of the seventh step (`turning`), of the way back (`back`) and of an abandon
	 * (`abandoning`); once the saved comparison was deleted after the eighth step, its counts (`parity`,
	 * `WPCPM_People_Parity_Retention`); and `earlier`, the sittings a completed way back set aside (`earlier()`).
	 */
	const OPT_STEPS = 'wpcpm_people_switch_steps';

	/** The lock the switch's command runs under, and the way back too. */
	const LOCK = 'wpcpm_people_switch';

	/**
	 * The user meta the way back stamps on an account changed on the site after the move (the time it was stamped):
	 * neither sync takes such an account's role, school or list of students until `wp wpcredits people_kept --clear`.
	 */
	const META_KEPT = 'wpcpm_people_kept';

	/**
	 * How long the switch's lock holds, in seconds, each time it is taken or held on: before each step, before each
	 * stamp, and after every page and every wait of the comparing fill, so a run that stopped holds its place for five
	 * minutes at most.
	 */
	private const LOCK_TTL = 300;

	/** The refusals that end a sitting: running the command again does not help, starting over does. */
	private const START_OVER = array( 'wpcpm_people_switch_thawed', 'wpcpm_people_switch_filled' );

	/** The refusals whose own sentence names the command to run, so the run's line about running the command again is left out. */
	private const NAMES_ITS_COMMAND = array( 'wpcpm_people_switch_back' );

	/** How many sittings set aside the steps' option keeps: the newest, the oldest dropped first. */
	private const EARLIER_MAX = 10;

	/** The switch's steps, in the order they run. */
	const STEPS = array(
		1 => 'compare',
		2 => 'arrivals',
		3 => 'stamps',
		4 => 'views',
		5 => 'accounts',
		6 => 'retire',
		7 => 'setting',
		8 => 'open',
	);

	/**
	 * Change the setting: refuse a turn on, run the way back for a turn off, and store.
	 *
	 * The caller says how the value is stored, since the screen stores the whole tab with it and the command the one
	 * setting: `$store( $allowed )` is called once, with false when the change was refused (the screen then stores the
	 * rest of its tab with the setting as it was; the command stores nothing), and with true once `off()` turned it
	 * off. It answers the setting as stored after it, and what the way back said after its two counts and why it is not
	 * finished, as `off()` answers them, so a Save can show the person who unticked the box what the command would print.
	 * A dry run calls nothing.
	 *
	 * @param bool     $to    The value the setting is to take; the caller has seen it differs from the stored one.
	 * @param callable $store Stores the change, or the rest without it; answers the setting as stored after it.
	 * @param bool     $dry   True to answer what would happen: nothing is stored or run.
	 * @return array{refusal: WP_Error|null, stored: bool|null, warning: string, lines: string[], stopped: WP_Error|null}
	 *               `stored` is null when `$store` was not called; `warning` is '' in this release; `lines` and
	 *               `stopped` are `off()`'s, empty and null unless a way back ran.
	 */
	public static function change( $to, callable $store, $dry = false ): array {
		$out = array(
			'refusal' => null,
			'stored'  => null,
			'warning' => '',
			'lines'   => array(),
			'stopped' => null,
		);

		if ( $to ) {
			$out['refusal'] = new WP_Error( 'wpcpm_people_switch_command', __( 'Turn the students\' and mentors\' record on with wp wpcredits people_switch: it runs in steps that must be able to resume.', 'wpcredits-program-manager' ) );

			if ( ! $dry ) {
				$out['stored'] = (bool) call_user_func( $store, false );
			}

			return $out;
		}

		if ( $dry ) {
			return $out;
		}

		$back = self::off( get_current_user_id() );

		if ( is_wp_error( $back ) ) {
			$out['refusal'] = $back;
			$out['stored']  = (bool) call_user_func( $store, false );

			return $out;
		}

		$out['lines']   = $back['lines'];
		$out['stopped'] = $back['stopped'];
		$out['stored']  = (bool) call_user_func( $store, true );

		return $out;
	}

	/**
	 * The way back to Airtable (design 8.9), with no guard, under the switch's lock, in this order:
	 *
	 * 1. **The kept stamps** (`META_KEPT`, the first time stays): every account that is the author of a record with a
	 *    site key, or of a record a history row of kind `enrollment_moved`, `enrollment_changed` or
	 *    `mentor_rec_changed` names since the switch turned the setting on (every such row when it has no time). An
	 *    email stamp writes no such row, so an account whose only change is one is not stamped.
	 * 2. **The marker `back`** (`at`, `by`, `kept`: how many accounts this way back keeps) in `OPT_STEPS`, then what the
	 *    switch's sixth step kept put back, the setting turned off and read back, and one history row on the program. A
	 *    setting that did not go off, or a refused row, puts the kept values as the sixth step left them (and the setting
	 *    back on) and takes the marker out, so the history never lacks a change that was made, nor holds one that was
	 *    not.
	 * 3. **Once the row is written**, every registration the site made into an enrollment back to waiting
	 *    (`WPCPM_Student_Registration::back_to_waiting()`, read by its `enrollment` key alone; one refused is passed
	 *    over), for the hourly run to write to Airtable while its enrollment stays on the site, unread; and a run of
	 *    either sync its count check stopped before the switch cancelled as that sync's cancel does, so the first sync
	 *    after the way back reads Airtable afresh (a running one is left alone).
	 * 4. **Made after the seventh step and before the last** (step 7 stamped, step 8 not), what the last step would have
	 *    done for the way back, since it will never run: each registration step 2 filed as registered already with
	 *    nothing sent is told, by the abandon's rules (`tell()`); one whose address another request holds at both
	 *    askings stops the way back there with its marker kept, so the next call tells it. Then the sitting's own freeze
	 *    is lifted (`frozen_as_began()`; `why` `back`); a freeze begun anew by hand is not the sitting's, is left as it
	 *    is, and a line says so. Made after the last step, nobody is told and nothing is lifted: that step did both.
	 * 5. **The sitting set aside** (`set_aside()`): with nothing left owed, its stamps, step 6's values and its markers
	 *    move to the list of earlier sittings in the write that takes the marker out, so no step reads stamped and the
	 *    switch runs again from its first step.
	 *
	 * **What it leaves to the students sync.** The way back writes no roster: every school's roster stays as step 4 and
	 * the views wrote it while the setting was on, its rows filed and linked by the enrollments' keys, not by Students
	 * ID, until the next students sync writes it again from Airtable. Until then a lookup or a status change by Students
	 * ID finds no row on a school's roster, and a parity compare shows every row on one side only. A finished way back
	 * leaves such rows when the setting goes off after step 4, or when the views wrote a roster on a change while the
	 * setting was on, so its last line, once nothing is left owed, says to run the students sync now. The finishing
	 * call of a way back cut short, or of a setting turned off outside the switch, says it too: a students sync run in
	 * between may have written the rosters again already, and the sentence then only repeats what that sync did.
	 *
	 * A way back killed after the setting, or stopped at step 4, leaves the marker and the stamps: the next call,
	 * finding the setting off and the marker there, writes the row unless one to Airtable is dated at or after the
	 * marker, puts the registrations back, tells and lifts what is left, and sets the sitting aside; its count of
	 * registrations includes those the call cut short put back that are still waiting. A kill between the freeze's
	 * option and its row loses the lift's row, as an abandon's does. A switch interrupted at its seventh step (steps
	 * stamped, the seventh not, the setting on) is refused with nothing written: putting the kept values back there would
	 * leave a resumed step with the setting on and the Airtable tools not retired.
	 *
	 * A setting turned off outside the switch once its seventh step turned it on (`turned_off_outside()`: the setting off,
	 * the seventh step stamped, no marker) is finished as a way back (`finish_outside()`): the kept stamps, what step 6
	 * kept put back, the marker, the row, then 3 to 5 as above. The setting is not written.
	 *
	 * The site's record stays as it is, unread, and nothing is copied back to Airtable. A Feedback form 3 send kept on
	 * an account (`WPCPM_Student_Graduation::META_SENT`) is left as it is: nothing reads it while the site reads
	 * Airtable's copies, and the daily run settles it if the record is turned on again.
	 *
	 * Under the lock the steps' row and the setting are read afresh from the options table (`read_afresh()`), not from
	 * the copy the request read them into before it: a way back another request ended between the first read and the
	 * lock is then seen ended, and answered as nothing owed. A read that failed is no "nothing owed": nothing is written,
	 * and the answer says so and to try again (`unread()`), in words true whatever the read would have found: the
	 * record on, turned off outside the switch, or a way back cut short.
	 *
	 * @param int $actor The account that turns it off; 0 for the system.
	 * @return array{kept: int, registrations: int, lines: string[], stopped: WP_Error|null, owed?: false}|WP_Error How
	 *         many accounts this way back keeps (stamped by this call or before it; for a way back cut short, the count
	 *         its marker holds); how many registrations this way back put back to waiting; the lines said after those
	 *         two counts (the registered already count and each one passed over, then the lift or the freeze left by
	 *         hand), empty unless the way back was made between steps 7 and 8; and, when the setting is off but the way
	 *         back is not finished, why (`wpcpm_people_switch_busy`, `wpcpm_people_history` for the lift's row in the way
	 *         back's words, `wpcpm_people_switch_running`): its marker stays and the next call finishes it. `owed` is
	 *         there, false, only when the call found under its lock that nothing was owed: another request's way back
	 *         had ended since the first read, so this call did nothing and claims nothing. Or why nothing was done or the
	 *         change was undone: `wpcpm_people_switch_running`, `wpcpm_people_switch_unfinished`,
	 *         `wpcpm_people_switch_setting` (the setting's write not kept, or, in `unread()`'s words, the steps' row or
	 *         the setting's not read under the lock), `wpcpm_people_history`.
	 */
	public static function off( $actor = 0 ) {
		$none = self::back_answer( 0, 0 );

		// Asked before the lock: with the setting off, no way back left halfway and none owed there is nothing to do or
		// to take.
		if ( ! WPCPM_People::on_site() && array() === self::back() && ! self::turned_off_outside() ) {
			return $none;
		}

		$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::running();
		}

		try {
			$actor = absint( $actor );

			// Read again under the lock, from the table itself: another way back may have ended between the first read
			// and the lock, and the request's copy still holds what it read before. Unread, a way back may be owed.
			if ( ! self::read_afresh() ) {
				return self::unread();
			}

			if ( ! WPCPM_People::on_site() ) {
				$back = self::back();

				if ( array() !== $back ) {
					return self::finish_back( $back, $actor, $token );
				}

				return self::turned_off_outside() ? self::finish_outside( $actor, $token ) : $none + array( 'owed' => false );
			}

			if ( self::interrupted() ) {
				return self::unfinished();
			}

			$kept = self::stamp_kept();

			self::mark_back( $actor, $kept );

			$undo = self::put_back_retired();

			WPCPM_Settings::patch( array( WPCPM_People::SETTING => false ) );

			// Read back: a write the database did not keep is no way back, so nothing after it is done or set aside.
			if ( WPCPM_People::on_site() ) {
				$undo();
				self::unmark_back();

				return new WP_Error( 'wpcpm_people_switch_setting', __( 'The setting could not be turned off, so the record stays on the site. Try again in a while.', 'wpcredits-program-manager' ) );
			}

			$row = self::back_row( $actor );

			if ( is_wp_error( $row ) ) {
				WPCPM_Settings::patch( array( WPCPM_People::SETTING => true ) );
				$undo();
				self::unmark_back();

				return $row;
			}

			return self::after_back( $actor, $token, $kept, 0 );
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * The sittings a completed way back set aside, oldest first, at most `EARLIER_MAX`: each `at` (when it was set
	 * aside), `by` (the account that finished the way back, 0 for the system), `back` (the way back's marker: `at`,
	 * when it began and turned the setting off; `by`, who began it; `kept`, how many accounts it kept) and `steps`
	 * (the stamps, step 6's `kept` values and any marker, as the steps' option held them). Kept for the history: the
	 * Advanced tab and `people_changes` read it; the switch, the abandon and the way back do not.
	 *
	 * @return array[]
	 */
	public static function earlier(): array {
		$all  = get_option( self::OPT_STEPS, array() );
		$list = is_array( $all ) && isset( $all['earlier'] ) && is_array( $all['earlier'] ) ? $all['earlier'] : array();

		return array_values( array_filter( $list, 'is_array' ) );
	}

	/**
	 * The accounts stamped as kept by the way back.
	 *
	 * @return int[] Account IDs, in ID order.
	 */
	public static function kept(): array {
		$ids = get_users(
			array(
				'meta_key' => self::META_KEPT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the few accounts the way back kept.
				'fields'   => 'ID',
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'number'   => -1,
			)
		);
		$out = array();

		foreach ( (array) $ids as $id ) {
			$id = class_exists( 'WPCPM_Roles' ) ? WPCPM_Roles::id_of( $id ) : ( is_object( $id ) && isset( $id->ID ) ? (int) $id->ID : (int) $id );

			if ( $id > 0 ) {
				$out[] = $id;
			}
		}

		sort( $out );

		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a way back was cut short after it turned the setting off, or stopped before its end: its marker is still
	 * there, and `off()`, called again with the setting off, finishes it (the row, the registrations, the stopped runs,
	 * between the switch's steps 7 and 8 the emails and the freeze, then the sitting set aside).
	 *
	 * @return bool
	 */
	public static function cut_short(): bool {
		return array() !== self::back();
	}

	/**
	 * Whether the setting was turned off outside the switch once its seventh step turned it on: the setting off, the
	 * seventh step stamped, and no way back's marker. Only the way back turns it off after that step, and a completed
	 * one sets the sitting aside, so this is a setting written off by other means, which left the Airtable tools
	 * retired and the registrations as the site made them. `off()` finishes it as a way back.
	 *
	 * @return bool
	 */
	public static function turned_off_outside(): bool {
		return ! WPCPM_People::on_site() && self::switched_at() > 0 && array() === self::back();
	}

	/**
	 * Take the stamp off every kept account, so the next sync treats each as any other.
	 *
	 * @return int[] The account IDs it cleared, in ID order.
	 */
	public static function clear_kept(): array {
		$ids = self::kept();

		foreach ( $ids as $id ) {
			delete_user_meta( $id, self::META_KEPT );
		}

		return $ids;
	}

	/**
	 * `wp wpcredits people_kept [--clear] [--yes]`: one account ID a line, and how many; with `--clear`, without
	 * `--yes` what it would do, with it the IDs it cleared and how many. IDs only: nothing else of an account.
	 *
	 * @param array $args       Positional arguments: none.
	 * @param array $assoc_args `clear` and `yes`.
	 */
	public static function kept_command( array $args, array $assoc_args ): void {
		unset( $args );

		if ( isset( $assoc_args['clear'] ) ) {
			if ( ! isset( $assoc_args['yes'] ) ) {
				WP_CLI::log( __( 'This clears the stamp of every kept account, so the next sync may take a role away. Run it again with --yes.', 'wpcredits-program-manager' ) );

				return;
			}

			$cleared = self::clear_kept();

			foreach ( $cleared as $id ) {
				WP_CLI::log( (string) $id );
			}

			/* translators: %d: how many accounts' stamps were cleared. */
			WP_CLI::log( sprintf( _n( 'Stamp cleared: %d.', 'Stamps cleared: %d.', count( $cleared ), 'wpcredits-program-manager' ), count( $cleared ) ) );

			return;
		}

		$kept = self::kept();

		foreach ( $kept as $id ) {
			WP_CLI::log( (string) $id );
		}

		if ( array() === $kept ) {
			WP_CLI::log( __( 'No account is kept.', 'wpcredits-program-manager' ) );

			return;
		}

		/* translators: %d: how many accounts are kept. */
		WP_CLI::log( sprintf( _n( 'Kept account: %d.', 'Kept accounts: %d.', count( $kept ), 'wpcredits-program-manager' ), count( $kept ) ) );
	}

	/**
	 * Move the students' and mentors' record to the site (design 8.4): the steps in order, from the first one not
	 * stamped, each stamped in `OPT_STEPS` only once its work ended, so a run killed at any point is run again and goes
	 * on where it stopped, and no stamped step runs twice.
	 *
	 * - **Under the switch's lock** (`LOCK`, 900 seconds, not waiting), held on before each step and again before each
	 *   stamp, and let go however the run ends. A run that finds it held does nothing; one that finds it taken over
	 *   (its time ran out while it worked) stamps nothing more, since another run is going on from its stamps.
	 * - **A refusal** ends the run at its step: the step is not stamped, nothing after it runs, and the answer's lines
	 *   end with its sentence and what to do next.
	 * - **The setting is written in step 7 alone**, after step 6's stamp; until then the site reads Airtable's copies.
	 * - **A dry run** takes no lock, runs no step and no fill, and stamps nothing: it prints every condition of the
	 *   guard, judged now, and how many accounts the rebuild would clear.
	 * - **An abandon that was begun and did not end** holds the switch and its dry run: both refuse before any step
	 *   and before any line, since an abandon stopped halfway has put back what step 6 retired or removed what step 2
	 *   made while the stamps still say both were done, and a seventh step run then would leave the site keeping the
	 *   record without them. The run asks again once it holds the lock.
	 * - **Counts only**: no stamp, no line and no history row holds a name, an address or a key.
	 *
	 * @param array $options `dry` (bool); `yes` (true once the Airtable steps of the day are done); `actor` (the account
	 *                       that runs it, 0 for the system); `client` (the Airtable client, for the comparing fill);
	 *                       `stop_after` (a step's number, 1 to 8, on a rehearsal copy only: the run stops at that
	 *                       step, whether it ran it or found it stamped before).
	 * @return array|WP_Error `steps` (step => `done`, `stamped before` or `refused`, for the steps this run reached),
	 *                        `refusal` (the step's `WP_Error`, or null), `lines` (what the command prints); or, before any
	 *                        step: `wpcpm_people_switch_rehearsal`, `wpcpm_people_switch_stop_after`,
	 *                        `wpcpm_people_switch_abandoning`, `wpcpm_people_switch_running`,
	 *                        `wpcpm_people_switch_setting` (the steps' row or the setting's not read under the lock),
	 *                        `wpcpm_people_switch_on`.
	 */
	public static function run( array $options = array() ) {
		$dry    = ! empty( $options['dry'] );
		$yes    = isset( $options['yes'] ) && true === $options['yes'];
		$actor  = isset( $options['actor'] ) ? absint( $options['actor'] ) : 0;
		$client = isset( $options['client'] ) ? $options['client'] : null;
		$say    = isset( $options['say'] ) && is_callable( $options['say'] ) ? $options['say'] : null;
		$stop   = 0;

		// Asked first: a rehearsal's "stopped at each step and resumed" is no way to run the move on the live site.
		if ( isset( $options['stop_after'] ) ) {
			if ( ! WPCPM_Institutions_Move::rehearsal() ) {
				return new WP_Error( 'wpcpm_people_switch_rehearsal', __( '--stop-after is for a rehearsal copy only, so nothing was run.', 'wpcredits-program-manager' ) );
			}

			$stop = self::step_number( $options['stop_after'] );

			if ( 0 === $stop ) {
				return new WP_Error( 'wpcpm_people_switch_stop_after', __( '--stop-after takes the number of a step, from 1 to 8, so nothing was run.', 'wpcredits-program-manager' ) );
			}
		}

		// Asked before the dry run and before anything is said: an abandon that was begun is finished first.
		$begun = self::abandon_begun();

		if ( null !== $begun ) {
			return $begun;
		}

		$lines = array();

		// Each line is kept for the answer and said the moment it is ready, so the person sees the run as it goes.
		$tell = static function ( $line ) use ( &$lines, $say ) {
			$lines[] = $line;

			if ( null !== $say ) {
				call_user_func( $say, $line );
			}
		};

		// The guard does not ask for the screenshots where none is fetched, and says nothing of it: this line does.
		if ( ! WPCPM_People_Files::may_fetch() ) {
			$tell( __( 'This is a rehearsal copy: no screenshot is fetched here, so the guard does not ask for them.', 'wpcredits-program-manager' ) );
		}

		if ( $dry ) {
			foreach ( self::dry_lines( $yes ) as $line ) {
				$tell( $line );
			}

			return array(
				'steps'   => array(),
				'refusal' => null,
				'lines'   => $lines,
			);
		}

		$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::running();
		}

		try {
			// The steps and the setting as the table holds them, not as the request read them before the lock: another
			// run, an abandon or a way back may have written either since. Unread, nothing is run.
			if ( ! self::read_afresh() ) {
				return self::unread();
			}

			// Asked once more under the lock, which an abandon takes too: one that began after the first asking has
			// written its marker by now, and none can begin while this run holds the lock.
			$begun = self::abandon_begun();

			if ( null !== $begun ) {
				return $begun;
			}

			$stored = self::stored();

			if ( count( array_intersect_key( $stored, self::STEPS ) ) === count( self::STEPS ) ) {
				return new WP_Error(
					'wpcpm_people_switch_on',
					sprintf(
						/* translators: %s: when the switch turned the setting on, as "Monday 28 December, 00:58 UTC", or "the switch". */
						__( 'The site already keeps the students\' and mentors\' record, since %s.', 'wpcredits-program-manager' ),
						self::since()
					)
				);
			}

			$steps   = array();
			$refusal = null;
			$words   = self::words();

			foreach ( self::STEPS as $step => $name ) {
				if ( isset( $stored[ $step ] ) ) {
					$steps[ $step ] = 'stamped before';
					/* translators: 1: the step's number, 2: what the step does, as "comparing with Airtable". */
					$tell( sprintf( __( 'Step %1$d, %2$s: stamped before.', 'wpcredits-program-manager' ), $step, $words[ $step ] ) );

					// A stop at a step stamped before stops the run there, as a stop after a step it ran does.
					if ( $step === $stop ) {
						break;
					}

					continue;
				}

				$done = self::hold( $token ) ? self::unchanged( $step, $stored ) : self::running();

				if ( null === $done ) {
					// Said before the two long steps, and kept out of the answer's lines: they say what is under way.
					$note = 1 === $step ? __( 'Comparing with Airtable. This can take several minutes, and nothing is written.', 'wpcredits-program-manager' ) : '';
					$note = 4 === $step ? __( 'Rebuilding the views. This can take about a minute.', 'wpcredits-program-manager' ) : $note;

					if ( '' !== $note && null !== $say ) {
						call_user_func( $say, $note );
					}

					$done = self::step( $step, $actor, $yes, $client, $token, $stored );
				}

				// The work is done; the stamp is written only while this run still holds the lock.
				if ( ! is_wp_error( $done ) && ! self::hold( $token ) ) {
					$done = self::running();
				}

				if ( is_wp_error( $done ) ) {
					$steps[ $step ] = 'refused';
					$refusal        = $done;
					// The refusal's sentence and what to do next are the caller's to print: the command makes them its error.
					$lines[] = $done->get_error_message();

					if ( ! in_array( $done->get_error_code(), array_merge( self::START_OVER, self::NAMES_ITS_COMMAND ), true ) ) {
						$lines[] = __( 'Nothing after this step was run. Run the command again to go on from here.', 'wpcredits-program-manager' );
					}

					break;
				}

				$stored[ $step ] = self::stamp( $step, $actor, $done['facts'] );
				$steps[ $step ]  = 'done';

				// The sitting is finished: the saved comparison goes once the days after it have passed.
				if ( 8 === $step && is_callable( array( 'WPCPM_People_Parity_Retention', 'book' ) ) ) {
					WPCPM_People_Parity_Retention::book();
				}
				/* translators: 1: the step's number, 2: what the step does, as "comparing with Airtable". */
				$tell( sprintf( __( 'Step %1$d, %2$s: done.', 'wpcredits-program-manager' ), $step, $words[ $step ] ) );

				foreach ( $done['lines'] as $line ) {
					$tell( $line );
				}

				if ( $step === $stop ) {
					break;
				}
			}

			return array(
				'steps'   => $steps,
				'refusal' => $refusal,
				'lines'   => $lines,
			);
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * Give the sitting up before its seventh step is stamped (design 8.4), and leave the site as it was before the
	 * first: under the switch's lock, in this order, each part safe to repeat, so a second call after one that was
	 * refused or killed finishes what is left and repeats nothing.
	 *
	 * 1. **Its marker**, `abandoning` (`at`, `by`, `frozen`: whether the record was frozen when it began, `back`: whether
	 *    it found the setting on), written into `OPT_STEPS` once and kept until the end: the two rows below are written
	 *    only when none is dated at or after it, and while it is there the switch and its dry run refuse (`run()`).
	 * 2. **The setting**, when the switch was killed inside its seventh step and left it on: turned off and read back,
	 *    then one history row on the program, the way back's own (`to` `airtable`), so the history says the record went
	 *    back; a refused row turns the setting on again and ends the abandon with nothing else touched. Step 7's marker
	 *    is taken out then, so a later turn on is a change of its own. Nothing of the way back's is owed here: the
	 *    sitting's freeze still holds (see the refusal below), so nothing was changed on the site while the setting
	 *    was on.
	 * 3. **What step 6 kept** put back, as the way back puts it back.
	 * 4. **Step 2's work**, and only this sitting's: each registration its facts list with an enrollment's key (step 2 not
	 *    stamped: the same reading of the record its stamp would hold) that is still written with that key has the
	 *    enrollment removed (`WPCPM_Enrollments::remove()`: the status of a removed record, nothing deleted) and then
	 *    goes back to waiting (`WPCPM_Student_Registration::back_to_waiting()`); one still waiting whose making was cut
	 *    short has the enrollment its try made removed. No other registration and no other enrollment is touched. A
	 *    removal the history refuses ends the abandon (`wpcpm_people_history`); one whose person is being changed
	 *    elsewhere is left as it is, the others are undone, the two counts of this call are said, and the abandon ends
	 *    there (`wpcpm_people_switch_busy`, in the abandon's own words).
	 * 5. **The freeze** lifted when one holds (`why` `abandon`); none holding is passed over, and only a lift that is
	 *    refused ends the abandon.
	 * 6. **The registered already emails**: each registration step 2 filed as registered already with nothing sent is
	 *    told now, through `WPCPM_Student_Registration_Process::announce_switched()`, since this sitting's last step
	 *    never runs and a later sitting lists only its own. That sender sends to one whose `mail` is empty alone and
	 *    notes what became of the send, so nobody is told twice. One whose address another request holds (`busy`: the
	 *    hourly run starts again the moment the freeze lifts) is asked once more after the pass; still held, the count
	 *    of this call is said and the abandon ends there with its steps kept (`wpcpm_people_switch_busy`), so the next
	 *    call tells it: deleted with the steps, nothing would ever tell that person. An error, or an email the mail layer
	 *    refused or its ceiling held, is named by the registration's post ID and the answer's code or word, and passed
	 *    over: the first cannot be asked again, and the other two leave their own trace on the registration. The line of
	 *    a registration deleted since step 2 listed it is said again by each call until the abandon ends, since nothing
	 *    is left to note that it was said.
	 * 7. **One history row** on the program, `people_moved` with `abandoned`, written last; refused, the steps stay
	 *    (`wpcpm_people_history`) and the next call writes it.
	 * 8. **The steps' option** deleted, but for the sittings an earlier way back set aside (`earlier()`). The stamps of
	 *    step 3 stay on their enrollments.
	 *
	 * **Refused while a way back is cut short** (its marker there, `wpcpm_people_back_unfinished`): that way back is
	 * finished first, through the setting's command or the Settings screen, since it may still owe its row, its
	 * registrations and its emails. After a completed way back the sitting is set aside, so there is no sitting to
	 * abandon unless the record was frozen again since.
	 *
	 * **Refused once the open site may have written.** When this call finds the setting on with steps 1 to 6 stamped,
	 * step 7 not, and the sitting's freeze no longer holding (`frozen_as_began()`), the site has been open while it
	 * kept the record: it may have made registrations into enrollments, an Administrator may have decided on one of
	 * step 2's, an account may have been given a record. An abandon would remove what was decided, leave the site's own
	 * enrollments with no row in Airtable ever to be made for them, and keep no account. So it refuses before it writes
	 * anything (`wpcpm_people_abandon_open`): the switch run again finishes step 7, and the way back then keeps and
	 * puts back all of it. A marker of an abandon found in that state is taken out first: an abandon that left the
	 * setting on has undone nothing, since putting the setting back is its first act, and a marker left in would hold
	 * the switch too, so that no command led out. With a step from 1 to 6 missing the switch could not finish, and the
	 * abandon stays the way out; a call that finds the setting off (its own earlier call turned it off) finishes.
	 *
	 * What it leaves as it is:
	 * - A kill between the freeze's option and its row loses the lift's row: the next call finds nothing frozen, writes
	 *   no lift row, and its last line still says the freeze is lifted, which is true. The abandon's own row is written
	 *   all the same.
	 * - Steps 4 and 5 are not undone: after an abandon made after step 4, every school's roster stays as step 4 wrote it
	 *   until the next students sync, a row of an enrollment the abandon removed among them, and the keys step 4 cleared
	 *   stay cleared. Its rows are filed and linked by the enrollments' keys, not by Students ID, so until that sync a
	 *   lookup or a status change by Students ID finds no row on a school's roster, and a parity compare shows every row
	 *   on one side only. So the abandon's last line says to run the students sync now when step 4 is stamped or its
	 *   marker `rebuilding` is there: a step 4 killed partway, or whose lock another process took over while it still
	 *   wrote, ends unstamped with the schools it wrote filed the same way. A step 4 refused before its first roster
	 *   leaves the marker too, and the sentence then asks for a sync that changes nothing.
	 * - Between a switch killed inside step 7 and its abandon every writer of the record asks the freeze. The Track
	 *   Builder does not: a track published in that window was published with no Airtable column.
	 * - An enrollment a killed step 2 left half made, whose registration the hourly run then wrote to Airtable the old
	 *   way after the freeze was lifted by hand, is named by nothing any more and is not removed here. That is to be
	 *   closed where the hourly run writes the registration, which is where its try can still be read.
	 *
	 * Counts and post IDs only: no line and no row holds a name, an address or a key.
	 *
	 * **A dry run** (`dry`) takes no lock and writes nothing, not even the marker: it reads what this call would find
	 * and says it (`abandon_dry()`).
	 *
	 * @param array $options `actor` (the account that abandons, 0 for the system); `say` (a callable handed each line
	 *                       the moment it is ready); `dry` (true to say what an abandon would do, writing nothing).
	 * @return array|WP_Error `abandoned` (false when there was no sitting, and for a dry run), `removed`, `waiting`,
	 *                        `sent` (counts; a dry run's are what it would do), `passed` (post ID => the sender's answer,
	 *                        for those named and passed over), `lifted` (whether the record was frozen when the abandon
	 *                        began) and `lines` (what the command prints); or why it stopped:
	 *                        `wpcpm_people_switch_running`, `wpcpm_people_back_unfinished`, `wpcpm_people_abandon_late`,
	 *                        `wpcpm_people_abandon_open`, `wpcpm_people_switch_setting`, `wpcpm_people_history`,
	 *                        `wpcpm_people_switch_busy`; a dry run's refusal is the one the abandon would give, its
	 *                        sentence between "Dry run:" and "Nothing was written."
	 */
	public static function abandon( array $options = array() ) {
		$actor = isset( $options['actor'] ) ? absint( $options['actor'] ) : 0;
		$say   = isset( $options['say'] ) && is_callable( $options['say'] ) ? $options['say'] : null;
		$lines = array();

		if ( ! empty( $options['dry'] ) ) {
			return self::abandon_dry( $say );
		}

		$tell = static function ( $line ) use ( &$lines, $say ) {
			$lines[] = $line;

			if ( null !== $say ) {
				call_user_func( $say, $line );
			}
		};

		$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return self::running();
		}

		try {
			// The steps and the setting as the table holds them, not as the request read them before the lock: another
			// abandon, the switch or a way back may have written either since. Unread, nothing is undone.
			if ( ! self::read_afresh() ) {
				return self::unread();
			}

			$stored = self::stored();
			$on     = WPCPM_People::on_site();
			$steps  = get_option( self::OPT_STEPS, array() );

			// Step 4 stamped, or begun: its marker is written before the first roster, so a step 4 cut short is seen.
			$rebuilt = isset( $stored[4] ) || ( is_array( $steps ) && isset( $steps['rebuilding'] ) );

			// A way back cut short owes its row, its registrations and perhaps its emails: it is finished first.
			if ( array() !== self::back() ) {
				return self::back_unfinished();
			}

			// The site keeps the record and the way back is the way out: step 7 is stamped, or the setting is on with
			// nothing of a switch left halfway.
			if ( isset( $stored[7] ) || ( $on && ! self::interrupted() ) ) {
				return self::late();
			}

			// The site was open while it kept the record, and the switch can still finish: finishing it and taking the
			// way back loses nothing, an abandon would. A marker found here is of an abandon that undid nothing.
			if ( $on && self::open_since( $stored ) ) {
				self::unmark_abandoning();

				return self::open_refusal();
			}

			$frozen = WPCPM_People_Freeze::holds();
			$mark   = self::abandoning();
			$began  = array() === $mark;

			if ( $began && ! $on && ! $frozen && array() === $stored ) {
				$tell( __( 'There is no sitting to abandon. Nothing was changed.', 'wpcredits-program-manager' ) );

				return array(
					'abandoned' => false,
					'removed'   => 0,
					'waiting'   => 0,
					'sent'      => 0,
					'passed'    => array(),
					'lifted'    => false,
					'lines'     => $lines,
				);
			}

			// Written before anything is undone. `back` says a row of the setting put back is owed: the setting cannot
			// come on after this, since the switch waits for an abandon that was begun.
			if ( $began ) {
				$mark = array(
					'at'     => time(),
					'by'     => $actor,
					'frozen' => $frozen,
					'back'   => $on,
				);

				self::mark_abandoning( $mark );
			}

			$back = self::setting_back( $mark, $on, $began, $actor );

			if ( is_wp_error( $back ) ) {
				return $back;
			}

			self::put_back_retired();

			$already = array();
			$removed = 0;
			$waiting = 0;
			$busy    = 0;

			foreach ( self::of_sitting( $stored ) as $post_id => $said ) {
				if ( WPCPM_Student_Registration::STATE_ALREADY === $said ) {
					$already[] = (int) $post_id;
					continue;
				}

				$undone = self::unmade( (int) $post_id, (string) $said, $actor );

				if ( is_wp_error( $undone ) ) {
					return $undone;
				}

				$removed += $undone['removed'];
				$waiting += $undone['waiting'];
				$busy    += $undone['busy'];

				if ( ! self::hold( $token ) ) {
					return self::running();
				}
			}

			// What this call did is said before a busy stop too: the next call counts only its own work.
			/* translators: %d: how many enrollments the abandon removed. */
			$tell( sprintf( _n( 'Enrollment removed: %d.', 'Enrollments removed: %d.', $removed, 'wpcredits-program-manager' ), $removed ) );
			/* translators: %d: how many registrations the abandon put back to waiting. */
			$tell( sprintf( _n( 'Registration back to waiting: %d.', 'Registrations back to waiting: %d.', $waiting, 'wpcredits-program-manager' ), $waiting ) );

			if ( $busy > 0 ) {
				return self::abandon_busy( $busy );
			}

			$lifted = WPCPM_People_Freeze::off( $actor, 'abandon' );

			if ( is_wp_error( $lifted ) ) {
				return $lifted;
			}

			$told = self::tell( $already, $token );

			if ( is_wp_error( $told ) ) {
				return $told;
			}

			$sent   = $told['sent'];
			$passed = $told['passed'];
			$held   = $told['held'];

			foreach ( self::told_lines( $told ) as $line ) {
				$tell( $line );
			}

			// Still held after the second asking: the steps stay, so the next call tells them. The freeze is lifted by
			// now, and the abandon's own row is not written yet.
			if ( array() !== $held ) {
				return self::abandon_busy( count( $held ) );
			}

			if ( ! self::moved_since( (int) $mark['at'], 'abandoned' ) ) {
				$row = WPCPM_Institution_Audit::record_program(
					array(
						'kind'     => WPCPM_Institution_Audit::KIND_PEOPLE_MOVED,
						'ground'   => $actor > 0 ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM,
						'evidence' => WPCPM_Institution_Audit::EVIDENCE_LIVE,
						'actor'    => $actor,
						'data'     => array( 'abandoned' => true ),
						'message'  => __( 'The move was abandoned.', 'wpcredits-program-manager' ),
					)
				);

				if ( is_wp_error( $row ) ) {
					return new WP_Error( 'wpcpm_people_history', __( 'The change could not be written to the history, so it was not made. Try again in a while.', 'wpcredits-program-manager' ) );
				}
			}

			self::forget_sitting();

			$last = empty( $mark['frozen'] ) ? __( 'The sitting was abandoned.', 'wpcredits-program-manager' ) : __( 'The sitting was abandoned and the freeze is lifted.', 'wpcredits-program-manager' );

			// Step 4 filed schools' rosters by the enrollments' keys, and only the students sync files them by Students
			// ID again.
			if ( $rebuilt ) {
				$last .= ' ' . self::sync_sentence();
			}

			$tell( $last );

			return array(
				'abandoned' => true,
				'removed'   => $removed,
				'waiting'   => $waiting,
				'sent'      => $sent,
				'passed'    => $passed,
				'lifted'    => ! empty( $mark['frozen'] ),
				'lines'     => $lines,
			);
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * The stored stamps by step, and `kept`, the values step 6 changed as they were before it.
	 *
	 * @return array Step => array( 'at' => int, 'by' => int, 'facts' => array ), for each step stamped; and `kept`.
	 */
	public static function steps(): array {
		$all = get_option( self::OPT_STEPS, array() );
		$out = self::stored();

		if ( is_array( $all ) && isset( $all['kept'] ) && is_array( $all['kept'] ) ) {
			$out['kept'] = $all['kept'];
		}

		return $out;
	}

	/**
	 * What is wrong with the options given to `wp wpcredits people_switch`, said before anything else is done (the
	 * wrapper asks it before it builds the Airtable client): a word, or an option the command does not take.
	 *
	 * @param array $args       Positional arguments: none is taken.
	 * @param array $assoc_args The options.
	 * @return string The sentence, or '' when every option is one the command takes.
	 */
	public static function options_refusal( array $args, array $assoc_args ): string {
		$unknown = array_merge(
			array_map( 'strval', array_values( $args ) ),
			array_map(
				static function ( $name ) {
					return '--' . $name;
				},
				array_diff( array_map( 'strval', array_keys( $assoc_args ) ), array( 'dry-run', 'abandon', 'yes', 'stop-after' ) )
			)
		);

		if ( array() === $unknown ) {
			return '';
		}

		return sprintf(
			/* translators: %s: what was given that the command does not take, as "--force". */
			__( 'The switch does not take %s. Its options are --dry-run, --yes, --abandon and --stop-after=<step>. Nothing was run.', 'wpcredits-program-manager' ),
			implode( ', ', $unknown )
		);
	}

	/**
	 * `wp wpcredits people_switch`: the Airtable steps of the day first, then the run, each line printed the moment it
	 * is ready, and a refusal as the command's error, followed by what to do next when running again helps. With
	 * `--abandon` it abandons the sitting instead, and with `--abandon --dry-run` it says what an abandon would do and
	 * writes nothing: no Airtable step is printed, each of its lines is printed as it is ready, and a refusal is the
	 * command's error. While an abandon that was begun is not finished, the
	 * switch and its dry run print that refusal alone. Where Airtable is not connected, the command's wrapper says so
	 * before this is reached, so there the switch never says that an abandon was begun; `--abandon` needs no client and
	 * runs all the same.
	 *
	 * @param array               $args       Positional arguments: none is taken.
	 * @param array               $assoc_args `dry-run`, `abandon`, `yes`, `stop-after`.
	 * @param WPCPM_Airtable|null $client     The Airtable client; null for a dry run.
	 */
	public static function command( array $args, array $assoc_args, $client = null ): void {
		$refused = self::options_refusal( $args, $assoc_args );

		if ( '' !== $refused ) {
			WP_CLI::error( $refused );
		}

		// The abandon, or with --dry-run what it would do: a dry run writes nothing, whatever is asked beside it.
		if ( isset( $assoc_args['abandon'] ) ) {
			$abandoned = self::abandon(
				array(
					'actor' => get_current_user_id(),
					'dry'   => isset( $assoc_args['dry-run'] ),
					'say'   => static function ( $line ) {
						WP_CLI::log( $line );
					},
				)
			);

			if ( is_wp_error( $abandoned ) ) {
				WP_CLI::error( $abandoned->get_error_message() );
			}

			return;
		}

		// Asked here as `run()` asks it, before the Airtable steps are printed, so nothing stands above the refusal.
		$begun = self::abandon_begun();

		if ( null !== $begun ) {
			WP_CLI::error( $begun->get_error_message() );
		}

		foreach ( WPCPM_People_Guard::airtable_steps() as $line ) {
			WP_CLI::log( $line );
		}

		$options = array(
			'dry'    => isset( $assoc_args['dry-run'] ),
			'yes'    => isset( $assoc_args['yes'] ),
			'actor'  => get_current_user_id(),
			'client' => $client,
			'say'    => static function ( $line ) {
				WP_CLI::log( $line );
			},
		);

		if ( isset( $assoc_args['stop-after'] ) ) {
			$options['stop_after'] = $assoc_args['stop-after'];
		}

		$answer = self::run( $options );

		if ( is_wp_error( $answer ) ) {
			WP_CLI::error( $answer->get_error_message() );
		}

		// Every line but the refusal's was printed as it came. The refusal's sentence is the error, and what to do next,
		// when running again is what to do, follows it on the last line.
		if ( $answer['refusal'] instanceof WP_Error ) {
			$tail = array( $answer['refusal']->get_error_message() );

			if ( ! in_array( $answer['refusal']->get_error_code(), array_merge( self::START_OVER, self::NAMES_ITS_COMMAND ), true ) ) {
				$tail[] = __( 'Nothing after this step was run. Run the command again to go on from here.', 'wpcredits-program-manager' );
			}

			WP_CLI::error( implode( "\n", $tail ) );
		}
	}

	/**
	 * The time the switch turned the setting on: its seventh step's stamp.
	 *
	 * @return int A Unix time; 0 while the seventh step is not stamped.
	 */
	public static function switched_at(): int {
		$steps = get_option( self::OPT_STEPS, array() );

		return is_array( $steps ) && isset( $steps[7] ) && is_array( $steps[7] ) && isset( $steps[7]['at'] ) ? max( 0, (int) $steps[7]['at'] ) : 0;
	}

	/**
	 * A step's number from `--stop-after`: a whole number from 1 to 8, as an integer or its digits.
	 *
	 * @param mixed $value What was given.
	 * @return int The step, or 0 for a value that is no step.
	 */
	private static function step_number( $value ): int {
		if ( is_int( $value ) ) {
			$step = $value;
		} elseif ( is_string( $value ) && ctype_digit( $value ) && (string) (int) $value === $value ) {
			$step = (int) $value;
		} else {
			return 0;
		}

		return isset( self::STEPS[ $step ] ) ? $step : 0;
	}

	/**
	 * The dry run's lines: one for each condition of the guard, in the order it asks them, judged now with no comparing
	 * fill (the report's line, once the comparison was deleted after the switch, says when); then how many accounts the
	 * rebuild would clear, unless the views refuse to say.
	 *
	 * @param bool $yes Whether `--yes` was given.
	 * @return string[]
	 */
	private static function dry_lines( $yes ): array {
		$all   = WPCPM_People_Guard::all( WPCPM_People_Guard::facts( array( 'yes' => $yes ) ) );
		$half  = isset( $all['compared'] ) && false === $all['compared'];
		$lines = array();

		// The conditions' own list, never the answer's keys: the answer may hold `compared` and `rehearsal` after them.
		foreach ( WPCPM_People_Guard::CONDITIONS as $index => $condition ) {
			$said = isset( $all[ $condition ] ) ? $all[ $condition ] : null;
			$line = true === $said
				/* translators: %d: the condition's number, 1 to 12. */
				? sprintf( __( '%d. Met.', 'wpcredits-program-manager' ), $index + 1 )
				/* translators: 1: the condition's number, 1 to 12, 2: why it refuses. */
				: sprintf( __( '%1$d. %2$s', 'wpcredits-program-manager' ), $index + 1, is_wp_error( $said ) ? $said->get_error_message() : '' );

			if ( 'changed' === $condition && $half ) {
				$line .= __( ' The comparing fill runs only in the real run, at its first step.', 'wpcredits-program-manager' );
			}

			// Once the comparison was deleted after the switch, no fill is owed: the line says when it was deleted.
			if ( 'blocking' === $condition && true !== $said && is_callable( array( 'WPCPM_People_Parity_Retention', 'sentence' ) ) && '' !== WPCPM_People_Parity_Retention::sentence() ) {
				/* translators: 1: the condition's number, 1 to 12, 2: when the saved comparison was deleted, in one sentence. */
				$line = sprintf( __( '%1$d. %2$s', 'wpcredits-program-manager' ), $index + 1, WPCPM_People_Parity_Retention::sentence() );
			}

			$lines[] = $line;
		}

		$clear = WPCPM_People_Views::to_clear( WPCPM_People_Views::FOR_SWITCH );

		if ( ! is_wp_error( $clear ) ) {
			$lines[] = sprintf(
				/* translators: %d: how many accounts' keys the switch would clear. */
				_n( 'The switch would clear the keys of %d account that holds no record.', 'The switch would clear the keys of %d accounts that hold no record.', (int) $clear, 'wpcredits-program-manager' ),
				(int) $clear
			);
		}

		return $lines;
	}

	/**
	 * Run one step's work. A missing dependency refuses without stamping the step or running anything after it.
	 *
	 * @param int                 $step   The step.
	 * @param int                 $actor  The account that runs the switch, 0 for the system.
	 * @param bool                $yes    Whether the Airtable steps of the day are confirmed.
	 * @param WPCPM_Airtable|null $client The client, for the comparing fill.
	 * @param string              $token  The switch's lock, by reference: held on through step 2's compare and step 8's sends.
	 * @param array               $stored The steps stamped so far.
	 * @return array|WP_Error `facts` (counts only, for the stamp) and `lines` (printed after the step's line); or the
	 *                        step's refusal.
	 */
	private static function step( $step, $actor, $yes, $client, &$token, array $stored ) {
		switch ( $step ) {
			case 1:
				return self::compare( $yes, $client, $token );

			case 2:
				return self::arrivals( $token, isset( $stored[1]['facts']['since'] ) ? (int) $stored[1]['facts']['since'] : 0 );

			case 3:
				return self::stamps();

			case 4:
				return self::views();

			case 5:
				return self::account_keys();

			case 6:
				return self::retire();

			case 7:
				return self::setting( $actor, $yes, isset( $stored[1]['facts'] ) && is_array( $stored[1]['facts'] ) ? $stored[1]['facts'] : array() );

			case 8:
				return self::open( $actor, $stored, $token );
		}

		return self::not_built();
	}

	/**
	 * A step whose sender is not callable: it refuses, and nothing after it runs.
	 *
	 * @return WP_Error
	 */
	private static function not_built(): WP_Error {
		return new WP_Error( 'wpcpm_people_switch_step', __( 'This step of the switch is not built yet, so the switch stopped here.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Mark the emails of before the move without sending anything.
	 *
	 * Only a completed pass is stamped. A resume after a stop counts only the emails that its own call marked,
	 * not those an earlier call marked before it stopped. Failed enrollment keys never appear in a line or stamp.
	 *
	 * @return array|WP_Error Counts and the doubtful welcomes' line, or the step's refusal.
	 */
	private static function stamps() {
		if ( ! is_callable( array( 'WPCPM_Enrollment_Emails', 'stamp_before' ) ) ) {
			return self::not_built();
		}

		$answer = WPCPM_Enrollment_Emails::stamp_before();

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$failed = count( $answer['failed'] );

		if ( $failed > 0 ) {
			return new WP_Error(
				'wpcpm_people_switch_stamps',
				sprintf(
					/* translators: %d: the number of enrollments that could not be marked. */
					_n( '%d enrollment could not be marked: somebody else was changing that student\'s record at that moment.', '%d enrollments could not be marked: somebody else was changing those students\' records at that moment.', $failed, 'wpcredits-program-manager' ),
					$failed
				)
			);
		}

		$owed  = (int) $answer['owed'];
		$lines = array();

		if ( $owed > 0 ) {
			$lines[] = sprintf(
				/* translators: %d: the number of students enrolled with no mentor before the move. */
				_n( '%d student enrolled with no mentor may be owed a welcome; the Watch card lists each once the site keeps the record.', '%d students enrolled with no mentor may be owed a welcome; the Watch card lists each once the site keeps the record.', $owed, 'wpcredits-program-manager' ),
				$owed
			);
		}

		return array(
			'facts' => array(
				'stamped' => $answer['stamped'],
				'owed'    => $owed,
			),
			'lines' => $lines,
		);
	}

	/**
	 * Tell the registrations of the freeze, then lift it, with counts only in the step's stamp.
	 *
	 * Before any send, a stopped request leaves everything for the next run. Each accepted email is marked by its
	 * sender: a resume after every email but before the lift sends nothing again, lifts the freeze and stamps the
	 * step. After the lift but before the stamp, a resume sends nothing and off() finds nothing frozen, writes no
	 * second row and lets the step be stamped. Counts describe only the pass that finished.
	 *
	 * A stop between the mailer's acceptance and its mark (registered()'s stamp or announce()'s merge_outcome())
	 * sends that one email a second time on a resume. Stamps follow acceptance, so this one-request window cannot
	 * close here. A stop inside step 2 between a registration's outcome and state leaves that step unstamped:
	 * to_enrollment() recovers its own enrollment by its kept key, and this step reads the completed step's facts.
	 *
	 * The setting off sends nothing and lifts nothing, and a way back cut short refuses too: each answers with the
	 * way back's own command. The freeze itself is not a precondition: it may have been lifted by hand after a stop.
	 * A refused notice or a busy address leaves the step unstamped and the freeze held (or, lifted by hand, still
	 * lifted) while every other email in the pass is tried. A refused pass reports only its refusal; the counts are
	 * those of the pass that finished, and Students > Registrations marks each email that was not sent.
	 *
	 * The switch's lock is held on after every email and before the lift: another run that has taken it over stops
	 * this one before its next send, with the freeze held and the step unstamped.
	 *
	 * @param int    $actor  The account that runs the switch, 0 for the system.
	 * @param array  $stored The steps stamped so far.
	 * @param string $token  The switch's lock, by reference: held on through the pass.
	 * @return array|WP_Error Counts and the unsent students' line, or the step's refusal.
	 */
	private static function open( $actor, array $stored, &$token ) {
		if ( ! WPCPM_People::on_site() ) {
			return new WP_Error( 'wpcpm_people_switch_back', __( 'The record went back to Airtable after the setting was turned on, so this step sends nothing and lifts nothing. Finish the way back with wp wpcredits setting set people_on_site off: it tells these students and lifts the freeze.', 'wpcredits-program-manager' ) );
		}

		if ( array() !== self::back() ) {
			return new WP_Error( 'wpcpm_people_switch_back', __( 'A way back was cut short and is not finished. Finish it with wp wpcredits setting set people_on_site off.', 'wpcredits-program-manager' ) );
		}

		if ( ! is_callable( array( 'WPCPM_Enrollment_Emails', 'registered' ) ) || ! is_callable( array( 'WPCPM_Student_Registration_Process', 'announce_switched' ) ) ) {
			return self::not_built();
		}

		$registrations = isset( $stored[2]['facts']['registrations'] ) && is_array( $stored[2]['facts']['registrations'] ) ? $stored[2]['facts']['registrations'] : array();
		$counts        = array(
			'notices'  => 0,
			'received' => 0,
			'already'  => 0,
			'not_sent' => 0,
		);
		$refused       = 0;
		$why           = '';

		foreach ( $registrations as $post_id => $fact ) {
			$key        = is_scalar( $fact ) ? trim( (string) $fact ) : '';
			$enrollment = WPCPM_People_Keys::is_enrollment_key( $key );

			if ( ! $enrollment && 'already' !== $fact ) {
				continue;
			}

			if ( $enrollment ) {
				$notice = WPCPM_Enrollment_Emails::registered( $key );

				if ( is_wp_error( $notice ) ) {
					++$refused;
					$why = '' === $why ? $notice->get_error_message() : $why;
				} elseif ( true === $notice ) {
					++$counts['notices'];
				}

				if ( ! self::hold( $token ) ) {
					return self::running();
				}
			}

			$answer = WPCPM_Student_Registration_Process::announce_switched( $post_id );

			if ( 'busy' === $answer ) {
				++$refused;
			} elseif ( 'sent' === $answer ) {
				++$counts[ $enrollment ? 'received' : 'already' ];
			} elseif ( 'ceiling' === $answer || 'failed' === $answer ) {
				++$counts['not_sent'];
			}

			if ( ! self::hold( $token ) ) {
				return self::running();
			}
		}

		if ( $refused > 0 ) {
			$message = WPCPM_People_Freeze::holds()
				? sprintf(
					/* translators: %d: the number of registration emails that could not be sent. */
					_n( '%d email of the registrations of the freeze could not be sent, so the freeze is still on.', '%d emails of the registrations of the freeze could not be sent, so the freeze is still on.', $refused, 'wpcredits-program-manager' ),
					$refused
				)
				: sprintf(
					/* translators: %d: the number of registration emails that could not be sent. */
					_n( '%d email of the registrations of the freeze could not be sent.', '%d emails of the registrations of the freeze could not be sent.', $refused, 'wpcredits-program-manager' ),
					$refused
				);

			return new WP_Error( 'wpcpm_people_switch_notices', '' === $why ? $message : $message . ' ' . $why );
		}

		if ( ! self::hold( $token ) ) {
			return self::running();
		}

		$lifted = WPCPM_People_Freeze::off( $actor, 'switch' );

		if ( is_wp_error( $lifted ) ) {
			return $lifted;
		}

		$lines = array();

		if ( $counts['not_sent'] > 0 ) {
			$lines[] = sprintf(
				/* translators: %d: the number of students whose registration email was not sent. */
				_n( '%d student\'s registration email was not sent; Students > Registrations marks it.', '%d students\' registration emails were not sent; Students > Registrations marks each.', $counts['not_sent'], 'wpcredits-program-manager' ),
				$counts['not_sent']
			);
		}

		return array(
			'facts' => $counts,
			'lines' => $lines,
		);
	}

	/**
	 * Step 2: each registration that arrived during the freeze made an enrollment waiting for a decision, once.
	 *
	 * - **Taken:** every registration at waiting, oldest first, but one held for an Administrator, which the hourly
	 *   run passes over too. Each goes through `WPCPM_Student_Registration_Process::to_enrollment()` with `notify`
	 *   false: it needs the freeze, takes the address's lock itself, sends nothing and leaves the registration's
	 *   `mail` empty, so the last step knows whom it owes an email. A registration already written with its
	 *   enrollment answers `already` and is not made again, and one whose request died after the insert takes its
	 *   own enrollment back by the key it kept, so a resumed step makes nobody twice.
	 * - **Busy:** one whose address another request held is asked once more after the pass; still held, the step
	 *   refuses and is not stamped, and running the command again goes on from the record.
	 * - **The freeze lifted** while the step works ends it as a resume that finds it lifted ends it.
	 * - **The facts** are read from the record after the pass, not kept by the loop, so a resumed step lists every
	 *   registration of the freeze: post ID => the enrollment's key, `already`, or `waiting` (the key not made, or the
	 *   insert refused: the hourly run makes it once the site keeps the record). No name and no address.
	 *
	 * @param string $token The switch's lock, by reference: held on after each registration.
	 * @param int    $since When this freeze began, as step 1 kept it.
	 * @return array|WP_Error
	 */
	private static function arrivals( &$token, $since ) {
		if ( ! is_callable( array( 'WPCPM_Student_Registration_Process', 'to_enrollment' ) ) ) {
			return self::not_built();
		}

		$busy = array();

		foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING ), 0, 'ASC', WPCPM_Student_Registration_Process::SIGNAL_HELD ) as $post ) {
			$answer = self::made( (int) $post->ID );

			if ( is_wp_error( $answer ) ) {
				return $answer;
			}

			if ( 'busy' === $answer ) {
				$busy[] = (int) $post->ID;
			}

			if ( ! self::hold( $token ) ) {
				return self::running();
			}
		}

		$still = 0;

		foreach ( $busy as $post_id ) {
			$answer = self::made( $post_id );

			if ( is_wp_error( $answer ) ) {
				return $answer;
			}

			if ( 'busy' === $answer ) {
				++$still;
			}
		}

		if ( $still > 0 ) {
			return self::busy( $still );
		}

		return array(
			'facts' => array( 'registrations' => self::arrived( $since ) ),
			'lines' => array(),
		);
	}

	/**
	 * The refusal of step 2 while a registration is being changed by another request.
	 *
	 * @param int $count How many.
	 * @return WP_Error
	 */
	private static function busy( $count ): WP_Error {
		return new WP_Error(
			'wpcpm_people_switch_busy',
			sprintf(
				/* translators: %d: how many registrations another request was changing. */
				_n( '%d registration was being changed elsewhere at that moment, so this step is not finished. A change that was cut short holds its place for five minutes at most.', '%d registrations were being changed elsewhere at that moment, so this step is not finished. A change that was cut short holds its place for five minutes at most.', $count, 'wpcredits-program-manager' ),
				$count
			)
		);
	}

	/**
	 * The refusal of an abandon that stops while a registration, its student or its address is being changed by another
	 * request: at the removals, or at the emails. It says what to run, where step 2's own sentence names a step.
	 *
	 * @param int $count How many.
	 * @return WP_Error
	 */
	private static function abandon_busy( $count ): WP_Error {
		return new WP_Error(
			'wpcpm_people_switch_busy',
			sprintf(
				/* translators: %d: how many registrations another request was changing. */
				_n( '%d registration was being changed elsewhere at that moment, so the abandon is not finished. A change that was cut short holds its place for five minutes at most. Run the command again with --abandon to finish it.', '%d registrations were being changed elsewhere at that moment, so the abandon is not finished. A change that was cut short holds its place for five minutes at most. Run the command again with --abandon to finish it.', $count, 'wpcredits-program-manager' ),
				$count
			)
		);
	}

	/**
	 * The abandon's refusal once the site keeps the record: the way back is the way out.
	 *
	 * @return WP_Error
	 */
	private static function late(): WP_Error {
		return new WP_Error( 'wpcpm_people_abandon_late', __( 'The site keeps the record now. To go back, untick the setting: see the way back.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The abandon's refusal once the open site may have written.
	 *
	 * @return WP_Error
	 */
	private static function open_refusal(): WP_Error {
		return new WP_Error( 'wpcpm_people_abandon_open', __( 'The site keeps the record and the freeze was lifted, so the record may have changed since. This sitting can no longer be abandoned. Run the switch again to finish it. Then, to go back, untick the setting: see the way back.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The abandon's refusal while a way back is cut short.
	 *
	 * @return WP_Error
	 */
	private static function back_unfinished(): WP_Error {
		return new WP_Error( 'wpcpm_people_back_unfinished', __( 'A way back was cut short and is not finished. Finish it with wp wpcredits setting set people_on_site off, then run this again.', 'wpcredits-program-manager' ) );
	}

	/**
	 * What `abandon()` would do, said and written nowhere: no lock taken, no marker, no change. It reads what the
	 * abandon would read, in the order it reads it: the switch's lock held elsewhere (a lock whose time has not run out),
	 * a way back cut short, a sitting too late or open, no sitting; then whether the setting would be turned back off,
	 * the abandon's three counts of what its sitting's registrations hold now, and whether the freeze would be lifted.
	 * Each line begins "Dry run:", the last ends "Nothing was written."; a refusal is the abandon's own sentence between
	 * the two.
	 *
	 * It cannot know what only the abandon's own run meets: an address or a student held at that moment, a mail layer
	 * that refuses, a history that refuses a row. Those are said by the abandon itself.
	 *
	 * @param callable|null $say Handed each line the moment it is ready.
	 * @return array|WP_Error `abandon()`'s answer, `abandoned` false, the counts what it would do; or the refusal.
	 */
	private static function abandon_dry( $say ) {
		$lines = array();
		$tell  = static function ( $line ) use ( &$lines, $say ) {
			$lines[] = $line;

			if ( null !== $say ) {
				call_user_func( $say, $line );
			}
		};

		$refused = static function ( WP_Error $error ) {
			return new WP_Error(
				$error->get_error_code(),
				/* translators: %s: the sentence the abandon would refuse with. */
				sprintf( __( 'Dry run: %s Nothing was written.', 'wpcredits-program-manager' ), $error->get_error_message() )
			);
		};

		if ( (int) WPCPM_Lock::until( self::LOCK ) > time() ) {
			return $refused( self::running() );
		}

		$stored = self::stored();
		$on     = WPCPM_People::on_site();

		if ( array() !== self::back() ) {
			return $refused( self::back_unfinished() );
		}

		if ( isset( $stored[7] ) || ( $on && ! self::interrupted() ) ) {
			return $refused( self::late() );
		}

		if ( $on && self::open_since( $stored ) ) {
			return $refused( self::open_refusal() );
		}

		$mark   = self::abandoning();
		$frozen = array() === $mark ? WPCPM_People_Freeze::holds() : ! empty( $mark['frozen'] );
		$out    = array(
			'abandoned' => false,
			'removed'   => 0,
			'waiting'   => 0,
			'sent'      => 0,
			'passed'    => array(),
			'lifted'    => false,
			'lines'     => array(),
		);

		if ( array() === $mark && ! $on && ! WPCPM_People_Freeze::holds() && array() === $stored ) {
			$tell( __( 'Dry run: there is no sitting to abandon. Nothing was written.', 'wpcredits-program-manager' ) );
			$out['lines'] = $lines;

			return $out;
		}

		if ( $on ) {
			$tell( __( 'Dry run: the setting would be turned back off.', 'wpcredits-program-manager' ) );
		}

		foreach ( self::of_sitting( $stored ) as $post_id => $said ) {
			foreach ( self::would_undo( (int) $post_id, (string) $said ) as $count => $more ) {
				$out[ $count ] += $more;
			}
		}

		/* translators: %s: one of the abandon's own sentences, as "Enrollments removed: 2.". */
		$prefix = __( 'Dry run: %s', 'wpcredits-program-manager' );

		/* translators: %d: how many enrollments the abandon would remove. */
		$tell( sprintf( $prefix, sprintf( _n( 'Enrollment removed: %d.', 'Enrollments removed: %d.', $out['removed'], 'wpcredits-program-manager' ), $out['removed'] ) ) );
		/* translators: %d: how many registrations the abandon would put back to waiting. */
		$tell( sprintf( $prefix, sprintf( _n( 'Registration back to waiting: %d.', 'Registrations back to waiting: %d.', $out['waiting'], 'wpcredits-program-manager' ), $out['waiting'] ) ) );
		/* translators: %d: how many registered already emails the abandon would send. */
		$tell( sprintf( $prefix, sprintf( _n( 'Registered already email sent: %d.', 'Registered already emails sent: %d.', $out['sent'], 'wpcredits-program-manager' ), $out['sent'] ) ) );
		$tell( $frozen ? __( 'Dry run: the sitting would be abandoned and the freeze lifted. Nothing was written.', 'wpcredits-program-manager' ) : __( 'Dry run: the sitting would be abandoned. Nothing was written.', 'wpcredits-program-manager' ) );

		$out['lifted'] = $frozen;
		$out['lines']  = $lines;

		return $out;
	}

	/**
	 * What the abandon would do of one registration of its sitting, read as it is now and written nowhere: by the rules
	 * of `unmade()` for one listed with a key or as waiting, and, for one filed as registered already, whether its
	 * email is still owed.
	 *
	 * @param int    $post_id The registration.
	 * @param string $said    What the step's facts say of it: a key, `already` or `waiting`.
	 * @return array `removed`, `waiting` and `sent`, each 0 or 1.
	 */
	private static function would_undo( $post_id, $said ): array {
		$out = array(
			'removed' => 0,
			'waiting' => 0,
			'sent'    => 0,
		);

		WPCPM_Student_Registration::forget_cached( $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			return $out;
		}

		$state   = WPCPM_Student_Registration::state_of( $post );
		$outcome = WPCPM_Student_Registration::outcome_of( $post );

		if ( WPCPM_Student_Registration::STATE_ALREADY === $said ) {
			$out['sent'] = WPCPM_Student_Registration::STATE_ALREADY === $state && '' === trim( (string) $outcome['mail'] ) ? 1 : 0;

			return $out;
		}

		if ( WPCPM_People_Keys::is_enrollment_key( $said ) ) {
			if ( WPCPM_Student_Registration::STATE_WRITTEN !== $state || ! isset( $outcome['enrollment'] ) || $said !== $outcome['enrollment'] ) {
				return $out;
			}

			$out['removed'] = 0 === (int) WPCPM_Enrollments::find_by_key( $said ) ? 0 : 1;
			$out['waiting'] = '' === trim( (string) ( isset( $outcome['record'] ) ? $outcome['record'] : '' ) ) ? 1 : 0;

			return $out;
		}

		if ( WPCPM_Student_Registration::STATE_WAITING === $said && WPCPM_Student_Registration::STATE_WAITING === $state && isset( $outcome['enrollment_try'] ) && WPCPM_People_Keys::is_enrollment_key( $outcome['enrollment_try'] ) ) {
			$out['removed'] = 0 === (int) WPCPM_Enrollments::find_by_key( $outcome['enrollment_try'] ) ? 0 : 1;
		}

		return $out;
	}

	/**
	 * One registration of the freeze made an enrollment, sending nothing.
	 *
	 * @param int $post_id The registration.
	 * @return string|WP_Error The key, `already`, `waiting` or `busy`; one settled meanwhile by another request
	 *                         (`wpcpm_sreg_state`) answers '' and is read from the record with the rest; the freeze
	 *                         lifted is the step's refusal.
	 */
	private static function made( $post_id ) {
		$answer = WPCPM_Student_Registration_Process::to_enrollment(
			$post_id,
			array(
				'now'    => time(),
				'notify' => false,
			)
		);

		if ( ! is_wp_error( $answer ) ) {
			return (string) $answer;
		}

		return 'wpcpm_sreg_mode' === $answer->get_error_code() ? self::thawed() : '';
	}

	/**
	 * The registrations of the freeze as the record holds them: each written with an enrollment's key (with the
	 * setting off only this step writes one), each filed as registered already with its `mail` empty (no other path
	 * files one without sending) that arrived at or after the start of this freeze, and each still waiting and not
	 * held. The guard refuses step 1 while a registration from before the freeze waits, so every one this step files
	 * arrived inside it; one filed long ago by a request cut short is never written to months late.
	 * An `already` of an earlier sitting that was abandoned is not listed: the abandon tells its own.
	 *
	 * @param int $since When this freeze began, Unix time, as step 1 kept it.
	 * @return array Post ID => key, `already` or `waiting`, oldest first.
	 */
	private static function arrived( $since ): array {
		$out    = array();
		$states = array( WPCPM_Student_Registration::STATE_WRITTEN, WPCPM_Student_Registration::STATE_ALREADY, WPCPM_Student_Registration::STATE_WAITING );

		foreach ( WPCPM_Student_Registration::in_states( $states, 0, 'ASC' ) as $post ) {
			$state   = WPCPM_Student_Registration::state_of( $post );
			$outcome = WPCPM_Student_Registration::outcome_of( $post );
			$key     = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';

			if ( WPCPM_Student_Registration::STATE_WRITTEN === $state && WPCPM_People_Keys::is_enrollment_key( $key ) ) {
				$out[ (int) $post->ID ] = $key;
			} elseif ( WPCPM_Student_Registration::STATE_ALREADY === $state && '' === (string) $outcome['mail'] && self::arrived_since( $post, $since ) ) {
				$out[ (int) $post->ID ] = WPCPM_Student_Registration::STATE_ALREADY;
			} elseif ( WPCPM_Student_Registration::STATE_WAITING === $state && ! in_array( WPCPM_Student_Registration_Process::SIGNAL_HELD, WPCPM_Student_Registration::signals_of( $post ), true ) ) {
				$out[ (int) $post->ID ] = WPCPM_Student_Registration::STATE_WAITING;
			}
		}

		return $out;
	}

	/**
	 * Whether a registration arrived at or after a time: its post's time, in UTC.
	 *
	 * @param WP_Post $post  The registration.
	 * @param int     $since A Unix time; 0 or less is no time, and nothing arrived after it.
	 * @return bool
	 */
	private static function arrived_since( WP_Post $post, $since ): bool {
		$at = strtotime( $post->post_date_gmt . ' UTC' );

		return (int) $since > 0 && false !== $at && $at >= (int) $since;
	}

	/**
	 * Step 1: one more read of Airtable, comparing only and writing nothing, then the guard with its answer. The
	 * switch's lock is held on at each hold of the fill's own, so a read that waits on Airtable never outlasts it.
	 *
	 * @param bool                $yes    Whether the Airtable steps of the day are confirmed.
	 * @param WPCPM_Airtable|null $client The client.
	 * @param string              $token  The switch's lock, by reference.
	 * @return array|WP_Error
	 */
	private static function compare( $yes, $client, &$token ) {
		// The time the compare began: a fill started at it or later read Airtable after this compare's read began.
		$began    = time();
		$compared = WPCPM_People_Fill::run(
			$client,
			array(
				'compare' => true,
				'hold'    => static function () use ( &$token ) {
					return self::hold( $token );
				},
			)
		);

		if ( is_wp_error( $compared ) ) {
			return $compared;
		}

		$allowed = WPCPM_People::may_turn_on(
			array(
				'yes'      => $yes,
				'compared' => $compared,
			)
		);

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		// The keys the compare names stay out of the stamp: counts only.
		$facts = array();

		foreach ( array( 'complete', 'changed', 'new', 'gone', 'seconds' ) as $count ) {
			$facts[ $count ] = 'complete' === $count ? ! empty( $compared[ $count ] ) : ( isset( $compared[ $count ] ) ? (int) $compared[ $count ] : 0 );
		}

		// The freeze this sitting runs in, by the time it began: every later step asks that it is still the same one.
		$freeze         = WPCPM_People_Freeze::state();
		$facts['since'] = isset( $freeze['since'] ) ? (int) $freeze['since'] : 0;
		$facts['began'] = $began;

		return array(
			'facts' => $facts,
			'lines' => array(),
		);
	}

	/**
	 * Step 4: every view and account key rebuilt from the record, as the switch rebuilds them (the record is frozen,
	 * so no change is saved meanwhile); the accounts whose keys were taken away are counted on a line of their own.
	 *
	 * A marker, `rebuilding` (`at`), is written into `OPT_STEPS` once, before the first roster is written, and left in
	 * at the stamp. A step 4 killed partway, or whose lock another process took over while it still wrote, ends
	 * unstamped with schools' rosters filed by the enrollments' keys: the abandon reads the marker as it reads the
	 * stamp. The way back sets it aside with the sitting, and the abandon forgets it with the sitting.
	 *
	 * @return array|WP_Error
	 */
	private static function views() {
		$all = get_option( self::OPT_STEPS, array() );
		$all = is_array( $all ) ? $all : array();

		if ( ! isset( $all['rebuilding'] ) || ! is_array( $all['rebuilding'] ) || empty( $all['rebuilding']['at'] ) ) {
			$all['rebuilding'] = array( 'at' => time() );

			update_option( self::OPT_STEPS, $all, false );
		}

		$done = WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH );

		if ( is_wp_error( $done ) ) {
			return $done;
		}

		$cleared = isset( $done['cleared'] ) ? (int) $done['cleared'] : 0;

		return array(
			'facts' => array(
				'list'     => ! empty( $done['list'] ),
				'rosters'  => isset( $done['rosters'] ) ? (int) $done['rosters'] : 0,
				'mentors'  => isset( $done['mentors'] ) ? (int) $done['mentors'] : 0,
				'accounts' => isset( $done['accounts'] ) ? (int) $done['accounts'] : 0,
				'refused'  => isset( $done['refused'] ) && is_array( $done['refused'] ) ? count( $done['refused'] ) : 0,
				'cleared'  => $cleared,
				'seconds'  => isset( $done['seconds'] ) ? (float) $done['seconds'] : 0.0,
			),
			'lines' => array(
				/* translators: %d: how many accounts' keys were taken away. */
				sprintf( _n( 'Cleared: %d account.', 'Cleared: %d accounts.', $cleared, 'wpcredits-program-manager' ), $cleared ),
			),
		);
	}

	/**
	 * Step 5: each student account's stamp set to its key; after step 4 it changes none, which is the check that the
	 * rebuild left none behind.
	 *
	 * @return array|WP_Error
	 */
	private static function account_keys() {
		$done = WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH );

		if ( is_wp_error( $done ) ) {
			return $done;
		}

		$changed = isset( $done['changed'] ) ? (int) $done['changed'] : 0;

		return array(
			'facts' => array(
				'accounts' => isset( $done['accounts'] ) ? (int) $done['accounts'] : 0,
				'changed'  => $changed,
			),
			// After step 4 it changes none; a count above 0 is what step 4 left behind, said where it is seen.
			'lines' => 0 === $changed ? array() : array(
				/* translators: %d: how many accounts' stamps were written or deleted. */
				sprintf( _n( 'Accounts\' stamp put right: %d.', 'Accounts\' stamps put right: %d.', $changed, 'wpcredits-program-manager' ), $changed ),
			),
		);
	}

	/**
	 * Step 6: the Airtable tools retired. The Mentor Status Checker's Airtable setting as it is and the Student
	 * Duplicate Finder's next scan are kept first, once: a resumed step finds them kept and keeps nothing again, so the
	 * way back and an abandon put back what was there before the switch, never what step 6 itself wrote. Then the
	 * checker's setting is turned on and the scan taken off the clock, with the record still frozen, which keeps a
	 * request from booking it again.
	 *
	 * @return array
	 */
	private static function retire(): array {
		$all = get_option( self::OPT_STEPS, array() );
		$all = is_array( $all ) ? $all : array();

		if ( ! isset( $all['kept'] ) || ! is_array( $all['kept'] ) ) {
			$all['kept'] = array(
				'checker_skip_airtable' => ! empty( WPCPM_Settings::get_value( 'checker_skip_airtable', false ) ),
				'scan'                  => wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ),
			);

			update_option( self::OPT_STEPS, $all, false );
		}

		WPCPM_Settings::patch( array( 'checker_skip_airtable' => true ) );
		wp_clear_scheduled_hook( WPCPM_Duplicates_Scan::CRON_SCAN );

		return array(
			'facts' => array(),
			'lines' => array(),
		);
	}

	/**
	 * Step 7: the setting turned on, the one place the switch writes it, and one history row, exactly once whatever is
	 * killed and when.
	 *
	 * - While the setting is off, the guard is asked again first, with `yes` and step 1's stamped counts as the
	 *   compare: a resume made hours later meets what changed since (a track published, the institutions' record
	 *   turned off). Once the setting is on the move has been made, and the step only finishes it.
	 * - A marker, `turning` (`at`, `by`), is written into `OPT_STEPS` before the setting, and taken out with the stamp.
	 *   A run that finds the setting on writes the row only when no `people_moved` row to the site is dated at or after
	 *   the marker's time, so a run killed after the row and before the stamp writes no second one.
	 * - The setting is read back after each patch: one that did not take is said as it is.
	 * - A refused row undoes only what this call did. When this call turned the setting on, it is turned off again
	 *   and the marker taken out: the change was not made. When the call found the setting already on (an earlier run
	 *   was killed before its row), the setting stays on, the marker stays and nothing else is written: the site may
	 *   have been open and written while it kept the record, and turning the setting off here would leave the steps
	 *   stamped with nothing frozen, which sends the operator to an abandon that removes what the open site decided.
	 *   The next run writes the row.
	 *
	 * @param int   $actor   The account that runs the switch, 0 for the system.
	 * @param bool  $yes     Whether the Airtable steps of the day are confirmed.
	 * @param array $compare Step 1's stamped facts.
	 * @return array|WP_Error
	 */
	private static function setting( $actor, $yes, array $compare ) {
		// Whether an earlier run left the setting on: this call then only finishes the step, and undoes nothing.
		$found_on = WPCPM_People::on_site();

		if ( ! $found_on ) {
			$allowed = WPCPM_People::may_turn_on(
				array(
					'yes'      => $yes,
					'compared' => array_intersect_key( $compare, array_flip( array( 'complete', 'changed', 'new', 'gone' ) ) ),
				)
			);

			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}

		$all = get_option( self::OPT_STEPS, array() );
		$all = is_array( $all ) ? $all : array();

		if ( ! isset( $all['turning'] ) || ! is_array( $all['turning'] ) || empty( $all['turning']['at'] ) ) {
			$all['turning'] = array(
				'at' => time(),
				'by' => (int) $actor,
			);

			update_option( self::OPT_STEPS, $all, false );
		}

		$since = (int) $all['turning']['at'];

		if ( ! $found_on ) {
			WPCPM_Settings::patch( array( WPCPM_People::SETTING => true ) );

			if ( ! WPCPM_People::on_site() ) {
				self::unmark();

				return new WP_Error( 'wpcpm_people_switch_setting', __( 'The setting could not be turned on, so nothing was moved. Try again in a while.', 'wpcredits-program-manager' ) );
			}
		}

		if ( self::moved_since( $since ) ) {
			return array(
				'facts' => array(),
				'lines' => array(),
			);
		}

		$row = WPCPM_Institution_Audit::record_program(
			array(
				'kind'     => WPCPM_Institution_Audit::KIND_PEOPLE_MOVED,
				'ground'   => $actor > 0 ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM,
				'evidence' => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'actor'    => $actor,
				'data'     => array( 'to' => 'site' ),
				'message'  => __( 'The students\' and mentors\' record moved to the site.', 'wpcredits-program-manager' ),
			)
		);

		if ( is_wp_error( $row ) ) {
			// Found on: not this call's change to undo. The setting and the marker stay, for the next run's row.
			if ( $found_on ) {
				return new WP_Error( 'wpcpm_people_history', __( 'The site keeps the record, and the change could not be written to the history. Run the command again to write the history.', 'wpcredits-program-manager' ) );
			}

			WPCPM_Settings::patch( array( WPCPM_People::SETTING => false ) );

			// Still on: the move stands with no row yet. The marker stays, so the next run writes the row and stamps.
			if ( WPCPM_People::on_site() ) {
				return new WP_Error( 'wpcpm_people_history', __( 'The change could not be written to the history, and the setting could not be turned back off: the site keeps the record now. Run the command again to write the history.', 'wpcredits-program-manager' ) );
			}

			self::unmark();

			return new WP_Error( 'wpcpm_people_history', __( 'The change could not be written to the history, so it was not made. Try again in a while.', 'wpcredits-program-manager' ) );
		}

		return array(
			'facts' => array(),
			'lines' => array(),
		);
	}

	/**
	 * Whether a `people_moved` row to the site, back to Airtable, or of an abandon, was written at or after a time:
	 * step 7's own row, the way back's, or the abandon's, from a run killed before its marker was taken out. Read from
	 * the newest rows of that kind on the program.
	 *
	 * @param int    $since A Unix time: the marker's.
	 * @param string $to    `site` or `airtable`, or `abandoned` for the row an abandon ends with.
	 * @return bool
	 */
	private static function moved_since( $since, $to = 'site' ): bool {
		$rows = get_posts(
			array(
				'post_type'   => WPCPM_Institution_Audit::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => 10,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the few rows of one kind on the program.
					array(
						'key'     => WPCPM_Institution_Audit::META_PROGRAM,
						'compare' => 'EXISTS',
					),
					array(
						'key'   => WPCPM_Institution_Audit::META_KIND,
						'value' => WPCPM_Institution_Audit::KIND_PEOPLE_MOVED,
					),
				),
			)
		);

		foreach ( (array) $rows as $row ) {
			$at   = strtotime( $row->post_date_gmt . ' UTC' );
			$data = get_post_meta( $row->ID, WPCPM_Institution_Audit::META_DATA, true );

			$said = is_array( $data ) && ( 'abandoned' === $to ? ! empty( $data['abandoned'] ) : ( isset( $data['to'] ) && $to === $data['to'] ) );

			if ( false !== $at && $at >= (int) $since && $said ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Take step 7's marker out, when the setting was not turned on after all.
	 */
	private static function unmark(): void {
		$all = get_option( self::OPT_STEPS, array() );

		if ( is_array( $all ) && array_key_exists( 'turning', $all ) ) {
			unset( $all['turning'] );
			update_option( self::OPT_STEPS, $all, false );
		}
	}

	/**
	 * What may have changed since step 1, asked before each later step: the record frozen without a break since step 1
	 * (the same freeze, by the time it began), and, from step 4 on, no fill started since the compare began (a fill
	 * started in that very second counts as after it), which would leave the views behind the record. Either refusal
	 * ends the sitting: it is abandoned and run again.
	 *
	 * Step 7 with the setting already on (a run killed inside it) is asked neither: the move is made, the site keeps
	 * the record, and the step only finishes it, whatever happened to the freeze since; abandoning or freezing again can
	 * no longer be done.
	 *
	 * @param int   $step   The step about to run.
	 * @param array $stored The steps stamped so far.
	 * @return WP_Error|null Null when nothing changed.
	 */
	private static function unchanged( $step, array $stored ) {
		if ( $step < 2 || $step > 7 || ( 7 === $step && WPCPM_People::on_site() ) ) {
			return null;
		}

		if ( ! self::frozen_as_began( $stored ) ) {
			return self::thawed();
		}

		if ( $step >= 4 ) {
			$compared = isset( $stored[1]['facts']['began'] ) ? (int) $stored[1]['facts']['began'] : ( isset( $stored[1]['at'] ) ? (int) $stored[1]['at'] : 0 );

			foreach ( WPCPM_People_Fill::runs() as $run ) {
				if ( isset( $run['started'] ) && (int) $run['started'] >= $compared ) {
					return new WP_Error( 'wpcpm_people_switch_filled', __( 'The record was filled again after the switch compared it, so the switch stopped before this step. Start over: wp wpcredits people_switch --abandon, then run the switch again.', 'wpcredits-program-manager' ) );
				}
			}
		}

		return null;
	}

	/**
	 * Whether the freeze this sitting began under still holds: the record is frozen, since the time step 1 kept.
	 *
	 * @param array $stored The steps stamped so far.
	 * @return bool False when it is not frozen, frozen since another time, or step 1 kept no time.
	 */
	private static function frozen_as_began( array $stored ): bool {
		$since  = isset( $stored[1]['facts']['since'] ) ? (int) $stored[1]['facts']['since'] : 0;
		$freeze = WPCPM_People_Freeze::state();

		return $since > 0 && isset( $freeze['since'] ) && (int) $freeze['since'] === $since;
	}

	/**
	 * The record was not frozen without a break since step 1: the sitting is abandoned and started over.
	 *
	 * @return WP_Error
	 */
	private static function thawed(): WP_Error {
		return new WP_Error( 'wpcpm_people_switch_thawed', __( 'The record was not frozen without a break since the switch began, so the switch stopped before this step. Start over: wp wpcredits people_switch --abandon, then freeze the record and run the switch again.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Stamp a step as done, read afresh so what step 6 kept is never written over; step 7's stamp takes its marker
	 * out in the same write.
	 *
	 * @param int   $step  The step.
	 * @param int   $actor Who ran it, 0 for the system.
	 * @param array $facts Its counts.
	 * @return array The stamp.
	 */
	private static function stamp( $step, $actor, array $facts ): array {
		$all = get_option( self::OPT_STEPS, array() );
		$all = is_array( $all ) ? $all : array();

		$all[ $step ] = array(
			'at'    => time(),
			'by'    => (int) $actor,
			'facts' => $facts,
		);

		if ( 7 === $step ) {
			unset( $all['turning'] );
		}

		update_option( self::OPT_STEPS, $all, false );

		return $all[ $step ];
	}

	/**
	 * The steps stamped, by step: each with a time.
	 *
	 * @return array
	 */
	private static function stored(): array {
		$all = get_option( self::OPT_STEPS, array() );
		$out = array();

		foreach ( self::STEPS as $step => $name ) {
			if ( is_array( $all ) && isset( $all[ $step ] ) && is_array( $all[ $step ] ) && isset( $all[ $step ]['at'] ) && (int) $all[ $step ]['at'] > 0 ) {
				$out[ $step ] = $all[ $step ];
			}
		}

		return $out;
	}

	/**
	 * The answer of a call whose read of the steps' row or the setting's failed under the lock (`read_afresh()`): the
	 * switch wrote nothing, whatever that read would have found, so the sentence says only that, and to try again. It
	 * names the switch, since on the Advanced tab it is read after the notice that the rest of the tab was saved.
	 *
	 * @return WP_Error `wpcpm_people_switch_setting`.
	 */
	private static function unread(): WP_Error {
		return new WP_Error( 'wpcpm_people_switch_setting', __( 'The setting could not be read just now, so the switch wrote nothing. Try again in a while.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Read the steps' row and the settings' row straight from the options table, past every copy, as
	 * `WPCPM_People_Freeze::holds_fresh()` reads the freeze's, and make the request's copy of each hold what was read.
	 * Asked once the switch's lock is taken, by `off()`, `run()` and `abandon()`: WordPress answers an option from the
	 * request's own copy once the request has read it, so without this every read under the lock (the steps, the
	 * markers, `WPCPM_People::on_site()`) would answer what the request read before the lock, and a way back another
	 * request ended meanwhile would be made again. The switch writes its steps and turns its setting only under the
	 * lock, and the call's own writes keep its copy, so what the call reads under the lock stays what the table holds.
	 * A row with no copy left is read again from the table at its next read, and found missing as it was here.
	 *
	 * A read that failed (a lock wait, a lost connection) answers false and touches no copy: something may be owed, and
	 * the caller writes nothing.
	 *
	 * @return bool Whether both rows were read.
	 */
	private static function read_afresh(): bool {
		global $wpdb;

		$rows = array();

		foreach ( array( self::OPT_STEPS, WPCPM_Settings::OPT_NAME ) as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the row itself, past every copy.
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );

			if ( null === $stored && ! empty( $wpdb->last_error ) ) {
				return false;
			}

			$rows[ $name ] = $stored;
		}

		foreach ( $rows as $name => $stored ) {
			wp_cache_delete( $name, 'options' );

			foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
				$cached = wp_cache_get( $list, 'options', true );

				if ( is_array( $cached ) && array_key_exists( $name, $cached ) ) {
					unset( $cached[ $name ] );
					wp_cache_set( $list, $cached, 'options' );
				}
			}

			if ( null !== $stored ) {
				wp_cache_set( $name, $stored, 'options' );
			}
		}

		return true;
	}

	/**
	 * Hold the switch's lock one more lifetime.
	 *
	 * @param string $token The token, by reference: the new one once held.
	 * @return bool False when another run holds it now.
	 */
	private static function hold( &$token ): bool {
		$next = (string) WPCPM_Lock::extend( self::LOCK, $token, self::LOCK_TTL );

		if ( '' === $next ) {
			return false;
		}

		$token = $next;

		return true;
	}

	/**
	 * Another run holds the switch's lock, and until when it holds it.
	 *
	 * @return WP_Error
	 */
	private static function running(): WP_Error {
		return new WP_Error( 'wpcpm_people_switch_running', self::running_sentence() );
	}

	/**
	 * The sentence of `wpcpm_people_switch_running`, with until when the lock holds: as a command says it, or, for
	 * the settings screen, as a person who pressed Save reads it at the setting's row, where no command was run.
	 *
	 * @param bool $saved True for the settings screen's Save.
	 * @return string
	 */
	public static function running_sentence( $saved = false ): string {
		$until = (int) WPCPM_Lock::until( self::LOCK );
		$when  = $until > 0 && class_exists( 'WPCPM_People_Move_Card' ) ? WPCPM_People_Move_Card::utc( $until ) : __( 'its time runs out', 'wpcredits-program-manager' );

		if ( $saved ) {
			/* translators: %s: when the lock runs out, as "Monday 28 December, 00:58 UTC". */
			return sprintf( __( 'The switch is running in another process, or one that stopped still holds its place until %s. Wait, then save again.', 'wpcredits-program-manager' ), $when );
		}

		/* translators: %s: when the lock runs out, as "Monday 28 December, 00:58 UTC". */
		return sprintf( __( 'The switch is running in another process, or one that stopped still holds its place until %s. Wait, then run the command again.', 'wpcredits-program-manager' ), $when );
	}

	/**
	 * When the switch turned the setting on, in the Watch card's UTC form, which has one home; "the switch" where that
	 * class is not loaded.
	 *
	 * @return string
	 */
	private static function since(): string {
		$at = self::switched_at();

		if ( $at <= 0 || ! class_exists( 'WPCPM_People_Move_Card' ) ) {
			return __( 'the switch', 'wpcredits-program-manager' );
		}

		return WPCPM_People_Move_Card::utc( $at );
	}

	/**
	 * What each step does, in the words the Watch card prints.
	 *
	 * @return string[] Step => words.
	 */
	private static function words(): array {
		return array(
			1 => __( 'comparing with Airtable', 'wpcredits-program-manager' ),
			2 => __( 'the registrations of the freeze', 'wpcredits-program-manager' ),
			3 => __( 'the emails marked as sent', 'wpcredits-program-manager' ),
			4 => __( 'the views rebuilt', 'wpcredits-program-manager' ),
			5 => __( 'the accounts\' keys', 'wpcredits-program-manager' ),
			6 => __( 'the Airtable tools retired', 'wpcredits-program-manager' ),
			7 => __( 'the setting turned on', 'wpcredits-program-manager' ),
			8 => __( 'the freeze lifted', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The way back's marker, `back`: when it began and who began it, while a way back is under way or was killed.
	 *
	 * @return array `at`, `by`; empty when there is none.
	 */
	private static function back(): array {
		$all = get_option( self::OPT_STEPS, array() );

		return is_array( $all ) && isset( $all['back'] ) && is_array( $all['back'] ) && ! empty( $all['back']['at'] ) ? $all['back'] : array();
	}

	/**
	 * Write the way back's marker, before the setting: when, by whom, and how many accounts it keeps, for the sitting it
	 * sets aside.
	 *
	 * @param int $actor Who turns it off.
	 * @param int $kept  How many accounts it keeps.
	 */
	private static function mark_back( $actor, $kept ): void {
		$all = get_option( self::OPT_STEPS, array() );
		$all = is_array( $all ) ? $all : array();

		$all['back'] = array(
			'at'   => time(),
			'by'   => (int) $actor,
			'kept' => (int) $kept,
		);

		update_option( self::OPT_STEPS, $all, false );
	}

	/**
	 * Take the way back's marker out.
	 */
	private static function unmark_back(): void {
		$all = get_option( self::OPT_STEPS, array() );

		if ( is_array( $all ) && array_key_exists( 'back', $all ) ) {
			unset( $all['back'] );
			update_option( self::OPT_STEPS, $all, false );
		}
	}

	/**
	 * Whether the switch was killed inside its seventh step: the setting on, the seventh step not stamped, and its
	 * marker there or earlier steps stamped. A site whose setting is on with no step at all was not turned on by the
	 * switch, and is turned off as any other.
	 *
	 * @return bool
	 */
	private static function interrupted(): bool {
		if ( self::switched_at() > 0 ) {
			return false;
		}

		$all = get_option( self::OPT_STEPS, array() );

		return ( is_array( $all ) && array_key_exists( 'turning', $all ) ) || array() !== self::stored();
	}

	/**
	 * End a way back killed after its setting, or stopped before it was finished: the row, unless one to Airtable is
	 * dated at or after the marker; then what is left of it (`after_back()`), counting the registrations the call that
	 * was cut short put back. A refused row keeps the marker, for the next call.
	 *
	 * @param array  $back  The marker.
	 * @param int    $actor The account that finishes it, 0 for the system.
	 * @param string $token The switch's lock, by reference.
	 * @return array|WP_Error No account is stamped here: the stamps were written before the marker, which holds how
	 *                        many accounts this way back keeps, and that count is answered.
	 */
	private static function finish_back( array $back, $actor, &$token ) {
		if ( ! self::moved_since( (int) $back['at'], 'airtable' ) ) {
			$row = self::back_row( isset( $back['by'] ) ? absint( $back['by'] ) : 0 );

			if ( is_wp_error( $row ) ) {
				return $row;
			}
		}

		return self::after_back( $actor, $token, isset( $back['kept'] ) ? absint( $back['kept'] ) : 0, self::found_waiting( (int) $back['at'] ) );
	}

	/**
	 * Finish as a way back a setting turned off outside the switch (`turned_off_outside()`), as `off()` turns it off but
	 * for the setting's write: the kept stamps, what step 6 kept put back, the marker, the row, then what is left
	 * (`after_back()`). What step 6 kept is put back before the marker, so a call killed after the marker leaves a way
	 * back cut short with nothing left to put back, which `finish_back()` ends. A refused row puts the Airtable tools as
	 * step 6 left them and takes the marker out, so the next call finds the setting as it was found.
	 *
	 * @param int    $actor The account that finishes it, 0 for the system.
	 * @param string $token The switch's lock, by reference.
	 * @return array|WP_Error `off()`'s answer, or `wpcpm_people_history` when the row was refused.
	 */
	private static function finish_outside( $actor, &$token ) {
		$kept = self::stamp_kept();
		$undo = self::put_back_retired();

		self::mark_back( $actor, $kept );

		$row = self::back_row( $actor );

		if ( is_wp_error( $row ) ) {
			$undo();
			self::unmark_back();

			return $row;
		}

		return self::after_back( $actor, $token, $kept, 0 );
	}

	/**
	 * What a way back does once its row is written, in order: the registrations back to waiting and the stopped runs
	 * cancelled; made after step 7 and before step 8, the sitting's registered already registrations told and its own
	 * freeze lifted; then, with nothing left owed, the sitting set aside. A stop before the end keeps the marker, and
	 * the stamps with it, so the next call does what is left.
	 *
	 * @param int    $actor The account that turns it off or finishes it, 0 for the system.
	 * @param string $token The switch's lock, by reference: held on after each email.
	 * @param int    $kept  How many accounts this way back keeps.
	 * @param int    $found How many registrations an earlier call of this way back put back that still wait.
	 * @return array `off()`'s answer.
	 */
	private static function after_back( $actor, &$token, $kept, $found ): array {
		$out = self::back_answer( $kept, $found + self::registrations_back() );

		self::cancel_stopped();

		$stored = self::stored();

		if ( isset( $stored[7] ) && ! isset( $stored[8] ) ) {
			$already = array();

			foreach ( self::of_sitting( $stored ) as $post_id => $said ) {
				if ( WPCPM_Student_Registration::STATE_ALREADY === $said ) {
					$already[] = (int) $post_id;
				}
			}

			$told = self::tell( $already, $token );

			if ( is_wp_error( $told ) ) {
				$out['stopped'] = $told;

				return $out;
			}

			$out['lines'] = self::told_lines( $told );

			if ( array() !== $told['held'] ) {
				$out['stopped'] = self::back_busy( count( $told['held'] ) );

				return $out;
			}

			// The freeze this sitting began under, which step 8 would have lifted; one begun since by hand is not it.
			if ( self::frozen_as_began( $stored ) ) {
				$lifted = WPCPM_People_Freeze::off( $actor, 'back' );

				// The freeze's own refusal says the change was not made; here the setting is off already, so the
				// person reads that the way back is not finished, and how to finish it.
				if ( is_wp_error( $lifted ) ) {
					$out['stopped'] = self::lift_refused();

					return $out;
				}

				$out['lines'][] = __( 'The freeze is lifted.', 'wpcredits-program-manager' );
			} elseif ( WPCPM_People_Freeze::holds() ) {
				$out['lines'][] = __( 'The record is frozen by hand, so it was left frozen. Lift it with wp wpcredits people_freeze off when you are ready.', 'wpcredits-program-manager' );
			}
		}

		self::set_aside( $actor );

		// Schools' rosters are still filed by the enrollments' keys, as step 4 and the views wrote them while the setting
		// was on, unless a students sync has run since.
		$out['lines'][] = self::sync_sentence();

		return $out;
	}

	/**
	 * The sentence that ends an abandon made once step 4 began and a finished way back: schools' rosters are filed by
	 * the enrollments' keys until the students sync writes them again from Airtable.
	 *
	 * @return string
	 */
	private static function sync_sentence(): string {
		return __( 'Run the students sync now, so that the schools\' rosters follow Airtable again.', 'wpcredits-program-manager' );
	}

	/**
	 * `off()`'s answer before anything more is said or stopped.
	 *
	 * @param int $kept          Accounts stamped as kept.
	 * @param int $registrations Registrations put back to waiting.
	 * @return array
	 */
	private static function back_answer( $kept, $registrations ): array {
		return array(
			'kept'          => (int) $kept,
			'registrations' => (int) $registrations,
			'lines'         => array(),
			'stopped'       => null,
		);
	}

	/**
	 * Set the sitting aside once a way back owes nothing more: everything the steps' option holds but the list itself
	 * and the way back's marker (the stamps, step 6's values, any other marker) is added to the list of earlier
	 * sittings with the time, the account that finished it and that marker, the oldest dropped past `EARLIER_MAX`, in
	 * one write that also takes the marker out. With nothing of a switch there (a setting turned on with no step
	 * stamped) nothing is added and the marker alone goes, as before.
	 *
	 * @param int $actor The account that finished the way back, 0 for the system.
	 */
	private static function set_aside( $actor ): void {
		$all     = get_option( self::OPT_STEPS, array() );
		$all     = is_array( $all ) ? $all : array();
		$back    = isset( $all['back'] ) && is_array( $all['back'] ) ? $all['back'] : array();
		$sitting = array_diff_key(
			$all,
			array(
				'earlier' => true,
				'back'    => true,
			)
		);

		if ( array() === $sitting ) {
			unset( $all['back'] );
			update_option( self::OPT_STEPS, $all, false );

			return;
		}

		$earlier   = self::earlier();
		$earlier[] = array(
			'at'    => time(),
			'by'    => (int) $actor,
			'back'  => $back,
			'steps' => $sitting,
		);

		update_option( self::OPT_STEPS, array( 'earlier' => array_slice( $earlier, - self::EARLIER_MAX ) ), false );
	}

	/**
	 * The registrations a way back cut short already put back and that still wait: waiting, queued at or after its
	 * marker, and marked as gone back, or still holding the enrollment's key when the call was killed between the
	 * registration's state and its outcome. A registration that arrived since holds neither, and one put back by an
	 * earlier abandon was queued before.
	 *
	 * @param int $since The way back's marker's time.
	 * @return int
	 */
	private static function found_waiting( $since ): int {
		if ( ! class_exists( 'WPCPM_Student_Registration' ) || (int) $since <= 0 ) {
			return 0;
		}

		$found = 0;

		foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING ), 0, 'ASC' ) as $post ) {
			$outcome = WPCPM_Student_Registration::outcome_of( $post );
			$key     = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';
			$queued  = (int) get_post_meta( (int) $post->ID, WPCPM_Student_Registration::META_QUEUED, true );

			if ( $queued >= (int) $since && ( ! empty( $outcome['back'] ) || WPCPM_People_Keys::is_enrollment_key( $key ) ) ) {
				++$found;
			}
		}

		return $found;
	}

	/**
	 * Tell each registration given that its sender owes the registered already email, by the rules the abandon and the
	 * way back share: `sent` counted, `told` passed over, any other answer kept to be named; each `busy` asked once
	 * more after the pass; the switch's lock held on after each.
	 *
	 * @param int[]  $ids   The registrations, post IDs.
	 * @param string $token The switch's lock, by reference.
	 * @return array|WP_Error `sent` (int), `passed` (post ID => the answer's word or code), `held` (the post IDs still
	 *                        busy at the second asking); or `wpcpm_people_switch_running` when the lock was taken over.
	 */
	private static function tell( array $ids, &$token ) {
		$sent   = 0;
		$passed = array();
		$held   = array();

		// Two passes: each one whose address another request held at the first is asked once more at the second.
		foreach ( array( $ids, null ) as $asking ) {
			$again = array();

			foreach ( null === $asking ? $held : $asking as $post_id ) {
				$told = WPCPM_Student_Registration_Process::announce_switched( $post_id );
				$word = is_wp_error( $told ) ? (string) $told->get_error_code() : (string) $told;

				if ( 'busy' === $word ) {
					$again[] = $post_id;
				} elseif ( 'sent' === $word ) {
					++$sent;
				} elseif ( 'told' !== $word ) {
					$passed[ $post_id ] = $word;
				}

				if ( ! self::hold( $token ) ) {
					return self::running();
				}
			}

			$held = $again;
		}

		return array(
			'sent'   => $sent,
			'passed' => $passed,
			'held'   => $held,
		);
	}

	/**
	 * What `tell()` did, as it is said: the count of emails sent, then each one passed over by its post ID and the
	 * answer. No name and no address.
	 *
	 * @param array $told `tell()`'s answer.
	 * @return string[]
	 */
	private static function told_lines( array $told ): array {
		$sent  = (int) $told['sent'];
		$lines = array(
			/* translators: %d: how many registered already emails were sent. */
			sprintf( _n( 'Registered already email sent: %d.', 'Registered already emails sent: %d.', $sent, 'wpcredits-program-manager' ), $sent ),
		);

		foreach ( $told['passed'] as $post_id => $word ) {
			/* translators: 1: a registration's post ID, 2: what became of its email, as "failed" or "ceiling", or an error's code. */
			$lines[] = sprintf( __( '%1$d: %2$s', 'wpcredits-program-manager' ), $post_id, $word );
		}

		return $lines;
	}

	/**
	 * Why a way back stopped while a registration it owes an email was being changed by another request. The count
	 * goes with it as the error's data (`count`), so the settings screen can say it in a Save's words
	 * (`busy_sentence()`).
	 *
	 * @param int $count How many.
	 * @return WP_Error
	 */
	private static function back_busy( $count ): WP_Error {
		return new WP_Error( 'wpcpm_people_switch_busy', self::busy_sentence( $count ), array( 'count' => (int) $count ) );
	}

	/**
	 * The sentence of `wpcpm_people_switch_busy`: as a command says it, or, for the settings screen, as a person who
	 * pressed Save reads it at the setting's row, where a Save with the box unticked finishes the way back too.
	 *
	 * @param int  $count How many registrations another request was changing.
	 * @param bool $saved True for the settings screen's Save.
	 * @return string
	 */
	public static function busy_sentence( $count, $saved = false ): string {
		$count = (int) $count;

		if ( $saved ) {
			return sprintf(
				/* translators: %d: how many registrations another request was changing. */
				_n( '%d registration was being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.', '%d registrations were being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.', $count, 'wpcredits-program-manager' ),
				$count
			);
		}

		return sprintf(
			/* translators: %d: how many registrations another request was changing. */
			_n( '%d registration was being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Run wp wpcredits setting set people_on_site off to finish it.', '%d registrations were being changed elsewhere at that moment, so the way back is not finished. A change that was cut short holds its place for five minutes at most. Run wp wpcredits setting set people_on_site off to finish it.', $count, 'wpcredits-program-manager' ),
			$count
		);
	}

	/**
	 * Why a way back stopped when the freeze's history row was refused: the freeze still holds, and the marker stays.
	 *
	 * @return WP_Error `wpcpm_people_history`, as any refused history row.
	 */
	private static function lift_refused(): WP_Error {
		return new WP_Error( 'wpcpm_people_history', self::lift_refused_sentence() );
	}

	/**
	 * The sentence of a way back stopped by the lift's refused row: as a command says it, or, for the settings screen,
	 * as a person who pressed Save reads it at the setting's row, where a Save with the box unticked finishes it too.
	 *
	 * @param bool $saved True for the settings screen's Save.
	 * @return string
	 */
	public static function lift_refused_sentence( $saved = false ): string {
		if ( $saved ) {
			return __( 'The freeze could not be lifted, because the change could not be written to the history, so the way back is not finished. Save with the box unticked, or run wp wpcredits setting set people_on_site off, to finish it.', 'wpcredits-program-manager' );
		}

		return __( 'The freeze could not be lifted, because the change could not be written to the history, so the way back is not finished. Run wp wpcredits setting set people_on_site off to finish it.', 'wpcredits-program-manager' );
	}

	/**
	 * The way back's refusal at a switch interrupted at its seventh step. It names the abandon only while the abandon
	 * is a way out: once the sitting's freeze no longer holds with steps 1 to 6 stamped, the abandon refuses, and the
	 * switch run again is the one way on.
	 *
	 * @return WP_Error `wpcpm_people_switch_unfinished`.
	 */
	private static function unfinished(): WP_Error {
		if ( self::open_since( self::stored() ) ) {
			return new WP_Error( 'wpcpm_people_switch_unfinished', __( 'The switch was interrupted at its last step, so the record cannot be turned off from here. Run the switch again to finish it.', 'wpcredits-program-manager' ) );
		}

		return new WP_Error( 'wpcpm_people_switch_unfinished', __( 'The switch was interrupted at its last step, so the record cannot be turned off from here. Run the switch again to finish it, or wp wpcredits people_switch --abandon to undo it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Whether the site may have been open while this sitting's switch left the setting on: steps 1 to 6 stamped, and the
	 * freeze the sitting began under no longer holding.
	 *
	 * @param array $stored The steps stamped.
	 * @return bool
	 */
	private static function open_since( array $stored ): bool {
		return 6 === count( array_intersect_key( $stored, array_flip( range( 1, 6 ) ) ) ) && ! self::frozen_as_began( $stored );
	}

	/**
	 * The way back's history row on the program.
	 *
	 * @param int $actor Who turned it off; 0 for the system.
	 * @return true|WP_Error `wpcpm_people_history` when the row was refused.
	 */
	private static function back_row( $actor ) {
		$row = WPCPM_Institution_Audit::record_program(
			array(
				'kind'     => WPCPM_Institution_Audit::KIND_PEOPLE_MOVED,
				'ground'   => $actor > 0 ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM,
				'evidence' => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'actor'    => $actor,
				'data'     => array( 'to' => 'airtable' ),
				'message'  => __( 'The students\' and mentors\' record went back to Airtable.', 'wpcredits-program-manager' ),
			)
		);

		if ( is_wp_error( $row ) ) {
			return new WP_Error( 'wpcpm_people_history', __( 'The change could not be written to the history, so it was not made. Try again in a while.', 'wpcredits-program-manager' ) );
		}

		return true;
	}

	/**
	 * Stamp every account changed on the site after the move as kept: the author of each record with a site key, and
	 * of each record a history row of the three kinds of change names since the switch. One query of each record's
	 * post type (both statuses) and one of the history; the first stamp of an account stays.
	 *
	 * @return int How many accounts this way back keeps: those it stamped now and those stamped before it, by a call
	 *             killed after its first stamp or by an earlier sitting's way back.
	 */
	private static function stamp_kept(): int {
		$authors  = array();
		$accounts = array();

		foreach ( array( 'WPCPM_Enrollments', 'WPCPM_Mentor_Records' ) as $store ) {
			if ( ! class_exists( $store ) ) {
				continue;
			}

			$posts = get_posts(
				array(
					'post_type'        => $store::POST_TYPE,
					'post_status'      => $store::ALL_STATUSES,
					'numberposts'      => -1,
					'suppress_filters' => true,
				)
			);

			foreach ( (array) $posts as $post ) {
				if ( ! $post instanceof WP_Post ) {
					continue;
				}

				$key    = trim( (string) get_post_meta( $post->ID, $store::META_KEY, true ) );
				$author = (int) $post->post_author;

				if ( '' !== $key ) {
					$authors[ $key ] = $author;
				}

				if ( $author > 0 && WPCPM_People_Keys::is_site_key( $key ) ) {
					$accounts[ $author ] = true;
				}
			}
		}

		$since = self::switched_at();
		// With no record there is no author a row could name: the history is not read.
		$rows = array() === $authors ? array() : get_posts(
			array(
				'post_type'        => WPCPM_Institution_Audit::POST_TYPE,
				'post_status'      => 'private',
				'numberposts'      => -1,
				'suppress_filters' => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once, at the way back.
					array(
						'key'     => WPCPM_Institution_Audit::META_KIND,
						'value'   => array( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED ),
						'compare' => 'IN',
					),
				),
				'date_query'       => $since > 0 ? array(
					array(
						'column'    => 'post_date_gmt',
						'after'     => gmdate( 'Y-m-d H:i:s', $since ),
						'inclusive' => true,
					),
				) : array(),
			)
		);

		foreach ( (array) $rows as $row ) {
			if ( ! $row instanceof WP_Post ) {
				continue;
			}

			$at = strtotime( $row->post_date_gmt . ' UTC' );

			if ( $since > 0 && ( false === $at || $at < $since ) ) {
				continue;
			}

			// The fill's own mentor rows are of the changing kind; their data holds the fields it filled, as no writer
			// of the site's own does. They count for no stamp, and nor does a row with no data, which a request
			// stopped on its way (eraser fix 7b): it changed nothing.
			$data = get_post_meta( $row->ID, WPCPM_Institution_Audit::META_DATA, true );

			if ( ! is_array( $data ) || array_key_exists( 'fields', $data ) ) {
				continue;
			}

			foreach ( array( WPCPM_Institution_Audit::META_ENROLLMENT, WPCPM_Institution_Audit::META_MENTOR_REC ) as $meta ) {
				$key = trim( (string) get_post_meta( $row->ID, $meta, true ) );

				if ( '' !== $key && isset( $authors[ $key ] ) && $authors[ $key ] > 0 ) {
					$accounts[ $authors[ $key ] ] = true;
				}
			}
		}

		$now = time();

		foreach ( array_keys( $accounts ) as $id ) {
			if ( '' === (string) get_user_meta( $id, self::META_KEPT, true ) ) {
				update_user_meta( $id, self::META_KEPT, $now );
			}
		}

		return count( $accounts );
	}

	/**
	 * Cancel a run of either sync that its count check stopped, as that sync's own cancel does: kept through site mode,
	 * its Run anyway would go on from a read made before the switch. A running one is never cancelled, since a cancel
	 * deletes the lock a running tick holds.
	 */
	private static function cancel_stopped(): void {
		foreach ( array( 'WPCPM_Students_Sync', 'WPCPM_Mentors_Sync' ) as $sync ) {
			if ( class_exists( $sync ) && is_callable( array( $sync, 'is_stopped' ) ) && is_callable( array( $sync, 'cancel' ) ) && $sync::is_stopped() ) {
				$sync::cancel();
			}
		}
	}

	/**
	 * Every registration the site made into an enrollment back to waiting: written, with an enrollment's key under
	 * `enrollment` (a try's key is never read). One `back_to_waiting()` refuses is passed over.
	 *
	 * @return int How many went back.
	 */
	private static function registrations_back(): int {
		if ( ! class_exists( 'WPCPM_Student_Registration' ) ) {
			return 0;
		}

		$moved = 0;

		foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WRITTEN ), 0, 'ASC' ) as $post ) {
			$outcome = WPCPM_Student_Registration::outcome_of( $post );
			$key     = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';

			if ( WPCPM_People_Keys::is_enrollment_key( $key ) && true === WPCPM_Student_Registration::back_to_waiting( (int) $post->ID ) ) {
				++$moved;
			}
		}

		return $moved;
	}

	/**
	 * The abandon's marker, while an abandon is under way or was cut short: a list that holds the time it began.
	 *
	 * @return array `at`, `by`, `frozen`, `back`; empty when there is none.
	 */
	private static function abandoning(): array {
		$all = get_option( self::OPT_STEPS, array() );

		return is_array( $all ) && isset( $all['abandoning'] ) && is_array( $all['abandoning'] ) && ! empty( $all['abandoning']['at'] ) ? $all['abandoning'] : array();
	}

	/**
	 * What the switch and its dry run answer while an abandon that was begun is not finished.
	 *
	 * @return WP_Error|null Null when no abandon was begun.
	 */
	private static function abandon_begun() {
		if ( array() === self::abandoning() ) {
			return null;
		}

		return new WP_Error( 'wpcpm_people_switch_abandoning', __( 'An abandon of this sitting was begun and is not finished. Run the command again with --abandon to finish it. Nothing was changed.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Write the abandon's marker, before anything it undoes.
	 *
	 * @param array $mark `at`, `by`, `frozen`, `back`.
	 */
	private static function mark_abandoning( array $mark ): void {
		$all = get_option( self::OPT_STEPS, array() );
		$all = is_array( $all ) ? $all : array();

		$all['abandoning'] = $mark;

		update_option( self::OPT_STEPS, $all, false );
	}

	/**
	 * Take the abandon's marker out, when the abandon undid its one change and so never began, or refuses a sitting the
	 * open site may have written.
	 */
	private static function unmark_abandoning(): void {
		$all = get_option( self::OPT_STEPS, array() );

		if ( is_array( $all ) && array_key_exists( 'abandoning', $all ) ) {
			unset( $all['abandoning'] );
			update_option( self::OPT_STEPS, $all, false );
		}
	}

	/**
	 * The abandon's first act when the switch left the setting on with its seventh step not stamped: the setting
	 * turned off and read back, then the row that says the record went back to Airtable, written once (none dated at or
	 * after the abandon's marker), then step 7's marker taken out. A call that finds the setting off writes the row only
	 * when an earlier call turned it off and was killed before the row.
	 *
	 * A refused row turns the setting on again, as every change of the setting the history cannot hold is undone, and
	 * the marker of an abandon that began in this call is taken out with it: nothing was abandoned.
	 *
	 * @param array $mark  The abandon's marker.
	 * @param bool  $on    Whether this call found the setting on.
	 * @param bool  $began Whether this call wrote the marker.
	 * @param int   $actor The account that abandons, 0 for the system.
	 * @return true|WP_Error `wpcpm_people_switch_setting` when the setting did not go off, `wpcpm_people_history` when
	 *                       the row was refused.
	 */
	private static function setting_back( array $mark, $on, $began, $actor ) {
		if ( $on ) {
			WPCPM_Settings::patch( array( WPCPM_People::SETTING => false ) );

			if ( WPCPM_People::on_site() ) {
				if ( $began ) {
					self::unmark_abandoning();
				}

				return new WP_Error( 'wpcpm_people_switch_setting', __( 'The setting could not be turned off, so nothing was abandoned. Try again in a while.', 'wpcredits-program-manager' ) );
			}
		}

		if ( ! empty( $mark['back'] ) && ! self::moved_since( (int) $mark['at'], 'airtable' ) ) {
			// The row names who turned the setting off: this call, or the earlier one the marker keeps.
			$row = self::back_row( $on ? $actor : absint( isset( $mark['by'] ) ? $mark['by'] : 0 ) );

			if ( is_wp_error( $row ) ) {
				if ( $on ) {
					WPCPM_Settings::patch( array( WPCPM_People::SETTING => true ) );

					// Back on: the abandon did not begin. Still off, the marker stays, so the next call writes the row.
					if ( $began && WPCPM_People::on_site() ) {
						self::unmark_abandoning();
					}
				}

				return $row;
			}
		}

		// Step 7's marker belongs to the turn on this abandon undoes: left, a later step 7 would take that turn's row
		// for its own and write none.
		self::unmark();

		return true;
	}

	/**
	 * The registrations of this sitting's second step: its stamped facts, or, while it is not stamped (never reached,
	 * or killed halfway), the reading of the record its stamp would hold. Nothing before the first step is stamped, and
	 * nothing where the registrations' classes or the enrollments' store are not loaded.
	 *
	 * @param array $stored The steps stamped.
	 * @return array Post ID => an enrollment's key, `already` or `waiting`.
	 */
	private static function of_sitting( array $stored ): array {
		foreach ( array( 'WPCPM_Student_Registration', 'WPCPM_Student_Registration_Process', 'WPCPM_Enrollments', 'WPCPM_People_Keys' ) as $needed ) {
			if ( ! class_exists( $needed ) ) {
				return array();
			}
		}

		if ( isset( $stored[2] ) ) {
			return isset( $stored[2]['facts']['registrations'] ) && is_array( $stored[2]['facts']['registrations'] ) ? $stored[2]['facts']['registrations'] : array();
		}

		if ( ! isset( $stored[1] ) ) {
			return array();
		}

		return self::arrived( isset( $stored[1]['facts']['since'] ) ? (int) $stored[1]['facts']['since'] : 0 );
	}

	/**
	 * Undo what the second step made of one registration, read again as it is now.
	 *
	 * - Listed with an enrollment's key: while it is still written with that key, the enrollment is removed and then
	 *   the registration put back to waiting. One that is no longer so (put back by an earlier call, or changed since)
	 *   is left as it is.
	 * - Listed as waiting, and still waiting: the enrollment under its try (`enrollment_try`, which a request cut short
	 *   between the store's insert and the registration's state leaves, and nothing else does) is removed. The
	 *   registration waits already, and keeps its try: a try whose enrollment was removed is given a new key when it
	 *   is made. The key under `enrollment` is not read on a waiting one: a way back cut short can leave it there,
	 *   naming an enrollment that is not this sitting's.
	 *
	 * An enrollment the store no longer holds, or holds as removed, is not asked for again.
	 *
	 * @param int    $post_id The registration.
	 * @param string $said    What the step's facts say of it: a key, or `waiting`.
	 * @param int    $actor   The account that abandons, 0 for the system.
	 * @return array|WP_Error `removed`, `waiting` and `busy`, each 0 or more; `wpcpm_people_history` when the store
	 *                        could not write a removal to the history.
	 */
	private static function unmade( $post_id, $said, $actor ) {
		$out = array(
			'removed' => 0,
			'waiting' => 0,
			'busy'    => 0,
		);

		WPCPM_Student_Registration::forget_cached( $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			return $out;
		}

		$state   = WPCPM_Student_Registration::state_of( $post );
		$outcome = WPCPM_Student_Registration::outcome_of( $post );
		$keys    = array();
		$made    = WPCPM_People_Keys::is_enrollment_key( $said );

		if ( $made ) {
			if ( WPCPM_Student_Registration::STATE_WRITTEN !== $state || ! isset( $outcome['enrollment'] ) || $said !== $outcome['enrollment'] ) {
				return $out;
			}

			$keys[] = $said;
		} elseif ( WPCPM_Student_Registration::STATE_WAITING === $said && WPCPM_Student_Registration::STATE_WAITING === $state && isset( $outcome['enrollment_try'] ) && WPCPM_People_Keys::is_enrollment_key( $outcome['enrollment_try'] ) ) {
			$keys[] = $outcome['enrollment_try'];
		}

		foreach ( $keys as $key ) {
			if ( 0 === (int) WPCPM_Enrollments::find_by_key( $key ) ) {
				continue;
			}

			$gone = WPCPM_Enrollments::remove( $key, $actor );

			if ( is_wp_error( $gone ) && 'wpcpm_enr_unknown' !== $gone->get_error_code() ) {
				if ( 'wpcpm_enr_write' === $gone->get_error_code() ) {
					return new WP_Error( 'wpcpm_people_history', __( 'The change could not be written to the history, so it was not made. Try again in a while.', 'wpcredits-program-manager' ) );
				}

				// The person's lock is held elsewhere: the registration stays as it is, for the next call.
				++$out['busy'];

				return $out;
			}

			if ( true === $gone ) {
				++$out['removed'];
			}
		}

		if ( $made && true === WPCPM_Student_Registration::back_to_waiting( $post_id ) ) {
			++$out['waiting'];
		}

		return $out;
	}

	/**
	 * Forget the sitting once it is abandoned: the steps' option deleted, but for the sittings an earlier way back set
	 * aside, which are kept for the history.
	 */
	private static function forget_sitting(): void {
		$all = get_option( self::OPT_STEPS, array() );

		if ( is_array( $all ) && isset( $all['earlier'] ) ) {
			update_option( self::OPT_STEPS, array( 'earlier' => $all['earlier'] ), false );

			return;
		}

		delete_option( self::OPT_STEPS );
	}

	/**
	 * Put back what the switch's sixth step kept before it retired the Airtable tools: the Mentor Status Checker's
	 * Airtable setting as it was, and the Student Duplicate Finder's scan on the clock again, at the kept time when it
	 * is still to come, else at its next time on its recurrence. A scan already on the clock is left as it is.
	 *
	 * @return callable Puts back what step 6 left (the checker's setting on, the scan off the clock), for a way back
	 *                  whose history row was refused.
	 */
	private static function put_back_retired() {
		$steps = get_option( self::OPT_STEPS, array() );
		$kept  = is_array( $steps ) && isset( $steps['kept'] ) && is_array( $steps['kept'] ) ? $steps['kept'] : array();
		$undo  = array();

		// The undo sets what step 6 left, whatever is read now: a way back cut short before its setting has already
		// put the kept values back, and an undo made from them would leave the site keeping the record with the Airtable
		// tools not retired.
		if ( array_key_exists( 'checker_skip_airtable', $kept ) ) {
			WPCPM_Settings::patch( array( 'checker_skip_airtable' => ! empty( $kept['checker_skip_airtable'] ) ) );

			$undo[] = static function () {
				WPCPM_Settings::patch( array( 'checker_skip_airtable' => true ) );
			};
		}

		$scan = isset( $kept['scan'] ) ? (int) $kept['scan'] : 0;

		if ( $scan > 0 ) {
			$undo[] = static function () {
				wp_clear_scheduled_hook( WPCPM_Duplicates_Scan::CRON_SCAN );
			};
		}

		if ( $scan > 0 && false === wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ) ) {
			$every = 3 * HOUR_IN_SECONDS;
			$now   = time();

			if ( $scan <= $now ) {
				$scan += (int) ( floor( ( $now - $scan ) / $every ) + 1 ) * $every;
			}

			wp_schedule_event( $scan, WPCPM_Students_Sync::EVERY_THREE_HOURS, WPCPM_Duplicates_Scan::CRON_SCAN );
		}

		return static function () use ( $undo ) {
			foreach ( array_reverse( $undo ) as $step ) {
				$step();
			}
		};
	}
}
