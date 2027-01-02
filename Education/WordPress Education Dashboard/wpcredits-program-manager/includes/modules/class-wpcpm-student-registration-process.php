<?php
/**
 * Students module - what happens to a registration after the form's guard (1.123.54).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one step every path runs once a registration is stored: the form's submit, the hourly retry
 * and an Administrator's Write it now (design of 5 November 2026, sections 4 and 5).
 *
 * **The order, under one lock per address** (`WPCPM_Lock`, named by `WPCPM_Student_Registration::lock_name()`):
 *
 * 1. An account on the site has the address (any role, compared trimmed and in lower case): the
 *    registration is `account` and the student is sent the sign-in email. No Airtable request.
 * 2. Another registration holds the address (`held_for()`: written, or waiting and older): this one
 *    is `already`, filed under it with no answers and no name, in its title or its slug (Ruling 14),
 *    and the student is sent the already-registered email. No Airtable request.
 * 3. Airtable is asked for the Students rows that have the address. A row, or more than one, is
 *    `already` too, keeping the answers and the name for the Administrator who reads it, unless this
 *    very registration sent a create whose answer was lost and exactly one row has the address now:
 *    that row is the one it wrote (Ruling 9). With no Students row, the Students Reports rows are
 *    asked for the address the same way, and a row there is `already` as well, the answers kept.
 * 4. Otherwise one Students row is created from the answers, and the student is sent the received
 *    email. The row is never changed or deleted afterwards, and nothing else is written to Airtable.
 *
 * A try that cannot finish (Airtable not connected or unreachable, a refusal) is noted and the
 * registration waits for the hourly run, until 72 hours have passed since it was queued, when it is
 * `failed` (Ruling 8). No email goes while a registration waits: each of the three is sent once, as
 * its outcome becomes known, and never again (Ruling 15).
 *
 * **The create mark.** `create_sent` is set to the time just before the create is sent, with what
 * the row leaves out (`left_out`), and both are cleared when Airtable answers with a status, since an
 * answer says the row was not made. A create whose answer was lost (a timeout) keeps them, and the
 * next try, finding one row, takes it for its own, with what it left out, instead of writing a second.
 *
 * **Held for an Administrator.** A registration the form took past its 200 a day carries
 * `SIGNAL_HELD`: the hourly run passes over it, and only an Administrator's Write it now, which takes
 * the hold off, sends it on.
 *
 * **Once the site keeps the students' record** (`WPCPM_People::on_site()`), steps 1, 3 and 4 are not
 * run and nothing asks Airtable: `to_enrollment()` reads the registration's own try and enrollment first,
 * then asks step 2, then makes it an enrollment at Waiting for a decision, held by its address and
 * attached to no account, unless the address, or the account that has it, holds a current enrollment
 * already. **While the record is frozen for the move**
 * (`WPCPM_People_Freeze::holds()`) a registration waits: nothing is asked, written or sent, and the
 * hourly run does nothing, until the switch's second step makes each one (`to_enrollment()` with
 * `notify` false) or the freeze is lifted. Each test is guarded by `class_exists()`, since suites load
 * this file without either class.
 *
 * **Confirmed by its address** (`confirms()`: the site keeps the record, or the record is frozen). The form stores
 * a sent registration as unconfirmed and hands it to `send_confirmation()` once its answer has gone, not to
 * `process()`: the address is sent one link, and only following it (`WPCPM_Student_Registration::confirm()`) makes
 * the registration one that waits, which `process()` then takes by the steps above. An unconfirmed registration is
 * in none of the states the steps, the hourly run and the switch read.
 */
final class WPCPM_Student_Registration_Process {

	/** The hourly retry of the waiting registrations. */
	const CRON_HOURLY = 'wpcpm_student_registrations_hourly';

	/** The lock one hourly run holds, so two never overlap. Under the prefix uninstall sweeps. */
	const RUN_LOCK = 'wpcpm_sreg_lock_run';

	/** How long the run lock holds at most, in seconds. */
	const RUN_TTL = 900;

	/** The most registrations one run tries (Ruling 12). */
	const BATCH = 40;

	/** The most registrations one hourly run tells of an email they are owed. */
	const OWED_BATCH = 25;

	/** How many days back the hourly run looks for a registration owed its email. */
	const OWED_DAYS = 7;

	/** The daily ceiling's key for the three emails. */
	const MAIL_KEY = 'student-register-mail';

	const MAIL_RECEIVED = 'student-registration-received';
	const MAIL_ACCOUNT  = 'student-registration-account';
	const MAIL_ALREADY  = 'student-registration-already';

	/** The link that confirms a registration's address, sent while `confirms()`. */
	const MAIL_CONFIRM = 'student-registration-confirm';

	/** A registration held for a person because the site's daily ceiling was spent (the form's). */
	const SIGNAL_SITE_CEILING = 'site-ceiling';

	/** The day's limit on the three emails was spent, so the student was sent none. */
	const SIGNAL_MAIL_CEILING = 'mail-ceiling';

	/** The mail layer refused the hand-off. */
	const SIGNAL_MAIL_FAILED = 'mail-failed';

	/**
	 * Held for an Administrator: more than the form's 200 a day had arrived (the form's second daily
	 * limit). The hourly run passes over it; Write it now takes the hold off and writes it.
	 */
	const SIGNAL_HELD = 'held';

	/**
	 * Hang the hourly run on its hook, and see that it is on the clock.
	 */
	public static function init() {
		add_action( self::CRON_HOURLY, array( __CLASS__, 'run_hourly' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	/**
	 * Put the hourly run on the clock, five minutes out, when it is not there.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOURLY ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::CRON_HOURLY );
		}
	}

	/**
	 * Take the hourly run off the clock.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOURLY );
	}

	/**
	 * Settle one registration as far as the site can.
	 *
	 * @param int                 $post_id  The registration.
	 * @param WPCPM_Airtable|null $airtable The client, or null for the site's own.
	 * @param int                 $now      The time, Unix; 0 for now.
	 * @return string `written`, `account`, `already`, `waiting`, `failed`, `busy` (another request holds
	 *                the address) or `skipped` (not a registration that waits or failed).
	 */
	public static function process( $post_id, $airtable = null, $now = 0 ) {
		$post_id = (int) $post_id;
		$now     = (int) $now > 0 ? (int) $now : time();
		$post    = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post || ! self::takes( $post ) ) {
			return 'skipped';
		}

		$fields  = WPCPM_Student_Registration::fields_of( $post );
		$address = isset( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';

		if ( '' === $address ) {
			WPCPM_Student_Registration::set_state( $post_id, WPCPM_Student_Registration::STATE_FAILED, array( 'error' => __( 'The registration holds no address.', 'wpcredits-program-manager' ) ) );

			return WPCPM_Student_Registration::STATE_FAILED;
		}

		$lock  = WPCPM_Student_Registration::lock_name( $address );
		$token = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $token ) {
			return 'busy';
		}

		try {
			return self::settle( $post_id, $airtable, $now );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * Try each waiting registration but those held for an Administrator, oldest first, at most `BATCH`
	 * of them, under the run lock; then remove what retention says goes. A held one is left out by the
	 * query, so it is neither tried nor counted toward the batch, however many a flood left.
	 *
	 * @param int                 $now      The time, Unix; 0 for now.
	 * @param WPCPM_Airtable|null $airtable The client, or null for the site's own.
	 * @return array `tried`, `written`, `settled` (written, account or already), `waiting` (still
	 *               waiting, or held by another request), `failed`, `busy` (the run lock is held),
	 *               and `languages_error` (why the copy of the Languages table could not be read, or '').
	 */
	public static function run_hourly( $now = 0, $airtable = null ) {
		$now = (int) $now > 0 ? (int) $now : time();
		$out = array(
			'tried'           => 0,
			'written'         => 0,
			'settled'         => 0,
			'waiting'         => 0,
			'failed'          => 0,
			'busy'            => false,
			'languages_error' => '',
		);

		// The links owed are sent first, while an address is confirmed, the freeze's time among it: an email is no write
		// of the record, and the registration it confirms waits all the same. With the setting off and nothing frozen
		// nothing is asked. Publication and locked selection share one hourly publication bound.
		$publish_budget = WPCPM_Student_Registration::PUBLISH_BATCH;

		if ( self::confirms() || get_option( WPCPM_Student_Registration::OPT_UNCONFIRMED, false ) ) {
			WPCPM_Student_Registration::publish_pending( $now, $publish_budget );
		}

		if ( self::confirms() ) {
			self::send_links( $now, $publish_budget );
		}

		// While the record is frozen nothing is tried, counted or purged, and no run lock is asked for:
		// every registration waits for the switch, in either mode.
		if ( self::frozen() ) {
			return $out;
		}

		$site  = self::on_site();
		$token = WPCPM_Lock::take( self::RUN_LOCK, self::RUN_TTL );

		if ( '' === $token ) {
			$out['busy'] = true;

			return $out;
		}

		try {
			// The site's own record needs no client: nothing is asked of Airtable, the languages neither.
			if ( null === $airtable && ! $site && WPCPM_Settings::is_connected() ) {
				$airtable = new WPCPM_Airtable();
			}

			if ( null !== $airtable && ! $site ) {
				$read = WPCPM_Student_Airtable_Row::refresh_languages( $airtable, $now );

				if ( is_wp_error( $read ) ) {
					$out['languages_error'] = $read->get_error_message();
				}
			}

			// The registrations of the run settle inside one `WPCPM_People_Views::batch()`, so once the site keeps the
			// record the views are rebuilt once after them, not once an enrollment. Neither lock held here is a
			// person's: the run's lock and each address's lock, taken and let go inside `process()`, are the
			// registrations' own (`wpcpm_sreg_lock_`), never `WPCPM_Enrollments::lock_name()`'s, which `batch()` takes.
			//
			// Each registration asks the freeze's own row first (`frozen_fresh()`): this request read the freeze at its
			// start, and one begun since is not in its copy. Once it answers frozen, that registration and every one after
			// it waits, as `settle()` answers each while the record is frozen, and nothing more is asked; and the run's
			// tail is a frozen run's: no owed email told and nothing purged.
			$frozen = false;
			$settle = function () use ( $airtable, $now, &$out, &$frozen ) {

				foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WAITING ), self::BATCH, 'ASC', self::SIGNAL_HELD ) as $post ) {
					$frozen = $frozen || self::frozen_fresh();
					$result = $frozen ? WPCPM_Student_Registration::STATE_WAITING : self::process( $post->ID, $airtable, $now );

					if ( 'skipped' === $result ) {
						continue;
					}

					if ( 'busy' !== $result ) {
						++$out['tried'];
					}

					if ( 'written' === $result ) {
						++$out['written'];
					}

					if ( in_array( $result, array( 'written', WPCPM_Student_Registration::STATE_ACCOUNT, WPCPM_Student_Registration::STATE_ALREADY ), true ) ) {
						++$out['settled'];
					} elseif ( WPCPM_Student_Registration::STATE_FAILED === $result ) {
						++$out['failed'];
					} else {
						++$out['waiting'];
					}
				}
			};

			if ( class_exists( 'WPCPM_People_Views' ) ) {
				WPCPM_People_Views::batch( $settle );
			} else {
				$settle();
			}

			if ( $frozen ) {
				return $out;
			}

			if ( $site ) {
				self::tell_owed( $now );
			}

			$refused = 0;
			WPCPM_Student_Registration::purge( $now, $refused );

			if ( $refused > 0 ) {
				$out['deadline_writes_refused'] = $refused;
			}
		} finally {
			WPCPM_Lock::release( self::RUN_LOCK, $token );
		}

		return $out;
	}

	/**
	 * Whether a registration is one the process takes: waiting, or failed and put back by an
	 * Administrator's Write it now.
	 *
	 * @param WP_Post $post The registration.
	 * @return bool
	 */
	private static function takes( WP_Post $post ) {
		return in_array( WPCPM_Student_Registration::state_of( $post ), array( WPCPM_Student_Registration::STATE_WAITING, WPCPM_Student_Registration::STATE_FAILED ), true );
	}

	/**
	 * The steps, with the address's lock held.
	 *
	 * @param int                 $post_id  The registration.
	 * @param WPCPM_Airtable|null $airtable The client, or null for the site's own.
	 * @param int                 $now      The time, Unix.
	 * @return string One of `process()`'s answers.
	 */
	private static function settle( $post_id, $airtable, $now ) {
		// What was read before the lock may be old: another request could have settled this one.
		WPCPM_Student_Registration::forget_cached( $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post || ! self::takes( $post ) ) {
			return 'skipped';
		}

		// The freeze first, before the mode: between the switch's last two steps the site keeps the
		// record and the freeze still holds, and a registration then waits for the last step as any
		// other of the freeze does. Nothing is written on it, asked or sent.
		if ( self::frozen() ) {
			return WPCPM_Student_Registration::STATE_WAITING;
		}

		$fields  = WPCPM_Student_Registration::fields_of( $post );
		$address = trim( (string) $fields['email'] );
		$outcome = WPCPM_Student_Registration::outcome_of( $post );
		$failed  = WPCPM_Student_Registration::STATE_FAILED === WPCPM_Student_Registration::state_of( $post );
		$queued  = (int) get_post_meta( $post_id, WPCPM_Student_Registration::META_QUEUED, true );

		if ( self::on_site() ) {
			return self::settle_on_site( $post_id, $address, $now, $failed, $queued );
		}

		// A registration that waited in site mode may carry the key of an enrollment it was making when its request died
		// (`enrollment_try`): written the old way, by any path below, that enrollment is removed by the store first, and
		// the try taken out once it is gone. A removal the store refuses keeps the try, and the registration waits for
		// the next run with nothing filed. Nothing is written for one that carries no try.
		if ( ! self::try_removed( $post_id ) ) {
			return self::failed_try( $post_id, __( 'The enrollment the site made for this registration could not be removed yet.', 'wpcredits-program-manager' ), $now, $failed, $queued );
		}

		self::drop_outcome_keys( $post_id, array( 'enrollment_try' ) );

		// 1. An account with the address, whatever its role. Needs no Airtable.
		$user = get_user_by( 'email', mb_strtolower( $address ) );

		if ( $user ) {
			WPCPM_Student_Registration::set_state( $post_id, WPCPM_Student_Registration::STATE_ACCOUNT, array( 'user' => (int) $user->ID ) );
			self::announce(
				$post_id,
				self::MAIL_ACCOUNT,
				$address,
				array(
					'site_name'          => WPCPM_Mail::site_name(),
					'login_link'         => wp_login_url(),
					'lost_password_link' => wp_lostpassword_url(),
				)
			);

			return WPCPM_Student_Registration::STATE_ACCOUNT;
		}

		// 2. A registration of the site's own that holds the address. Needs no Airtable either.
		$filed = self::file_under_holder( $post_id, $address );

		if ( false === $filed ) {
			return self::failed_try( $post_id, self::name_kept_sentence(), $now, $failed, $queued );
		}

		if ( null !== $filed ) {
			return $filed;
		}

		// 3. The Students rows that have the address.
		if ( ! WPCPM_Settings::is_connected() ) {
			return self::failed_try( $post_id, __( 'Airtable is not connected.', 'wpcredits-program-manager' ), $now, $failed, $queued );
		}

		$airtable = null === $airtable ? new WPCPM_Airtable() : $airtable;
		$rows     = WPCPM_Student_Airtable_Row::find_by_email( $address, $airtable );

		if ( is_wp_error( $rows ) ) {
			return self::failed_try( $post_id, $rows->get_error_message(), $now, $failed, $queued );
		}

		if ( array() !== $rows ) {
			// A create whose answer was lost made this one row: it is ours, with what it left out, and
			// nothing is written again.
			if ( (int) $outcome['create_sent'] > 0 && 1 === count( $rows ) ) {
				return self::written( $post_id, $rows[0], is_array( $outcome['left_out'] ) ? $outcome['left_out'] : array(), $fields, $address );
			}

			self::file_already( $post_id, $address, $rows, false );

			return WPCPM_Student_Registration::STATE_ALREADY;
		}

		// 3b. The Students Reports rows that have it: a student the program already knows under this
		// address on that side is registered already too, and no Students row is made for it.
		// Filed with no rows, since the Registrations tab links the rows it keeps as Students rows, and
		// with `found_on` set, so the tab can say in words where the address was found.
		$reports = WPCPM_Student_Airtable_Row::find_report_by_email( $address, $airtable );

		if ( is_wp_error( $reports ) ) {
			return self::failed_try( $post_id, $reports->get_error_message(), $now, $failed, $queued );
		}

		if ( array() !== $reports ) {
			self::file_already( $post_id, $address, array(), false, 'reports' );

			return WPCPM_Student_Registration::STATE_ALREADY;
		}

		// 4. The row.
		$table = WPCPM_Student_Airtable_Row::students_table( $airtable );

		if ( is_wp_error( $table ) ) {
			return self::failed_try( $post_id, $table->get_error_message(), $now, $failed, $queued );
		}

		$row = WPCPM_Student_Airtable_Row::cells_for(
			array_merge( $fields, array( 'privacy' => true ) ),
			$table,
			array(
				'institutions' => WPCPM_Student_Airtable_Row::institution_links(),
				'languages'    => WPCPM_Student_Airtable_Row::languages(),
			)
		);

		// Marked before it is sent, with what it leaves out: a create whose answer is lost may still
		// have made the row, and the try that finds it says what that row lacks.
		self::merge_outcome(
			$post_id,
			array(
				'create_sent' => $now,
				'left_out'    => $row['left_out'],
			)
		);

		$record = WPCPM_Student_Airtable_Row::create( $row['cells'], $airtable );

		if ( is_wp_error( $record ) ) {
			$data = $record->get_error_data();

			// An answer with a status says the row was not made, so nothing was left out of one.
			if ( is_array( $data ) && isset( $data['status'] ) ) {
				self::merge_outcome(
					$post_id,
					array(
						'create_sent' => 0,
						'left_out'    => array(),
					)
				);
			}

			return self::failed_try( $post_id, $record->get_error_message(), $now, $failed, $queued );
		}

		return self::written( $post_id, $record, $row['left_out'], $fields, $address );
	}

	/**
	 * Step 2: file a registration under the earlier one of the site's own that holds its address, with
	 * no answers and no name (but one the way back put back, which keeps both), and send the already
	 * email unless told not to.
	 *
	 * @param int    $post_id  The registration.
	 * @param string $address  The address, as typed.
	 * @param bool   $announce Whether the already email is sent; false leaves the outcome's `mail` empty.
	 * @return string|false|null `already` when it was filed; false when WordPress refused to take the
	 *                           name off, and nothing was filed; null when no registration holds the address.
	 */
	private static function file_under_holder( $post_id, $address, $announce = true ) {
		$held = WPCPM_Student_Registration::held_for( WPCPM_Student_Registration::email_hash( $address ), $post_id );

		if ( null === $held ) {
			return null;
		}

		// A registration the way back put back to waiting (its outcome holds `back`) keeps its answers and its
		// name: with the setting off an older registration holds the address with no limit of time, and the
		// person registered again on the site once their enrollment had ended.
		$post   = WPCPM_Student_Registration::registration( $post_id );
		$forget = null === $post || empty( WPCPM_Student_Registration::outcome_of( $post )['back'] );

		if ( ! self::file_already( $post_id, $address, array(), $forget, '', $announce, (int) $held->ID ) ) {
			return false;
		}

		return WPCPM_Student_Registration::STATE_ALREADY;
	}

	/**
	 * Why a registration of an address held already was not filed under the earlier one.
	 *
	 * @return string
	 */
	private static function name_kept_sentence() {
		return __( 'WordPress did not take the name off the registration, so it is not filed as registered already yet.', 'wpcredits-program-manager' );
	}

	/**
	 * The steps in site mode, with the address's lock held: the enrollment (`to_enrollment()`, told that
	 * this lock is held, so it does not ask for it again: `WPCPM_Lock` is not re-entrant). Step 2, the
	 * registration that holds the address, is asked there, after the registration's own try and
	 * enrollment are read: one that made its enrollment is never filed under another that began to hold
	 * the address meanwhile. Steps 1, 3 and 4 are not run, and nothing is asked of Airtable.
	 *
	 * @param int    $post_id The registration.
	 * @param string $address The address, as typed.
	 * @param int    $now     The time, Unix.
	 * @param bool   $failed  Whether it was failed before this try.
	 * @param int    $queued  When it was queued.
	 * @return string `written` (the enrollment was made), `already`, `waiting`, `failed` or `busy`.
	 */
	private static function settle_on_site( $post_id, $address, $now, $failed, $queued ) {
		$answer = self::to_enrollment(
			$post_id,
			array(
				'now'    => $now,
				'notify' => true,
				'locks'  => array( WPCPM_Student_Registration::lock_name( $address ) ),
			)
		);

		if ( is_wp_error( $answer ) ) {
			return 'skipped';
		}

		if ( in_array( $answer, array( WPCPM_Student_Registration::STATE_ALREADY, 'busy' ), true ) ) {
			return $answer;
		}

		// The try was noted by `to_enrollment()`; the 72 hours say whether it still waits.
		if ( WPCPM_Student_Registration::STATE_WAITING === $answer ) {
			return self::waits_or_fails( $post_id, $now, $failed, $queued );
		}

		return WPCPM_Student_Registration::STATE_WRITTEN;
	}

	/**
	 * Make a stored registration an enrollment at Waiting for a decision, held by its address: what
	 * `settle()` does in site mode, and what the switch's second step does for each registration of the
	 * freeze.
	 *
	 * **Who may call it.** With `notify` true it needs the site to keep the students' record
	 * (`WPCPM_People::on_site()`), and while the record is frozen it answers `waiting` and writes
	 * nothing. With `notify` false it is the switch's, and needs the freeze, in either mode. Any other
	 * call writes nothing and answers `wpcpm_sreg_mode`.
	 *
	 * **The address's lock** (`WPCPM_Student_Registration::lock_name()`) is taken here and let go after
	 * the work, unless the caller names it among `locks`, the lock names it holds (`settle()` does): a
	 * lock held by another request answers `busy` and writes nothing. It is not the person's lock
	 * `WPCPM_Enrollments::insert()` takes, so the insert is never refused by it.
	 *
	 * In this order, under the lock:
	 *
	 * 1. No account is looked up to hold the enrollment: it is held by the address until an
	 *    Administrator enrolls the student, when the account is found or made.
	 * 2. Another registration of the site's own holds the address: `already`, filed under it with no
	 *    answers and no name, as `settle()`'s step 2 files one with the setting off. Asked only after the
	 *    registration's own try and enrollment are read, so one that made its enrollment is never filed
	 *    under another.
	 * 3. The address, or the account that has it (compared in lower case, for this check alone), holds
	 *    a current enrollment, here or at another school: none is made and none is moved; the
	 *    registration is filed `already` with its answers and its name kept.
	 * 4. Else a key is minted and the enrollment inserted from the registration; the registration is
	 *    `written`, its outcome `enrollment` the key.
	 *
	 * The already and received emails are sent only when `notify`: with `notify` false nothing is sent
	 * and the outcome's `mail` is left empty, which tells the switch's last step whom it owes.
	 *
	 * **Made once, and a try is not an enrollment.** The key is kept on the registration before the
	 * insert, as `enrollment_try`; `enrollment` is written only once the enrollment is made, and the try
	 * taken out then. A request that dies after the insert leaves the try: the next call finds the
	 * enrollment by it and takes it for its own. A try whose enrollment was removed since (the store
	 * never takes a removed key again) is replaced by a new key. A registration already written with an
	 * enrollment answers `already` and writes nothing.
	 *
	 * **A try that does not settle** answers `waiting`, the try noted: a key that could not be minted
	 * (`random_int()` threw; the noted sentence says it is tried again), or the insert refused (its code
	 * is noted, never its sentence, which names no person but is not the tab's to print). The store's
	 * refusal that the person holds a current enrollment (`wpcpm_enr_current`) is no such try: the
	 * registration is filed `already` as in 3, the try taken out.
	 *
	 * @param int   $post_id The registration.
	 * @param array $args    `now` (Unix time, 0 for now); `notify` (default true): whether the
	 *                       enrollment is made from a registration and the student sent the emails, or
	 *                       made at the move and nothing sent; `locks`, the lock names the caller holds.
	 * @return string|WP_Error The enrollment's key; `already`; `waiting`; `busy`; `wpcpm_sreg_mode`; or
	 *                         `wpcpm_sreg_state` for a post that is no registration, or one that is not
	 *                         waiting or failed.
	 */
	public static function to_enrollment( $post_id, array $args = array() ) {
		$post_id = (int) $post_id;
		$now     = isset( $args['now'] ) && (int) $args['now'] > 0 ? (int) $args['now'] : time();
		$notify  = ! array_key_exists( 'notify', $args ) || (bool) $args['notify'];
		$locks   = isset( $args['locks'] ) && is_array( $args['locks'] ) ? array_map( 'strval', $args['locks'] ) : array();

		if ( $notify && self::frozen() ) {
			return WPCPM_Student_Registration::STATE_WAITING;
		}

		if ( $notify && ! self::on_site() ) {
			return new WP_Error( 'wpcpm_sreg_mode', __( 'The site does not keep the students\' and mentors\' record yet, so no enrollment was made.', 'wpcredits-program-manager' ) );
		}

		if ( ! $notify && ! self::frozen() ) {
			return new WP_Error( 'wpcpm_sreg_mode', __( 'Only the switch makes an enrollment without the received email, and it runs while the record is frozen.', 'wpcredits-program-manager' ) );
		}

		WPCPM_Student_Registration::forget_cached( $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			return self::not_takeable();
		}

		$fields  = WPCPM_Student_Registration::fields_of( $post );
		$address = isset( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';
		$lock    = '' === $address ? '' : WPCPM_Student_Registration::lock_name( $address );

		if ( '' === $lock || in_array( $lock, $locks, true ) ) {
			return self::enrollment_locked( $post_id, $now, $notify );
		}

		$token = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $token ) {
			return 'busy';
		}

		try {
			return self::enrollment_locked( $post_id, $now, $notify );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The part of `to_enrollment()` made under the address's lock: the registration read again, then
	 * the steps.
	 *
	 * @param int  $post_id The registration.
	 * @param int  $now     The time, Unix.
	 * @param bool $notify  Whether the emails are sent.
	 * @return string|WP_Error As `to_enrollment()`.
	 */
	private static function enrollment_locked( $post_id, $now, $notify ) {
		// What was read before the lock may be old: another request could have settled this one.
		WPCPM_Student_Registration::forget_cached( $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			return self::not_takeable();
		}

		$outcome = WPCPM_Student_Registration::outcome_of( $post );
		$made    = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';
		$tried   = isset( $outcome['enrollment_try'] ) && is_scalar( $outcome['enrollment_try'] ) ? trim( (string) $outcome['enrollment_try'] ) : '';

		if ( WPCPM_People_Keys::is_enrollment_key( $made ) && WPCPM_Student_Registration::STATE_WRITTEN === WPCPM_Student_Registration::state_of( $post ) ) {
			return WPCPM_Student_Registration::STATE_ALREADY;
		}

		$fields  = WPCPM_Student_Registration::fields_of( $post );
		$address = isset( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';

		if ( ! self::takes( $post ) || '' === $address ) {
			return self::not_takeable();
		}

		$key = WPCPM_People_Keys::is_enrollment_key( $tried ) ? $tried : '';

		if ( '' !== $key ) {
			// The key this registration was making when its request died: the enrollment is its own.
			if ( 0 !== WPCPM_Enrollments::find_by_key( $key ) ) {
				return self::made_enrollment( $post_id, $key, $fields, $address, $notify );
			}

			// Removed since, by an abandon: the store never takes that key again, so a new one is made.
			if ( 0 !== WPCPM_Enrollments::find_by_key( $key, true ) ) {
				$key = '';
			}
		}

		// 2. Another registration of the site's own, asked here alone in site mode and through the switch, after
		// the try above: a repeat is filed under the registration that holds the address, its answers dropped
		// (kept for one the way back put back).
		$filed = self::file_under_holder( $post_id, $address, $notify );

		if ( false === $filed ) {
			WPCPM_Student_Registration::note_try( $post_id, self::name_kept_sentence(), $now );

			return WPCPM_Student_Registration::STATE_WAITING;
		}

		if ( null !== $filed ) {
			return $filed;
		}

		// 3. The one current enrollment of a person.
		if ( self::holds_current( $address ) ) {
			self::file_already( $post_id, $address, array(), false, 'record', $notify );

			return WPCPM_Student_Registration::STATE_ALREADY;
		}

		// 4. The enrollment, under the key of an earlier try, or a new one kept as the try before the insert.
		if ( '' === $key ) {
			try {
				$key = WPCPM_People_Keys::mint_enrollment();
			} catch ( Exception $e ) {
				WPCPM_Student_Registration::note_try( $post_id, __( 'The site could not make a key for the enrollment. It is tried again within the hour.', 'wpcredits-program-manager' ), $now );

				return WPCPM_Student_Registration::STATE_WAITING;
			}

			self::merge_outcome( $post_id, array( 'enrollment_try' => $key ) );
		}

		$inserted = WPCPM_Enrollments::insert( self::enrollment_fields( $key, $fields, $address ), 0, 'system', $notify ? 'registration' : 'switch', WPCPM_Student_Registration::address_confirmed( $post_id ) );

		// The store's own one-current test sees more than the tests above (an enrollment stored at the
		// address under an account, one held by the account whose address it is): the person holds a
		// current enrollment, so the registration is filed registered already as step 3 files it, under no
		// registration, its answers and name kept, the already email as `notify` says, and the try taken
		// out. Left waiting, it would be asked again every hour for good.
		if ( is_wp_error( $inserted ) && 'wpcpm_enr_current' === $inserted->get_error_code() ) {
			self::file_already( $post_id, $address, array(), false, 'record', $notify );
			self::drop_outcome_keys( $post_id, array( 'enrollment_try' ) );

			return WPCPM_Student_Registration::STATE_ALREADY;
		}

		if ( is_wp_error( $inserted ) ) {
			WPCPM_Student_Registration::note_try( $post_id, $inserted->get_error_code(), $now );

			return WPCPM_Student_Registration::STATE_WAITING;
		}

		return self::made_enrollment( $post_id, $key, $fields, $address, $notify );
	}

	/**
	 * The refusal of a registration `to_enrollment()` does not take.
	 *
	 * @return WP_Error
	 */
	private static function not_takeable() {
		return new WP_Error( 'wpcpm_sreg_state', __( 'That registration is not waiting to be made into an enrollment.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Settle a registration as written with the enrollment it made, the try taken out, and, from a
	 * registration, send the received email. Three writes, in this order, so a request that dies
	 * between any two leaves a registration every reader finds:
	 *
	 * 1. `enrollment` on the outcome, the try kept. Killed here, the registration still waits, holding
	 *    its try: the next call finds the enrollment by it and finishes, making nothing twice. Every
	 *    reader of `enrollment` reads it on a written registration alone, so none takes this waiting
	 *    one for a filed one.
	 * 2. The state. Killed here, the registration is written and names its enrollment: the move's list,
	 *    the way back and the tab find it, and the stale try is read by nothing.
	 * 3. The try taken out.
	 *
	 * The state written first would leave, killed before the outcome, a written registration that
	 * names no enrollment, which every reader misses. The registration is settled before the email
	 * goes, so a send that dies leaves it settled and nothing is made or sent again.
	 *
	 * @param int    $post_id The registration.
	 * @param string $key     The enrollment's key.
	 * @param array  $fields  The answers.
	 * @param string $address The address, as typed.
	 * @param bool   $notify  Whether the received email is sent.
	 * @return string The key.
	 */
	private static function made_enrollment( $post_id, $key, array $fields, $address, $notify ) {
		self::merge_outcome( $post_id, array( 'enrollment' => $key ) );

		WPCPM_Student_Registration::set_state( $post_id, WPCPM_Student_Registration::STATE_WRITTEN, array( 'enrollment' => $key ) );

		self::drop_outcome_keys( $post_id, array( 'enrollment_try' ) );

		if ( $notify ) {
			self::announce(
				$post_id,
				self::MAIL_RECEIVED,
				$address,
				array(
					'student_name'     => isset( $fields['name'] ) ? trim( (string) $fields['name'] ) : '',
					'institution_name' => isset( $fields['institution_name'] ) ? trim( (string) $fields['institution_name'] ) : '',
				)
			);
		}

		return $key;
	}

	/**
	 * Whether a person holds a current enrollment, the person seen whole by the store's own test
	 * (`WPCPM_Enrollments::current_of_person()`): the address held by no account, an enrollment stored at the
	 * address under any account, or the account whose own address it is. The account is looked up for this
	 * check alone; the enrollment made is never its.
	 *
	 * @param string $address The address, as typed.
	 * @return bool
	 */
	private static function holds_current( $address ) {
		return 0 !== WPCPM_Enrollments::current_of_person( 0, $address );
	}

	/**
	 * The fields of the enrollment a registration makes: held by its address (`user_id` 0), at Waiting
	 * for a decision, with the school's record ID and the live track's key the form asked for, the
	 * dates, the accessibility needs on their own, and the other answers under the Students columns'
	 * names. Nothing of Airtable's rows.
	 *
	 * @param string $key     The enrollment's key.
	 * @param array  $fields  The answers, as stored.
	 * @param string $address The address, as typed (the store lowercases it).
	 * @return array
	 */
	private static function enrollment_fields( $key, array $fields, $address ) {
		$text = static function ( $answer ) use ( $fields ) {
			return isset( $fields[ $answer ] ) && is_scalar( $fields[ $answer ] ) ? trim( WPCPM_Typed_Text::mail_text( trim( (string) $fields[ $answer ] ) ) ) : '';
		};

		$out = array(
			'key'          => $key,
			'user_id'      => 0,
			// WPCPM_Enrollment_States::REGISTERED, Waiting for a decision.
			'state'        => 'registered',
			'name'         => $text( 'name' ),
			'email'        => $address,
			'institution'  => isset( $fields['institution'] ) && is_scalar( $fields['institution'] ) ? trim( (string) $fields['institution'] ) : '',
			'track'        => self::track_key( isset( $fields['track'] ) ? $fields['track'] : '' ),
			'start'        => isset( $fields['start'] ) && is_scalar( $fields['start'] ) ? trim( (string) $fields['start'] ) : '',
			'end'          => isset( $fields['end'] ) && is_scalar( $fields['end'] ) ? trim( (string) $fields['end'] ) : '',
			'registration' => self::registration_answers( $fields ),
		);

		$access = $text( 'access' );

		if ( '' !== $access ) {
			$out['access'] = $access;
		}

		return $out;
	}

	/**
	 * The key of the live track whose status the form kept, or '' for Not sure yet, none, or a status
	 * no live track has now.
	 *
	 * @param mixed $status The form's `track` answer.
	 * @return string
	 */
	private static function track_key( $status ) {
		$status = is_scalar( $status ) ? trim( (string) $status ) : '';

		$not_sure = class_exists( 'WPCPM_Institution_Tracks' ) && WPCPM_Institution_Tracks::NOT_SURE === $status;

		if ( '' === $status || $not_sure || ! class_exists( 'WPCPM_Tracks' ) ) {
			return '';
		}

		$live = WPCPM_Tracks::live();

		return isset( $live[ $status ]['key'] ) && is_scalar( $live[ $status ]['key'] ) ? (string) $live[ $status ]['key'] : '';
	}

	/**
	 * The registration's answers as the record keeps them: each answer the Students row would take but
	 * the accessibility needs and the privacy tick, under its Students column's name, as the text the
	 * fill reads out of the cell the row would have written. The school and the languages, which the
	 * row links, are their names, from the site's copies of the two tables; a language the copy does
	 * not hold, like a school the index does not, is left out, as the row leaves it out. The field of
	 * study is the text the form kept, since no column's choices are read. Empty answers are left out.
	 *
	 * @param array $fields The answers, as stored.
	 * @return array<string, string> Column name to text.
	 */
	private static function registration_answers( array $fields ) {
		$columns      = WPCPM_Mentors_Sync::fields();
		$institutions = WPCPM_Student_Airtable_Row::institution_links();
		$languages    = array();

		foreach ( WPCPM_Student_Airtable_Row::languages() as $name ) {
			$name_key = mb_strtolower( trim( WPCPM_Typed_Text::mail_text( (string) $name ) ) );

			if ( '' !== $name_key && ! isset( $languages[ $name_key ] ) ) {
				$languages[ $name_key ] = (string) $name;
			}
		}

		$out = array();

		foreach ( WPCPM_Student_Airtable_Row::ANSWERS as $answer => $column ) {
			if ( in_array( $answer, array( 'access', 'privacy' ), true ) || ! isset( $columns[ $column ] ) ) {
				continue;
			}

			$text = self::answer_text( $answer, isset( $fields[ $answer ] ) ? $fields[ $answer ] : '', $institutions, $languages );

			if ( '' !== $text ) {
				$out[ (string) $columns[ $column ] ] = $text;
			}
		}

		return $out;
	}

	/**
	 * One answer as the record keeps it (`registration_answers()`).
	 *
	 * @param string $answer       The answer's key.
	 * @param mixed  $value        What was stored.
	 * @param array  $institutions Record ID to name, the institutions index's.
	 * @param array  $languages    A name compared (lowercased) to the name as the copy spells it.
	 * @return string '' for an answer the row would not write.
	 */
	private static function answer_text( $answer, $value, array $institutions, array $languages ) {
		$items = array();

		foreach ( 'languages' === $answer ? (array) $value : array( $value ) as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$items[] = trim( (string) $item );
			}
		}

		if ( array() === $items ) {
			return '';
		}

		switch ( $answer ) {
			case 'institution':
				return isset( $institutions[ $items[0] ] ) ? trim( (string) $institutions[ $items[0] ] ) : '';

			case 'languages':
			case 'preferred':
				$names = array();

				foreach ( $items as $item ) {
					$name_key = mb_strtolower( trim( WPCPM_Typed_Text::mail_text( $item ) ) );

					if ( isset( $languages[ $name_key ] ) ) {
						$names[] = $languages[ $name_key ];
					}
				}

				return implode( ', ', array_values( array_unique( $names ) ) );

			case 'hours':
				return (string) (float) $items[0];

			case 'english':
				return '0' !== $items[0] ? '1' : '';
		}

		return WPCPM_Typed_Text::mail_text( $items[0] );
	}

	/**
	 * Whether a sent registration is held as unconfirmed until its address follows a link: once the site keeps the
	 * students' record, and while the record is frozen for the move, as this request reads each.
	 *
	 * @return bool
	 */
	public static function confirms(): bool {
		return self::on_site() || self::frozen();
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
	 * Whether the record is frozen for the move.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Whether the record is frozen for the move, read from the freeze's own row (`WPCPM_People_Freeze::holds_fresh()`):
	 * asked before each registration the hourly run settles and each email it owes, since a request answers `holds()`
	 * from the copy it read first.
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
	 * Settle a registration as written, and send the received email.
	 *
	 * The enrollment a try made (the switch's second step, or the site, began one for the registration and its request
	 * died before the registration named it) is removed before any path of the old way files it, at the top of that way
	 * in `settle()`, so a registration filed as an account or as registered already leaves none live either.
	 *
	 * @param int    $post_id  The registration.
	 * @param string $record   The Students row's record ID.
	 * @param array  $left_out What the row left out.
	 * @param array  $fields   The answers.
	 * @param string $address  The address.
	 * @return string `written`.
	 */
	private static function written( $post_id, $record, array $left_out, array $fields, $address ) {
		// A registration that waited in site mode may carry the key of an enrollment it made there, or was
		// making, when its request died before its state: written to Airtable, it names the Students row
		// alone, so nothing reads it for a registration the site made. Taken out before the state, so a
		// request that dies between leaves it waiting, its create mark on it. Nothing is written for one
		// that carries neither key.
		self::drop_outcome_keys( $post_id, array( 'enrollment', 'enrollment_try' ) );

		WPCPM_Student_Registration::set_state(
			$post_id,
			WPCPM_Student_Registration::STATE_WRITTEN,
			array(
				'record'      => (string) $record,
				'left_out'    => $left_out,
				'create_sent' => 0,
			)
		);

		self::announce(
			$post_id,
			self::MAIL_RECEIVED,
			$address,
			array(
				'student_name'     => isset( $fields['name'] ) ? trim( (string) $fields['name'] ) : '',
				'institution_name' => isset( $fields['institution_name'] ) ? trim( (string) $fields['institution_name'] ) : '',
			)
		);

		return WPCPM_Student_Registration::STATE_WRITTEN;
	}

	/**
	 * Whether the enrollment a registration's try made is gone: none was made under the try's key (or the registration
	 * holds no try), or the store removed it now (`WPCPM_Enrollments::remove()`, on the system ground), or removed it
	 * before. The store's refusal answers false.
	 *
	 * @param int $post_id The registration.
	 * @return bool
	 */
	private static function try_removed( $post_id ) {
		$post = WPCPM_Student_Registration::registration( $post_id );
		$try  = null === $post ? '' : WPCPM_Student_Registration::outcome_of( $post );
		$try  = is_array( $try ) && isset( $try['enrollment_try'] ) && is_scalar( $try['enrollment_try'] ) ? trim( (string) $try['enrollment_try'] ) : '';

		if ( '' === $try || ! class_exists( 'WPCPM_People_Keys' ) || ! class_exists( 'WPCPM_Enrollments' ) || ! WPCPM_People_Keys::is_enrollment_key( $try ) || 0 === WPCPM_Enrollments::find_by_key( $try, true ) ) {
			return true;
		}

		return true === WPCPM_Enrollments::remove( $try, 0 );
	}

	/**
	 * File a registration as already registered, with the rows Airtable found if it was asked, and
	 * send the already email.
	 *
	 * An entry under an earlier registration of the site's own (step 2, `$forget`) keeps no answers
	 * and no name (Ruling 14): the answers go, and the title and the slug core made from it are
	 * replaced, the slug made again from the new title. That is done first, so a refusal files
	 * nothing and the registration is tried again; then the pointer to the holder, then the state, and
	 * the answers deleted last, so a filing cut short before its state keeps them and is decided again,
	 * and one cut short after it is filed with them still there. An entry a Students row answered (step 3) keeps the
	 * answers, the name and the title, for the Administrator who reads it, and so does one whose address
	 * holds a current enrollment in site mode.
	 *
	 * @param int      $post_id The registration.
	 * @param string   $address The address, as typed.
	 * @param string[] $records The Students rows that have it.
	 * @param bool     $forget  Whether the answers and the name go.
	 * @param string   $found_on `reports` when a Students Reports row held the address, `record` when the
	 *                           address or its account holds a current enrollment, else ''.
	 * @param bool     $announce Whether the already email is sent.
	 * @param int      $first    The registration that holds the address, for an entry filed under it; 0 for none.
	 * @return bool False when WordPress refused to take the name off, and nothing was filed.
	 */
	private static function file_already( $post_id, $address, array $records, $forget, $found_on = '', $announce = true, $first = 0 ) {
		if ( $forget ) {
			$updated = wp_update_post(
				wp_slash(
					array(
						'ID'         => $post_id,
						'post_title' => __( 'Registration with no name', 'wpcredits-program-manager' ),
						'post_name'  => '',
					)
				),
				true
			);

			if ( is_wp_error( $updated ) || ! $updated ) {
				return false;
			}
		}

		if ( (int) $first > 0 ) {
			update_post_meta( $post_id, WPCPM_Student_Registration::META_FIRST, (int) $first );
		}

		WPCPM_Student_Registration::set_state(
			$post_id,
			WPCPM_Student_Registration::STATE_ALREADY,
			array(
				'records'  => array_values( $records ),
				'found_on' => (string) $found_on,
			)
		);

		// The answers last: a request that dies before the state leaves a waiting registration with its
		// answers, which the next call decides again from the start; one that dies after it leaves it filed.
		if ( $forget ) {
			delete_post_meta( $post_id, WPCPM_Student_Registration::META_FIELDS );
		}
		// The switch's silent path sends nothing: the outcome's `mail` stays empty for its last step.
		if ( $announce ) {
			self::announce( $post_id, self::MAIL_ALREADY, $address, array() );
		}

		return true;
	}

	/**
	 * Note a try that did not settle, and say where the registration stands: waiting, or failed once
	 * it was already failed or has waited 72 hours since it was queued.
	 *
	 * @param int    $post_id The registration.
	 * @param string $error   What went wrong.
	 * @param int    $now     The time, Unix.
	 * @param bool   $failed  Whether it was failed before this try.
	 * @param int    $queued  When it was queued.
	 * @return string `waiting` or `failed`.
	 */
	private static function failed_try( $post_id, $error, $now, $failed, $queued ) {
		WPCPM_Student_Registration::note_try( $post_id, $error, $now );

		return self::waits_or_fails( $post_id, $now, $failed, $queued );
	}

	/**
	 * Where a registration whose try was noted stands: waiting, or failed once it was already failed
	 * or has waited 72 hours since it was queued.
	 *
	 * @param int  $post_id The registration.
	 * @param int  $now     The time, Unix.
	 * @param bool $failed  Whether it was failed before this try.
	 * @param int  $queued  When it was queued.
	 * @return string `waiting` or `failed`.
	 */
	private static function waits_or_fails( $post_id, $now, $failed, $queued ) {
		if ( $failed ) {
			return WPCPM_Student_Registration::STATE_FAILED;
		}

		if ( $queued > 0 && $now - $queued >= WPCPM_Student_Registration::WAIT_HOURS * HOUR_IN_SECONDS ) {
			WPCPM_Student_Registration::set_state( $post_id, WPCPM_Student_Registration::STATE_FAILED );

			return WPCPM_Student_Registration::STATE_FAILED;
		}

		return WPCPM_Student_Registration::STATE_WAITING;
	}

	/**
	 * Send one of the three emails, once, and keep what became of it: `sent`, `ceiling` (the day's
	 * limit was spent, or the address's own three a day across the forms, so none went) or `failed`
	 * (the mail layer refused it). The second and third
	 * leave a signal on the registration for the Registrations tab.
	 *
	 * @param int    $post_id The registration.
	 * @param string $mail_id One of the three ids.
	 * @param string $address Where it goes, as the student typed it.
	 * @param array  $values  The values of the email's placeholders that are the student's.
	 */
	private static function announce( $post_id, $mail_id, $address, array $values ) {
		$post = WPCPM_Student_Registration::registration( $post_id );

		// Told already: a registration the way back put back to waiting keeps that its email went on the site.
		if ( null !== $post && 'sent' === (string) WPCPM_Student_Registration::outcome_of( $post )['mail'] ) {
			return;
		}

		$mail   = 'ceiling';
		$signal = self::SIGNAL_MAIL_CEILING;

		if ( WPCPM_Form_Guard::claim_mail( self::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, $address ) ) {
			$contact = WPCPM_Mail_Templates::program_contact();
			$build   = static function () use ( $mail_id, $values, $contact ) {
				return WPCPM_Mail_Templates::mail( $mail_id, $values, array( 'headers' => '' !== $contact ? array( 'Reply-To: ' . $contact ) : array() ) );
			};

			if ( WPCPM_Mail::send_to( $address, $mail_id, $build ) ) {
				$mail   = 'sent';
				$signal = '';
			} else {
				$mail   = 'failed';
				$signal = self::SIGNAL_MAIL_FAILED;
			}
		}

		self::merge_outcome( $post_id, array( 'mail' => $mail ) );

		if ( '' !== $signal ) {
			$post = WPCPM_Student_Registration::registration( $post_id );

			if ( null !== $post ) {
				update_post_meta( $post_id, WPCPM_Student_Registration::META_SIGNALS, array_values( array_unique( array_merge( WPCPM_Student_Registration::signals_of( $post ), array( $signal ) ) ) ) );
			}
		}
	}

	/**
	 * Send an unconfirmed registration the one link that confirms its address, once: what the form hangs on `shutdown`
	 * once its answer has gone, and what the hourly run sends for one a server could not send after its answer.
	 *
	 * Under the address's lock, the registration read again. One that is not unconfirmed is sent nothing; nor one
	 * decided already (`owes_link()`: its `confirm_mail` kept, but `ceiling`, or a link made by a request cut short after
	 * it), so two sends of one registration send one email and make one token. Then, in this order:
	 *
	 * 1. Another unconfirmed registration of the address holds a link that still works
	 *    (`WPCPM_Student_Registration::covering_until()`): nothing is sent, so a form sent again and again with somebody's
	 *    address sends that address one email. This one keeps no link of its own and ends by itself.
	 * 2. The site's mail ceiling, as for the other emails of a registration (`WPCPM_Form_Guard::claim_mail()`: the
	 *    day's, and the address's own across the forms): spent, nothing is sent.
	 * 3. The token (`WPCPM_Student_Registration::confirm_token()`): none made, nothing is sent.
	 * 4. The email, `MAIL_CONFIRM`, with the link to the form's own page and when the link ends. A hand-off the mail
	 *    layer refuses takes the link off again, so the address holds no link that nobody has.
	 *
	 * What became of it is kept in the outcome's `confirm_mail` (`sent`, `covered`, `ceiling` or `failed`), never in its
	 * `mail`, which keeps the email that tells what became of the registration once it is confirmed. A ceiling or a
	 * refused hand-off leaves its signal on the registration, as `announce()` leaves one; a link sent after a ceiling
	 * takes the ceiling's signal off. A ceiling is tried again by the hourly run (`send_links()`).
	 *
	 * @param int      $post_id        The registration.
	 * @param int      $now            Unix time; 0 for now.
	 * @param int|null $publish_budget Remaining hourly publication slots shared with `publish_pending()`.
	 * @return string `sent`, `covered`, `superseded`, `ceiling`, `failed`, `told` (decided before: nothing sent), `busy` (the
	 *                address's lock is held elsewhere or publication was bounded: nothing written) or `skipped` (no unconfirmed registration).
	 */
	public static function send_confirmation( $post_id, $now = 0, &$publish_budget = null ) {
		$post_id = (int) $post_id;
		$now     = (int) $now > 0 ? (int) $now : time();
		$post    = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post || WPCPM_Student_Registration::STATE_UNCONFIRMED !== WPCPM_Student_Registration::state_of( $post ) ) {
			return 'skipped';
		}

		$fields  = WPCPM_Student_Registration::fields_of( $post );
		$address = isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';

		if ( '' === $address ) {
			return self::confirm_kept( $post_id, 'failed', self::SIGNAL_MAIL_FAILED );
		}

		$lock = WPCPM_Student_Registration::lock_name( $address );
		$held = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $held ) {
			return 'busy';
		}

		try {
			// What was read before the lock may be old: another request could have sent this one its link.
			WPCPM_Student_Registration::forget_cached( $post_id );

			$post = WPCPM_Student_Registration::registration( $post_id );

			if ( null === $post || WPCPM_Student_Registration::STATE_UNCONFIRMED !== WPCPM_Student_Registration::state_of( $post ) ) {
				return 'skipped';
			}

			if ( ! self::owes_link( $post ) ) {
				return 'told';
			}

			$published  = false;
			$incomplete = false;
			$last       = WPCPM_Student_Registration::sent_last_locked( WPCPM_Student_Registration::email_of( $post ), $published, $publish_budget, $incomplete, $now );

			if ( $incomplete ) {
				return 'busy';
			}

			if ( null === $last || (int) $last->ID !== $post_id ) {
				return self::confirm_kept( $post_id, 'superseded', '' );
			}

			$covered = WPCPM_Student_Registration::covering_until( WPCPM_Student_Registration::email_of( $post ), $post_id );

			if ( $covered > 0 ) {
				return self::confirm_kept( $post_id, 'covered', '', $covered );
			}

			if ( ! WPCPM_Form_Guard::claim_mail( self::MAIL_KEY, WPCPM_Form_Guard::MAIL_PER_DAY, $address ) ) {
				return self::confirm_kept( $post_id, 'ceiling', self::SIGNAL_MAIL_CEILING );
			}

			$token = WPCPM_Student_Registration::confirm_token( $post_id );
			$link  = '' === $token || ! class_exists( 'WPCPM_Student_Registration_Form' ) ? '' : WPCPM_Student_Registration_Form::confirm_url( $post_id, $token );

			if ( '' === $link ) {
				delete_post_meta( $post_id, WPCPM_Student_Registration::META_CONFIRM );

				return self::confirm_kept( $post_id, 'failed', self::SIGNAL_MAIL_FAILED );
			}

			$kept    = get_post_meta( $post_id, WPCPM_Student_Registration::META_CONFIRM, true );
			$values  = array(
				'site_name'    => WPCPM_Mail::site_name(),
				'confirm_link' => $link,
				'expires'      => self::link_ends( is_array( $kept ) && isset( $kept['expires'] ) ? (int) $kept['expires'] : 0 ),
			);
			$contact = WPCPM_Mail_Templates::program_contact();
			$build   = static function () use ( $values, $contact ) {
				return WPCPM_Mail_Templates::mail( self::MAIL_CONFIRM, $values, array( 'headers' => '' !== $contact ? array( 'Reply-To: ' . $contact ) : array() ) );
			};

			if ( WPCPM_Mail::send_to( $address, self::MAIL_CONFIRM, $build ) ) {
				return self::confirm_kept( $post_id, 'sent', '' );
			}

			delete_post_meta( $post_id, WPCPM_Student_Registration::META_CONFIRM );

			return self::confirm_kept( $post_id, 'failed', self::SIGNAL_MAIL_FAILED );
		} finally {
			WPCPM_Lock::release( $lock, $held );
		}
	}

	/**
	 * Keep what became of a registration's link, and the signal that goes with it, if any.
	 *
	 * @param int    $post_id The registration.
	 * @param string $what    `sent`, `covered`, `superseded`, `ceiling` or `failed`.
	 * @param string $signal  The signal to leave, or ''.
	 * @param int    $until   The covering link's deadline, outside this form's token metadata.
	 * @return string `$what`.
	 */
	private static function confirm_kept( $post_id, $what, $signal, $until = 0 ) {
		$kept = array( 'confirm_mail' => $what );

		if ( 'covered' === $what ) {
			$kept['covered_until'] = (int) $until;
		}

		self::merge_outcome( $post_id, $kept );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( '' !== $signal && null !== $post ) {
			update_post_meta( $post_id, WPCPM_Student_Registration::META_SIGNALS, array_values( array_unique( array_merge( WPCPM_Student_Registration::signals_of( $post ), array( $signal ) ) ) ) );
		}

		// A link sent once the ceiling let go: the ceiling's signal is no longer true of it.
		if ( 'sent' === $what && null !== $post && in_array( self::SIGNAL_MAIL_CEILING, WPCPM_Student_Registration::signals_of( $post ), true ) ) {
			WPCPM_Student_Registration::remove_signal( $post_id, self::SIGNAL_MAIL_CEILING );
		}

		return $what;
	}

	/**
	 * Whether an unconfirmed registration is still owed its link: none decided for it yet, or one the mail ceiling
	 * stopped, and no link made for it (a request cut short after the token keeps one).
	 *
	 * @param WP_Post $post The registration.
	 * @return bool
	 */
	private static function owes_link( WP_Post $post ) {
		$decided = WPCPM_Student_Registration::outcome_of( $post )['confirm_mail'] ?? '';

		return ( empty( $decided ) || 'ceiling' === $decided ) && '' === get_post_meta( (int) $post->ID, WPCPM_Student_Registration::META_CONFIRM, true );
	}

	/**
	 * When a link stops working, as the email says it: in UTC, since the person has no account whose clock it could be.
	 *
	 * @param int $expires A Unix time.
	 * @return string
	 */
	private static function link_ends( $expires ) {
		return class_exists( 'WPCPM_People_Move_Card' ) ? WPCPM_People_Move_Card::utc( (int) $expires ) : gmdate( 'l j F, H:i', (int) $expires ) . ' UTC';
	}

	/**
	 * Send each unconfirmed registration the link it is owed (`owes_link()`): a server that cannot let the form's answer
	 * go first sends nothing after it, a request may die before its send, and the mail ceiling may have stopped it. The
	 * unconfirmed are read newest first, `OWED_BATCH` at a time, never all at once; the reading stops at the first one
	 * that arrived more than `CONFIRM_HOURS` before the run (its link would come too late to be of use, and every one
	 * after it is older), at a batch that is not full, or once `OWED_BATCH` links were asked for. The ceilings still
	 * bound every send.
	 *
	 * @param int      $now            The time, Unix.
	 * @param int|null $publish_budget Remaining hourly publication slots shared with `publish_pending()`.
	 */
	private static function send_links( $now, &$publish_budget = null ) {
		$from   = (int) $now - WPCPM_Student_Registration::CONFIRM_HOURS * HOUR_IN_SECONDS;
		$asked  = 0;
		$offset = 0;

		do {
			$batch = (array) get_posts(
				array(
					'post_type'   => WPCPM_Student_Registration::POST_TYPE,
					'post_status' => 'private',
					'numberposts' => self::OWED_BATCH,
					'offset'      => $offset,
					'orderby'     => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
					'meta_query'  => array(
						array(
							'key'     => WPCPM_Student_Registration::META_STATE,
							'value'   => WPCPM_Student_Registration::STATE_UNCONFIRMED,
							'compare' => '=',
						),
					),
				)
			);

			foreach ( $batch as $post ) {
				if ( ! $post instanceof WP_Post ) {
					continue;
				}

				$at = strtotime( $post->post_date_gmt . ' UTC' );

				if ( false === $at || $at < $from ) {
					return;
				}

				if ( ! self::owes_link( $post ) ) {
					continue;
				}

				self::send_confirmation( (int) $post->ID, $now, $publish_budget );

				if ( ++$asked >= self::OWED_BATCH ) {
					return;
				}
			}

			$full    = self::OWED_BATCH === count( $batch );
			$offset += self::OWED_BATCH;
		} while ( $full );
	}

	/**
	 * Send the email a registration of the move is owed, once: the received email to one the switch made
	 * into an enrollment, the already email to one it filed as registered already. The one public sender
	 * of these two emails: the switch's last step, the abandon and the way back call it, and so does the
	 * hourly run for whoever a request cut short left untold (`tell_owed()`).
	 *
	 * Only a registration whose outcome's `mail` is empty is sent to: `announce()` writes `mail` whatever
	 * became of the send (`sent`, `ceiling`, `failed`), so one that holds anything is never sent to again,
	 * whoever calls. The address is the registration's own answer, or, for one filed under the registration
	 * that holds its address and whose answers were deleted, that holder's (`META_FIRST`). The address's
	 * lock is held while it sends, and the registration is read again under it.
	 *
	 * It asks neither the setting nor the freeze: its callers decide. It writes no enrollment, no Airtable
	 * row and no history row, and asks Airtable nothing. A request killed between the mailer's taking the
	 * email and `announce()`'s record of it leaves `mail` empty, so a later call sends that one email a
	 * second time: the record is written only once the mail layer has answered, as for the file's other
	 * emails.
	 *
	 * @param int $post_id The registration.
	 * @return string|WP_Error `told` (its `mail` held something: nothing sent), `sent`, `ceiling`, `failed`
	 *                         (the mail layer refused it, or no address was found), `busy` (the address's lock
	 *                         is held elsewhere: nothing written), or `wpcpm_sreg_state` for a post that is no
	 *                         registration, or one neither written with an enrollment's key nor filed already.
	 */
	public static function announce_switched( $post_id ) {
		$post_id = (int) $post_id;

		WPCPM_Student_Registration::forget_cached( $post_id );

		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			return self::not_takeable();
		}

		if ( '' !== trim( (string) WPCPM_Student_Registration::outcome_of( $post )['mail'] ) ) {
			return 'told';
		}

		$owed = self::owed_email( $post );

		if ( null === $owed ) {
			return self::not_takeable();
		}

		$address = self::told_address( $post );

		if ( '' === $address ) {
			self::merge_outcome( $post_id, array( 'mail' => 'failed' ) );
			update_post_meta( $post_id, WPCPM_Student_Registration::META_SIGNALS, array_values( array_unique( array_merge( WPCPM_Student_Registration::signals_of( $post ), array( self::SIGNAL_MAIL_FAILED ) ) ) ) );

			return 'failed';
		}

		$lock  = WPCPM_Student_Registration::lock_name( $address );
		$token = WPCPM_Lock::take( $lock, WPCPM_Student_Registration::LOCK_TTL );

		if ( '' === $token ) {
			return 'busy';
		}

		try {
			// What was read before the lock may be old: another request could have told this one.
			WPCPM_Student_Registration::forget_cached( $post_id );

			$post = WPCPM_Student_Registration::registration( $post_id );

			if ( null === $post ) {
				return self::not_takeable();
			}

			if ( '' !== trim( (string) WPCPM_Student_Registration::outcome_of( $post )['mail'] ) ) {
				return 'told';
			}

			$again = self::owed_email( $post );

			if ( null === $again || $again[0] !== $owed[0] ) {
				return self::not_takeable();
			}

			self::announce( $post_id, $again[0], $address, $again[1] );

			$post = WPCPM_Student_Registration::registration( $post_id );

			return null === $post ? 'failed' : (string) WPCPM_Student_Registration::outcome_of( $post )['mail'];
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}
	}

	/**
	 * The email a registration of the move is owed, by its state: the received email, with the student's
	 * name and school as `made_enrollment()` sends them, for one written with an enrollment's key; the
	 * already email, with no values, for one filed already. Null for any other.
	 *
	 * @param WP_Post $post The registration.
	 * @return array|null array( the email's id, its values ), or null.
	 */
	private static function owed_email( WP_Post $post ) {
		$state = WPCPM_Student_Registration::state_of( $post );

		if ( WPCPM_Student_Registration::STATE_ALREADY === $state ) {
			return array( self::MAIL_ALREADY, array() );
		}

		$outcome = WPCPM_Student_Registration::outcome_of( $post );
		$key     = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';

		if ( WPCPM_Student_Registration::STATE_WRITTEN !== $state || ! class_exists( 'WPCPM_People_Keys' ) || ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return null;
		}

		$fields = WPCPM_Student_Registration::fields_of( $post );

		return array(
			self::MAIL_RECEIVED,
			array(
				'student_name'     => isset( $fields['name'] ) ? trim( (string) $fields['name'] ) : '',
				'institution_name' => isset( $fields['institution_name'] ) ? trim( (string) $fields['institution_name'] ) : '',
			),
		);
	}

	/**
	 * Where a registration's email goes: its own answer, or, when its answers were deleted on its filing
	 * under the registration that holds its address, that holder's.
	 *
	 * @param WP_Post $post The registration.
	 * @return string The address as typed, or '' for none.
	 */
	private static function told_address( WP_Post $post ) {
		$fields = WPCPM_Student_Registration::fields_of( $post );
		$own    = isset( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';
		$first  = (int) get_post_meta( (int) $post->ID, WPCPM_Student_Registration::META_FIRST, true );

		if ( '' !== $own || $first <= 0 ) {
			return $own;
		}

		$holder = WPCPM_Student_Registration::registration( $first );
		$held   = null === $holder ? array() : WPCPM_Student_Registration::fields_of( $holder );

		return isset( $held['email'] ) ? trim( (string) $held['email'] ) : '';
	}

	/**
	 * Tell whoever is owed a registration email, in site mode and not frozen (`run_hourly()` calls it then
	 * alone): a request killed between a registration's state and the record of its email leaves the
	 * person untold for good. Each registration written with an enrollment's key, or filed already, whose
	 * `mail` is empty, that was filed at or after the start of the move's freeze (the `since` of the switch's
	 * first step; with no such time, none) and within `OWED_DAYS`, oldest first, at most `OWED_BATCH` a run,
	 * through `announce_switched()`. When it was filed is its settled time, written with its state, so one
	 * that waited and was filed late is reached; one with none (a request that ended between the state and
	 * that write) counts from its arrival. The registrations the switch's second step filed with nothing
	 * sent are its last step's while the freeze holds, when the hourly run does nothing. Told once at least:
	 * a kill between the mailer and the record can send one email twice, the rule of every email of the move.
	 *
	 * Once the site keeps the record and the freeze is lifted, a run before the last step tells those of the
	 * second step; the last step then finds each told and sends nothing, so its own count is short by them.
	 *
	 * @param int $now The time, Unix.
	 */
	private static function tell_owed( $now ) {
		$since = self::freeze_began();

		if ( $since <= 0 ) {
			return;
		}

		$from  = max( $since, (int) $now - self::OWED_DAYS * DAY_IN_SECONDS );
		$asked = 0;

		foreach ( WPCPM_Student_Registration::in_states( array( WPCPM_Student_Registration::STATE_WRITTEN, WPCPM_Student_Registration::STATE_ALREADY ), 0, 'ASC' ) as $post ) {
			if ( $asked >= self::OWED_BATCH ) {
				break;
			}

			$at = (int) get_post_meta( (int) $post->ID, WPCPM_Student_Registration::META_SETTLED, true );
			$at = $at > 0 ? $at : ( strtotime( $post->post_date_gmt . ' UTC' ) );

			if ( false === $at || $at < $from || '' !== trim( (string) WPCPM_Student_Registration::outcome_of( $post )['mail'] ) || null === self::owed_email( $post ) ) {
				continue;
			}

			// The freeze's own row before each email: a freeze begun since the run's start stops the telling, and the
			// rest wait for the run after it is lifted.
			if ( self::frozen_fresh() ) {
				return;
			}

			self::announce_switched( (int) $post->ID );
			++$asked;
		}
	}

	/**
	 * When the move's freeze began, as the switch's first step keeps it, or 0 when no first step is stamped.
	 *
	 * @return int A Unix time.
	 */
	private static function freeze_began() {
		if ( ! class_exists( 'WPCPM_People_Switch' ) ) {
			return 0;
		}

		$steps = WPCPM_People_Switch::steps();

		return isset( $steps[1]['facts']['since'] ) ? (int) $steps[1]['facts']['since'] : 0;
	}

	/**
	 * Change some keys of the outcome and leave the rest, the state as it is.
	 *
	 * @param int   $post_id The registration.
	 * @param array $changes The keys to set.
	 */
	private static function merge_outcome( $post_id, array $changes ) {
		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			return;
		}

		// Slashed, as core unslashes what it is handed, so a backslash in an error text is kept.
		update_post_meta( $post_id, WPCPM_Student_Registration::META_OUTCOME, wp_slash( array_merge( WPCPM_Student_Registration::outcome_of( $post ), $changes ) ) );
	}

	/**
	 * Take some keys out of the outcome and leave the rest, the state as it is. Nothing is written
	 * when the outcome holds none of them.
	 *
	 * @param int      $post_id The registration.
	 * @param string[] $keys    The keys to take out.
	 */
	private static function drop_outcome_keys( $post_id, array $keys ) {
		$post = WPCPM_Student_Registration::registration( $post_id );

		if ( null === $post ) {
			return;
		}

		$outcome = WPCPM_Student_Registration::outcome_of( $post );
		$held    = array_intersect_key( $outcome, array_flip( $keys ) );

		if ( array() === $held ) {
			return;
		}

		update_post_meta( $post_id, WPCPM_Student_Registration::META_OUTCOME, wp_slash( array_diff_key( $outcome, $held ) ) );
	}
}
