<?php
/**
 * The report of differences after each fill (Students and mentors off Airtable, release 1, design 6.2).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * After each fill, the fill's problems and every difference between what the site shows today (the copies the two
 * syncs write) and what the site's record would show, kept in one private option for the Watch card and for
 * `wp wpcredits people_parity`.
 *
 * **A fill compares its own groups** (the controller's rulings of A19's first fix round, which win over item 113 and
 * 4.11 where they differ). The report is kept in two parts, one per group of the fill. A fill compares the groups of
 * its plan and no other; the other group's part is carried from the stored report as it is: its problems, its rows,
 * its answers, its counts and the time it was compared. Both syncs run every three hours, each with its own read of
 * Airtable, and the copies keep moving between them, so a group compared after the other group's fill would show
 * differences its own next fill puts right.
 *
 * - **The students group:** each student account (one that holds `wpcpm_student_program`) and each school's roster.
 *   The copies' program row is read from user meta directly, past the copy reader's `heal()` (no field compared here
 *   is one it fills, `PROGRAM_FIELDS`); the record's program row and card come from
 *   `WPCPM_People_Views::account_keys_for( $id, false )`, which builds the card without the profile cache.
 *   Compared, each blocking: the name and the address (trimmed, the address lowercased), the status by its state
 *   (a copy on its track on an account that holds the students sync's pending stamp reads as waiting for graduation),
 *   the track (the status words while both are Enrolled), the start, the end, the school (by its ID when only the
 *   names differ: `school_renamed`), the hours, and the mentor through the card (its record ID, name, lowercased
 *   address, username). A record waiting for graduation against a copy still on its track, with no stamp, is a case
 *   of its own (`pending_not_shown`, not blocking). Not compared, and counted: `not_read_today` (the followed status
 *   is on neither of the mentors sync's two lists), `no_enrollment` (listed, not blocking, item 101), `record_only`
 *   (accounts only the record would give a program row, item 114). The roster: rows paired by the Students row they
 *   came from across the schools (a record row, filed by its enrollment's key, by its enrollment's Students ID; of
 *   two enrollments from one Students row, the one on the base row's school and in its state, else the current one,
 *   and, when a base row is paired, the other a row only the record shows, `second_enrollment`, not blocking; one
 *   the plan names in a `two_posts` row is left to that row), today's side filtered through
 *   `WPCPM_Roster_Index::NEVER_SHOWN`; blocking any other row on one side only and the pair's school, tutor and
 *   dates; counted the name, the username, the status by its state (not for a pair the plan lists as
 *   `status_disagree`), `email_key`, `mentor_name` (only when the record's mentor has a live record) and `reports` by
 *   its first row; `has_mentor` is `mentor_link_disagrees`, not blocking. The counts by state, like with like (item
 *   113).
 * - **The mentors group:** each mentor account, paired by key: the key, the account, the state, the address, the
 *   list student by student (a key on one side only or a past flag that differs is one difference, `mentees:<key>`,
 *   a copy's key through `find_by_key()`'s rule), and the two counts as whole numbers, compared only while the two
 *   lists agree (a count that differs with them restates them: `mentee_counts_with_list`). An inactive mentor's lists are compared (both empty agree, item 85); counts are compared only for a
 *   mentor today's sync keeps them fresh for (active in the copies, with a live record). Counted and not compared: an
 *   account with no Active flag at all, the second account on one stamp, a record held by its address.
 *
 * **A difference blocks once two fills in a row found it.** In a fill of one group a blocking difference is listed
 * only when the stored part of that group already holds a sighting of the same subject and field whose `first_seen`
 * is older than this fill's start; the first time it is kept in `answers` with `first_seen`, counted `seen_once`, and
 * makes no row. A fill of both groups (the command, one read) lists every difference at once. A difference that is
 * gone at the next comparison leaves no trace. A subject's `answers_differ` row names the fields that block now.
 *
 * **The fill's state.** A group never compared says so in a blocking `not_compared` row; a group whose newest fill
 * (the newest run row that holds the group) did not read it whole blocks with `fill_incomplete`.
 *
 * **Stored once.** The option holds the parts; `read()` puts the problems, the answers and the counts together.
 *
 * **Where it runs.** `build()` and `save()` are called by the fill (`WPCPM_People_Fill::close()`) or by a command,
 * never by a page. It writes one thing, the report option (autoload off), and causes no other write, through core
 * either: it reads no transient (core deletes an expired one on read). No email, no Airtable request. Once the 30 days
 * after the switch end, `WPCPM_People_Parity_Retention` deletes the option, and `save()` writes it no more for that
 * sitting while the site keeps the record. The report holds addresses and record IDs, as the fill's problems do; `lines( $report, true )`, the counts
 * only, holds none.
 */
final class WPCPM_People_Parity {

	/** The report, autoload off. */
	const OPT = 'wpcpm_people_parity';

	/** The tables each group of a fill reads (`WPCPM_People_Fill::GROUPS`). */
	private const GROUP_TABLES = array(
		'students' => array( 'students', 'reports', 'feedback' ),
		'mentors'  => array( 'mentors' ),
	);

	/** The plan's counts the mentors group owns; every other count is the students group's. */
	private const MENTOR_COUNTS = array( 'mentors_rows', 'mentors_by_state' );

	/** A subject that differs on a blocking field (`WPCPM_People_Fill::CASE_ANSWERS_DIFFER`). */
	private const CASE_ANSWERS = 'answers_differ';

	/** An account that holds a program row and no enrollment of the record (item 101). */
	private const CASE_NO_ENROLLMENT = 'no_enrollment';

	/** A roster pair whose `has_mentor` differs: the two tables' mentor links disagree (item 63). */
	private const CASE_MENTOR_LINK = 'mentor_link_disagrees';

	/** A group no fill has compared yet. */
	private const CASE_NOT_COMPARED = 'not_compared';

	/** A group its newest fill did not read whole. */
	private const CASE_INCOMPLETE = 'fill_incomplete';

	/** The record waits for graduation and the site does not show it yet (no pending stamp on the account). */
	private const CASE_PENDING = 'pending_not_shown';

	/**
	 * A roster row only the record shows because it is a second enrollment of a Students row whose base row shows
	 * the other: the Students table holds one program per row, so nothing in Airtable can be corrected.
	 */
	private const CASE_SECOND_ENROLLMENT = 'second_enrollment';

	/** The account keys the comparison reads (`WPCPM_Students_Sync::META_PROGRAM`, `META_MENTOR`, `META_INSTITUTION`). */
	private const KEY_PROGRAM     = 'wpcpm_student_program';
	private const KEY_MENTOR      = 'wpcpm_student_mentor';
	private const KEY_INSTITUTION = 'wpcpm_student_institution';

	/**
	 * The keys of a program row the comparison reads, `record_id` for the row's Airtable IDs alone. None is one the
	 * copy reader's `heal()` fills (`WPCPM_Students_Sync::HEALABLE`), so reading the row past it changes no answer;
	 * bin/test-people-parity.php fails the day one is.
	 */
	protected const PROGRAM_FIELDS = array( 'name', 'email', 'program', 'start', 'end', 'institution', 'hours', 'record_id' );

	/** The fields whose differences come from the Students row and the Students Reports row disagreeing (item 69). */
	private const ROW_FIELDS = array( 'start', 'end', 'institution', 'tutor', 'dates' );

	/** The cases whose key the counts-only lines may print: the fill's (4.9, section 11) and this class's. */
	private const KNOWN_CASES = array( 'several_rows', 'cannot_pair', 'past_take', 'two_current', 'adoption_blocked', 'same_person', 'two_usernames', 'no_account', 'feedback_no_course', 'feedback_no_student', 'broken_link', 'status_disagree', 'unknown_status', 'duplicated', 'no_track', 'application_exists', 'gone', 'code_differs', 'link_disagrees', 'answers_differ', 'several_mentors', 'several_feedback', 'no_address', 'two_codes', 'two_posts', 'not_written', 'no_enrollment', 'mentor_link_disagrees', 'not_compared', 'fill_incomplete', 'pending_not_shown', 'link_other_address', 'duplicated_recorded', 'institution_disagree', 'second_enrollment' );

	/** The comparison's counts of each group, in their order. */
	private const COUNTS = array(
		'students' => array(
			'answers_compared'         => 0,
			'seen_once'                => 0,
			'school_differs'           => 0,
			'tutor_differs'            => 0,
			'dates_differ'             => 0,
			'name_differs'             => 0,
			'username_differs'         => 0,
			'status_differs'           => 0,
			'email_differs'            => 0,
			'mentor_name_differs'      => 0,
			'reports_differs'          => 0,
			'mentor_link_differs'      => 0,
			'rows_copies_only'         => 0,
			'rows_record_only'         => 0,
			'unlinked_not_compared'    => 0,
			'not_read_today'           => 0,
			'no_enrollment'            => 0,
			'pending_not_shown'        => 0,
			'school_renamed'           => 0,
			'mentor_name_from_profile' => 0,
			'record_only'              => 0,
			'record_only_by_state'     => array(),
			'compared_by_state'        => array(
				'copies' => array(),
				'record' => array(),
			),
		),
		'mentors'  => array(
			'answers_compared'             => 0,
			'seen_once'                    => 0,
			'mentor_counts_not_read_today' => 0,
			'mentor_counts_no_record'      => 0,
			'mentors_not_read_today'       => 0,
			'mentors_shared_stamp'         => 0,
			'mentee_counts_with_list'      => 0,
			'mentors_no_account'           => 0,
		),
	);

	/**
	 * The report of differences, from the plan of the fill that just ran.
	 *
	 * @param array $plan `WPCPM_People_Fill::plan()`'s answer after a whole read (its rows tagged with `group`), or
	 *                    `array()` after a short or failed one, when nothing is compared. The fill's run rows are read
	 *                    from `WPCPM_People_Fill::runs()`, so the caller stores its row first.
	 * @return array `built`, `fill`, `compared`, `parts`, `problems`, `answers`, `files`, `counts`.
	 */
	public static function build( array $plan ): array {
		$runs    = class_exists( 'WPCPM_People_Fill' ) ? WPCPM_People_Fill::runs() : array();
		$in_plan = isset( $plan['groups'] ) && is_array( $plan['groups'] ) ? array_values( array_intersect( array_keys( self::GROUP_TABLES ), $plan['groups'] ) ) : array();
		$both    = count( $in_plan ) === count( self::GROUP_TABLES );
		$stored  = self::stored();
		$parts   = array();
		$index   = null;

		foreach ( array_keys( self::GROUP_TABLES ) as $group ) {
			$part = self::part_of( $stored, $group );

			if ( in_array( $group, $in_plan, true ) ) {
				$run     = self::run_of( $runs, $group );
				$started = ! empty( $run ) ? (int) $run['started'] : time();
				$index   = null === $index ? self::index() : $index;
				$work    = array(
					'diffs'  => array(),
					'rows'   => array(),
					'counts' => self::COUNTS[ $group ],
				);

				$problems = self::plan_problems( $plan, $group, $in_plan );

				if ( 'students' === $group ) {
					self::compare_students( $work, $index );
					self::compare_rosters( $work, $index, self::disagreeing( $problems ), self::stale( $problems ) );
				} else {
					self::compare_mentors( $work, $index );
				}

				$part = self::finish( $work, $part['answers'], $started, $both, $group );

				$part['problems'] = $problems;
				$part['counts']   = array_merge( self::plan_counts( $plan, $group ), $part['counts'] );
				$part['compared'] = time();
				$part['started']  = $started;
			}

			$part['flags'] = array();

			if ( empty( $part['compared'] ) ) {
				$part['flags'][] = self::row( self::CASE_NOT_COMPARED, true, '', array(), self::not_compared_note( $group ) );
			} elseif ( self::short_of( self::run_of( $runs, $group ), $group ) ) {
				$part['flags'][] = self::row( self::CASE_INCOMPLETE, true, '', array(), self::incomplete_note( $group, (array) self::run_of( $runs, $group )['short'] ) );
			}

			$parts[ $group ] = $part;
		}

		return self::assemble(
			array(
				'built'    => time(),
				'fill'     => empty( $runs ) ? array() : $runs[0],
				'compared' => $in_plan,
				'parts'    => $parts,
				'files'    => class_exists( 'WPCPM_People_Files' ) ? WPCPM_People_Files::progress() : array(),
			)
		);
	}

	/**
	 * Keep the report, with autoload off: the one write of this class. The option holds its parts; the problems, the
	 * answers and the counts are put together again by `read()`.
	 *
	 * Once the report was deleted on schedule after the switch (`WPCPM_People_Parity_Retention::deleted()`, read past
	 * the request's copies), nothing is written for that sitting while the site keeps the record: a fill still running
	 * in the frozen days cannot put it back. With the setting off (a way back cut short, or turned off outside the
	 * switch), and in a later sitting after a way back, it saves again.
	 *
	 * @param array $report What `build()` answered.
	 * @return bool Whether the option holds it; false, with nothing written, once the report was deleted.
	 */
	public static function save( array $report ): bool {
		if ( is_callable( array( 'WPCPM_People_Parity_Retention', 'deleted' ) ) && WPCPM_People_Parity_Retention::deleted( true ) > 0 ) {
			return false;
		}

		unset( $report['problems'], $report['answers'], $report['counts'] );

		// Core answers false for a value the option already holds as well as for a refused write.
		return update_option( self::OPT, $report, false ) || get_option( self::OPT ) === $report;
	}

	/**
	 * The stored report, put together.
	 *
	 * @return array The report, or `array()` before the first one (and for a stored value that is no report).
	 */
	public static function read(): array {
		$stored = self::stored();

		return array() === $stored ? array() : self::assemble( $stored );
	}

	/**
	 * The rows that block the move, in the report's order.
	 *
	 * @param array|null $report A report; null for the stored one.
	 * @return array[]
	 */
	public static function blocking( $report = null ): array {
		return self::split( $report, true );
	}

	/**
	 * The rows that are good to know, in the report's order.
	 *
	 * @param array|null $report A report; null for the stored one.
	 * @return array[]
	 */
	public static function good_to_know( $report = null ): array {
		return self::split( $report, false );
	}

	/**
	 * What `wp wpcredits people_parity` prints: the counts, then each blocking row (case, who, record IDs, what to
	 * do), then the good to know rows, then each difference with both values. With `$counts_only`, the counts alone,
	 * which hold no name, no address, no record ID, no file's name and no value, and only the state and case keys this
	 * class knows, for the rehearsal's notes; the fill's error is said to have happened, never quoted.
	 *
	 * @param array $report      A report.
	 * @param bool  $counts_only Whether to print the counts alone.
	 * @return string[]
	 */
	public static function lines( array $report, $counts_only = false ): array {
		$fill   = isset( $report['fill'] ) && is_array( $report['fill'] ) ? $report['fill'] : array();
		$counts = isset( $report['counts'] ) && is_array( $report['counts'] ) ? $report['counts'] : array();
		$lines  = array();

		/* translators: %s: when the report was built, as "Monday 1 December 2025, 12:00 UTC". */
		$lines[] = sprintf( __( 'Report built: %s.', 'wpcredits-program-manager' ), self::utc( isset( $report['built'] ) ? (int) $report['built'] : 0 ) );
		$lines[] = self::fill_line( $fill );
		/* translators: %s: the groups compared, as "students, mentors", or "nothing". */
		$lines[] = sprintf( __( 'Compared: %s.', 'wpcredits-program-manager' ), empty( $report['compared'] ) ? __( 'nothing', 'wpcredits-program-manager' ) : implode( ', ', array_intersect( array_keys( self::GROUP_TABLES ), (array) $report['compared'] ) ) );
		/* translators: %s: how many rows block the move. */
		$lines[] = sprintf( __( 'Blocking rows: %s.', 'wpcredits-program-manager' ), number_format_i18n( count( self::blocking( $report ) ) ) );
		/* translators: %s: how many rows are good to know. */
		$lines[] = sprintf( __( 'Good to know: %s.', 'wpcredits-program-manager' ), number_format_i18n( count( self::good_to_know( $report ) ) ) );

		foreach ( $counts as $key => $value ) {
			if ( 1 === preg_match( '/^[a-z_]+$/', (string) $key ) ) {
				$lines = array_merge( $lines, self::count_lines( (string) $key, $value ) );
			}
		}

		$lines[] = self::files_line( isset( $report['files'] ) && is_array( $report['files'] ) ? $report['files'] : array() );

		if ( $counts_only ) {
			return $lines;
		}

		if ( isset( $fill['error'] ) && is_string( $fill['error'] ) && '' !== $fill['error'] ) {
			/* translators: %s: the error the fill ended with. */
			$lines[] = sprintf( __( 'Last fill error: %s', 'wpcredits-program-manager' ), $fill['error'] );
		}

		foreach ( array( true, false ) as $blocks ) {
			foreach ( $blocks ? self::blocking( $report ) : self::good_to_know( $report ) as $row ) {
				$lines[] = sprintf(
					'%s %s | %s | %s | %s',
					$blocks ? __( 'Blocking:', 'wpcredits-program-manager' ) : __( 'Good to know:', 'wpcredits-program-manager' ),
					self::text( isset( $row['case'] ) ? $row['case'] : '' ),
					self::text( isset( $row['who'] ) ? $row['who'] : '' ),
					implode( ', ', array_map( array( __CLASS__, 'text' ), isset( $row['records'] ) ? (array) $row['records'] : array() ) ),
					self::text( isset( $row['note'] ) ? $row['note'] : '' )
				);
			}
		}

		foreach ( isset( $report['answers'] ) && is_array( $report['answers'] ) ? $report['answers'] : array() as $answer ) {
			$lines[] = sprintf(
				/* translators: 1: the subject, as "student:15", 2: the field, 3: what the site shows today, 4: what the record holds. */
				__( 'Differs: %1$s %2$s: the site %3$s, the record %4$s', 'wpcredits-program-manager' ),
				self::text( $answer['subject'] ),
				self::text( $answer['field'] ),
				self::value( $answer['copies'] ),
				self::value( $answer['record'] )
			);
		}

		return $lines;
	}

	/**
	 * The body of `wp wpcredits people_parity`: the stored report's lines, the counts alone with `--counts`. It builds
	 * no report (the fill does); with none stored it says so, and once it was deleted after the switch it says when,
	 * `--counts` then printing the counts the switch's record kept.
	 *
	 * @param array $args       Positional arguments; none is read.
	 * @param array $assoc_args `counts`, or nothing.
	 */
	public static function command( array $args, array $assoc_args ): void {
		unset( $args );

		foreach ( array_keys( $assoc_args ) as $option ) {
			if ( 'counts' !== (string) $option ) {
				/* translators: %s: an option's name. */
				WP_CLI::error( sprintf( __( 'people_parity has no option --%s.', 'wpcredits-program-manager' ), (string) $option ) );
			}
		}

		$report = self::read();
		$said   = array() === $report && is_callable( array( 'WPCPM_People_Parity_Retention', 'sentence' ) ) ? WPCPM_People_Parity_Retention::sentence() : '';

		// Deleted after the switch, as planned: no fill is owed, and `--counts` prints the counts the switch's record kept.
		if ( '' !== $said ) {
			WP_CLI::log( $said );

			if ( array_key_exists( 'counts', $assoc_args ) ) {
				foreach ( WPCPM_People_Parity_Retention::kept()['counts'] as $key => $value ) {
					foreach ( 1 === preg_match( '/^[a-z_]+$/', (string) $key ) ? self::count_lines( (string) $key, $value ) : array() as $line ) {
						WP_CLI::log( $line );
					}
				}
			}

			return;
		}

		if ( array() === $report ) {
			WP_CLI::log( __( 'No report of differences is stored yet: a fill builds one when it finishes. Run wp wpcredits people_fill to fill the record now.', 'wpcredits-program-manager' ) );
			return;
		}

		foreach ( self::lines( $report, array_key_exists( 'counts', $assoc_args ) ) as $line ) {
			WP_CLI::log( $line );
		}
	}

	/**
	 * Every student account: its program row and card, the copies against the record; then the accounts only the
	 * record would give a row.
	 *
	 * The accounts are found by one query and their meta read into the cache at once; each account then asks the
	 * record for its keys once (`account_keys_for( $id, false )`: its enrollments, its mentor's record, its account
	 * record, no profile cache).
	 *
	 * @param array $work  The comparison being built.
	 * @param array $index `index()`.
	 */
	private static function compare_students( array &$work, array $index ) {
		$tracked = WPCPM_Mentors_Sync::tracked_statuses();
		$tracks  = self::track_statuses();
		$ids     = array();

		$found = get_users(
			array(
				'number'     => -1,
				'fields'     => 'ID',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One query for every student account, as counts_copy() asks it.
					array(
						'key'     => self::KEY_PROGRAM,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		foreach ( (array) $found as $row ) {
			$id = WPCPM_Roles::id_of( $row );

			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		if ( ! empty( $ids ) ) {
			update_meta_cache( 'user', $ids );
		}

		foreach ( $ids as $id ) {
			// Straight from user meta, past the copy reader's heal(): no compared field is one it fills.
			$copies = get_user_meta( $id, self::KEY_PROGRAM, true );
			$copies = is_array( $copies ) ? $copies : array();
			$keys   = WPCPM_People_Views::account_keys_for( $id, false );
			$record = isset( $keys[ self::KEY_PROGRAM ] ) && is_array( $keys[ self::KEY_PROGRAM ] ) ? $keys[ self::KEY_PROGRAM ] : array();
			$who    = self::cell( $copies, 'email' );

			if ( array() === $record ) {
				++$work['counts']['no_enrollment'];
				$work['rows'][] = self::row(
					self::CASE_NO_ENROLLMENT,
					false,
					$who,
					array_filter( array( self::cell( $copies, 'record_id' ) ), array( self::class, 'filled' ) ),
					__( 'This account holds a program row from the sync, but the record holds no enrollment for it. Check that the student\'s rows in Airtable carry the account\'s address.', 'wpcredits-program-manager' )
				);
				continue;
			}

			if ( ! in_array( self::cell( $record, 'program' ), $tracked['all'], true ) ) {
				++$work['counts']['not_read_today'];
				continue;
			}

			++$work['counts']['answers_compared'];

			$records      = self::student_records( $copies, $record, $index );
			$who          = '' !== $who ? $who : self::cell( $record, 'email' );
			$copy_state   = self::state( self::cell( $copies, 'program' ), $tracks );
			$record_state = self::state( self::cell( $record, 'program' ), $tracks );
			$stamp        = get_user_meta( $id, WPCPM_Students_Sync::META_PENDING, true );

			// The students sync stamps an account whose Students row says Pending graduation while the report row, which
			// the program row is read from, still names the track: the site shows the wait from that stamp.
			if ( WPCPM_Enrollment_States::ENROLLED === $copy_state && is_array( $stamp ) && ! empty( $stamp['at'] ) ) {
				$copy_state = WPCPM_Enrollment_States::PENDING;
			}

			self::tally( $work['counts']['compared_by_state']['copies'], $copy_state );
			self::tally( $work['counts']['compared_by_state']['record'], $record_state );

			$pending = WPCPM_Enrollment_States::PENDING === $record_state && WPCPM_Enrollment_States::ENROLLED === $copy_state;

			if ( $pending ) {
				++$work['counts']['pending_not_shown'];
				$work['rows'][] = self::row( self::CASE_PENDING, false, $who, $records, __( 'Airtable says this student waits for graduation and the site does not show it yet. After the move the site follows the Airtable row.', 'wpcredits-program-manager' ) );
			}

			$diffs = self::program_diffs( $copies, $record, $copy_state, $record_state, $pending );

			if ( isset( $diffs['institution'] ) ) {
				$copy_school   = self::text( get_user_meta( $id, self::KEY_INSTITUTION, true ) );
				$record_school = self::cell( $keys, self::KEY_INSTITUTION );

				if ( '' !== $copy_school && $copy_school === $record_school ) {
					// One school by its ID, under two names: the name was read at two times.
					++$work['counts']['school_renamed'];
					unset( $diffs['institution'] );
				}
			}

			$card  = get_user_meta( $id, self::KEY_MENTOR, true );
			$mine  = isset( $keys[ self::KEY_MENTOR ] ) && is_array( $keys[ self::KEY_MENTOR ] ) ? $keys[ self::KEY_MENTOR ] : array();
			$cards = self::card_diffs( is_array( $card ) ? $card : array(), $mine );

			// A mentor record with no name of its own: today's site and the site after the move show the profile's
			// name, which this card, built without the profile cache, does not hold (round 2, point 3).
			if ( isset( $cards['mentor.name'] ) && '' !== self::cell( $mine, 'record_id' ) && '' === self::cell( $mine, 'name' ) ) {
				++$work['counts']['mentor_name_from_profile'];
				unset( $cards['mentor.name'] );
			}

			$diffs = array_merge( $diffs, $cards );

			$airtable = isset( $index['airtable'][ self::cell( $record, 'record_id' ) ] ) ? $index['airtable'][ self::cell( $record, 'record_id' ) ] : array();
			$two_rows = '' !== self::cell( $airtable, 'students' ) && '' !== self::cell( $airtable, 'reports' );

			// Whose each side of the card is, as this fill read it: the privacy tools go by these keys alone, since the
			// card is rewritten after the fill (fix 11).
			$card_keys = array(
				'copies' => self::cell( $card, 'record_id' ),
				'record' => self::cell( $mine, 'record_id' ),
			);

			foreach ( $diffs as $field => $pair ) {
				$sides_of = 0 === strpos( (string) $field, 'mentor.' ) ? $card_keys : array();

				self::diff( $work, 'student:' . $id, $field, $pair[0], $pair[1], true, $field, 'student', $who, $records, $two_rows, $sides_of );
			}
		}

		self::record_only( $work, $ids, $index );
	}

	/**
	 * The Airtable rows of a student's comparison: the followed enrollment's Students row and Students Reports row,
	 * else the copy's and the record's keys.
	 *
	 * @param array $copies The copies' program row.
	 * @param array $record The record's program row.
	 * @param array $index  `index()`.
	 * @return string[]
	 */
	private static function student_records( array $copies, array $record, array $index ): array {
		$key      = self::cell( $record, 'record_id' );
		$airtable = isset( $index['airtable'][ $key ] ) ? $index['airtable'][ $key ] : array();
		$ids      = array( self::cell( $airtable, 'students' ), self::cell( $airtable, 'reports' ) );

		if ( array() === array_filter( $ids, array( self::class, 'filled' ) ) ) {
			$ids = array( self::cell( $copies, 'record_id' ), $key );
		}

		return array_values( array_unique( array_filter( $ids, array( self::class, 'filled' ) ) ) );
	}

	/**
	 * The accounts only the record would give a program row: the authors of live enrollments that hold no copy,
	 * counted by the state of the enrollment each would follow first (the current one, else the newest), with no row.
	 * Who counts as a student once the record decides is release 2's (item 114).
	 *
	 * @param array $work  The comparison being built.
	 * @param int[] $ids   The accounts that hold a copy.
	 * @param array $index `index()`.
	 */
	private static function record_only( array &$work, array $ids, array $index ) {
		$held   = array_flip( $ids );
		$chosen = array();

		foreach ( $index['rows'] as $row ) {
			$user_id = (int) $row['user_id'];

			if ( $user_id <= 0 || isset( $held[ $user_id ] ) ) {
				continue;
			}

			$current = WPCPM_Enrollment_States::is_current( (string) $row['state'] );
			$before  = isset( $chosen[ $user_id ] ) ? $chosen[ $user_id ] : null;

			if ( null === $before || ( $current && ! $before['current'] ) || ( $current === $before['current'] && strcmp( (string) $row['start'], $before['start'] ) > 0 ) ) {
				$chosen[ $user_id ] = array(
					'current' => $current,
					'start'   => (string) $row['start'],
					'state'   => (string) $row['state'],
				);
			}
		}

		foreach ( $chosen as $one ) {
			++$work['counts']['record_only'];
			self::tally( $work['counts']['record_only_by_state'], $one['state'] );
		}
	}

	/**
	 * The program row's compared fields that differ.
	 *
	 * @param array  $copies       The copies' row.
	 * @param array  $record       The record's row.
	 * @param string $copy_state   The copies' status as a state.
	 * @param string $record_state The record's status as a state.
	 * @param bool   $pending      Whether the record's wait for graduation is listed as a case of its own.
	 * @return array Field => array( copies, record ).
	 */
	private static function program_diffs( array $copies, array $record, $copy_state, $record_state, $pending ): array {
		$diffs = array();

		if ( self::cell( $copies, 'name' ) !== self::cell( $record, 'name' ) ) {
			$diffs['name'] = array( self::cell( $copies, 'name' ), self::cell( $record, 'name' ) );
		}

		if ( strtolower( self::cell( $copies, 'email' ) ) !== strtolower( self::cell( $record, 'email' ) ) ) {
			$diffs['email'] = array( self::cell( $copies, 'email' ), self::cell( $record, 'email' ) );
		}

		if ( ! $pending && $copy_state !== $record_state ) {
			$diffs['status'] = array( $copy_state, $record_state );
		} elseif ( WPCPM_Enrollment_States::ENROLLED === $copy_state && WPCPM_Enrollment_States::ENROLLED === $record_state && self::cell( $copies, 'program' ) !== self::cell( $record, 'program' ) ) {
			// One state, Enrolled: the status words are the track's.
			$diffs['track'] = array( self::cell( $copies, 'program' ), self::cell( $record, 'program' ) );
		}

		foreach ( array( 'start', 'end', 'institution', 'hours' ) as $key ) {
			if ( self::cell( $copies, $key ) !== self::cell( $record, $key ) ) {
				$diffs[ $key ] = array( self::cell( $copies, $key ), self::cell( $record, $key ) );
			}
		}

		return $diffs;
	}

	/**
	 * The mentor card's compared fields that differ: its record ID, name, address (lowercased) and username.
	 *
	 * @param array $copies The copies' card, `array()` for none.
	 * @param array $record The record's card, `array()` for none.
	 * @return array Field => array( copies, record ).
	 */
	private static function card_diffs( array $copies, array $record ): array {
		$diffs = array();

		foreach ( array( 'record_id', 'name', 'email', 'username' ) as $key ) {
			$copy = self::cell( $copies, $key );
			$rec  = self::cell( $record, $key );

			if ( 'email' === $key ? strtolower( $copy ) !== strtolower( $rec ) : $copy !== $rec ) {
				$diffs[ 'mentor.' . $key ] = array( $copy, $rec );
			}
		}

		return $diffs;
	}

	/**
	 * Every school's roster: rows paired by the Students row they came from, across the schools, the copies filtered
	 * as every reader filters them today.
	 *
	 * The schools are those the copies' counts name (`write_all()` keeps one entry for every school it wrote rows
	 * for) and those the record files rows under; each school's copy is one option read.
	 *
	 * **A pair is named by its Students ID.** The copies file a row by its Students record ID; the record files one
	 * row per enrollment, by the enrollment's key. A record row is paired by the Students ID its enrollment stores,
	 * read from the enrollment and not from the row (by its own key for an enrollment with no Students row), so a
	 * pair and its differences are named as they were while the record filed its rows by Students ID too.
	 *
	 * **Two enrollments from one Students row** (a second program the base made by switching that row): the base's
	 * row shows one of them, at one school and in one state. It is paired with the record row on that school and in
	 * that state, else on that school, else in that state; of rows alike, and with no base row, the current one, then
	 * the later start, then the newer post (`paired_row()`). When the base's row is paired with one of them, every
	 * other row of that Students row is a row only the record shows, named by its enrollment's key, and good to know
	 * (`second_enrollment`), not blocking: the Students table holds one program per row, so nothing in Airtable can be
	 * corrected. A record the plan names in a `two_posts` row (a stale post, which an Administrator removes) is carried
	 * by that row alone: no row, no answer and no count here. A row only the record shows for any other reason still
	 * blocks, each row of a Students row the base holds no row of among them.
	 *
	 * @param array $work        The comparison being built.
	 * @param array $index       `index()`: each live enrollment's Airtable IDs and list view row.
	 * @param array $disagreeing Students record IDs the plan lists as `status_disagree` => true.
	 * @param array $stale       The records' keys the plan names in its `two_posts` rows => true.
	 */
	private static function compare_rosters( array &$work, array $index, array $disagreeing, array $stale = array() ) {
		$tracks  = self::track_statuses();
		$rosters = WPCPM_People_Views::rosters();
		$schools = array();

		foreach ( array_merge( array_keys( WPCPM_Roster_Index::counts()['institutions'] ), array_keys( $rosters['by_institution'] ) ) as $school ) {
			if ( WPCPM_Mentors_Sync::is_record_id( $school ) ) {
				$schools[ trim( (string) $school ) ] = true;
			}
		}

		$copies = array();
		$found  = array();

		foreach ( array_keys( $schools ) as $school ) {
			foreach ( WPCPM_Roster_Index::rows( $school ) as $key => $row ) {
				self::file_row( $copies, $school, $key, $row, true );
			}

			foreach ( isset( $rosters['by_institution'][ $school ] ) ? $rosters['by_institution'][ $school ] : array() as $key => $row ) {
				self::file_record_row( $found, $index, $school, $key, $row );
			}
		}

		foreach ( WPCPM_Roster_Index::unlinked() as $key => $row ) {
			self::file_row( $copies, '', $key, $row, true );
		}

		foreach ( $rosters['unlinked'] as $key => $row ) {
			self::file_record_row( $found, $index, '', $key, $row );
		}

		// One record row per Students ID is paired; the others are rows only the record shows.
		$record = array();
		$extra  = array();

		foreach ( $found as $rid => $rows ) {
			$rid  = (string) $rid;
			$pick = self::paired_row( $rows, isset( $copies[ $rid ] ) ? $copies[ $rid ] : null, $index, $tracks );

			$record[ $rid ] = $rows[ $pick ];
			unset( $rows[ $pick ] );

			foreach ( $rows as $rec ) {
				$extra[] = array( $rid, $rec, isset( $copies[ $rid ] ) );
			}
		}

		$work['counts']['answers_compared'] += count( $schools );

		// Which mentor each Students Reports row is on the copies' lists of, read once, for the first row whose
		// mentor's name differs.
		$listed = null;
		$names  = null;

		foreach ( array_keys( $copies + $record ) as $rid ) {
			$rid  = (string) $rid;
			$copy = isset( $copies[ $rid ] ) ? $copies[ $rid ] : null;
			$rec  = isset( $record[ $rid ] ) ? $record[ $rid ] : null;

			// Shown to no school on either side: nobody reads the row as a school's.
			if ( ( null === $copy || '' === $copy['school'] ) && ( null === $rec || '' === $rec['school'] ) ) {
				++$work['counts']['unlinked_not_compared'];
				continue;
			}

			$school  = null !== $copy && '' !== $copy['school'] ? $copy['school'] : $rec['school'];
			$reports = array_filter( array( null !== $rec ? self::first( $rec['row'], 'reports' ) : '', null !== $copy ? self::first( $copy['row'], 'reports' ) : '' ), array( self::class, 'filled' ) );
			$records = array_values( array_unique( array_merge( array( $school, $rid ), $reports ) ) );

			if ( null === $copy || null === $rec ) {
				++$work['counts'][ null === $rec ? 'rows_copies_only' : 'rows_record_only' ];
				self::diff( $work, 'institution:' . $school, 'row:' . $rid, null === $copy ? '' : $rid, null === $rec ? '' : $rid, true, 'row', 'school', '', $records, false );
				continue;
			}

			if ( self::mentor_name_differs( $copy['row'], $rec['row'] ) ) {
				if ( null === $listed ) {
					$listed = self::copies_listed();
					$names  = self::copies_card_names();
				}

				$copy['mentor'] = self::copies_mentor( $copy['row'], $found[ $rid ], $listed, $names );
			}

			self::pair_diffs( $work, $copy, $rec, $rid, isset( $disagreeing[ $rid ] ), $tracks, $school, $records );
		}

		// Another enrollment of a Students row: a row only the record shows, named by its enrollment's key, with the
		// Students row and its own Students Reports row among its records. When the base's row is paired with one of
		// that Students row's enrollments, the others are second enrollments: the Students table holds one program per
		// row, so nothing in Airtable can be corrected, and each is good to know, never blocking. With no base row
		// there is no row of Airtable to be one more than: each blocks as any row on one side only. A stale post the
		// plan names in a `two_posts` row is that row's alone, which blocks with its own remedy: Airtable is right.
		foreach ( $extra as $pair ) {
			list( $rid, $rec, $based ) = $pair;

			if ( isset( $stale[ $rec['key'] ] ) ) {
				continue;
			}

			if ( '' === $rec['school'] ) {
				++$work['counts']['unlinked_not_compared'];
				continue;
			}

			$not_empty = static function ( $piece ) {
				return '' !== (string) $piece;
			};

			$own     = $rec['key'];
			$records = array_values( array_unique( array_filter( array( $rec['school'], $rid, self::first( $rec['row'], 'reports' ) ), $not_empty ) ) );

			++$work['counts']['rows_record_only'];
			self::diff( $work, 'institution:' . $rec['school'], 'row:' . $own, '', $own, ! $based, 'row', 'school', '', $records, false );

			if ( $based ) {
				$work['rows'][] = self::row( self::CASE_SECOND_ENROLLMENT, false, '', $records, __( 'This Students row has a second enrollment at this school on the site, so the roster shows one more row than Airtable. Nothing needs correcting.', 'wpcredits-program-manager' ) );
			}
		}
	}

	/**
	 * One roster pair's differences.
	 *
	 * @param array    $work     The comparison being built.
	 * @param array    $copy     Today's side: `school`, `row`, and `mentor` (`copies_mentor()`) when the mentor's
	 *                           name differs.
	 * @param array    $rec      The record's side: `school`, `row`, `key` and `mentor` (`file_record_row()`).
	 * @param string   $rid      The Students record ID.
	 * @param bool     $disagree Whether the plan lists the pair as `status_disagree`.
	 * @param string[] $tracks   The live tracks' statuses.
	 * @param string   $school   The school whose roster shows the row today.
	 * @param string[] $records  The school, the Students row and the Students Reports row.
	 */
	private static function pair_diffs( array &$work, array $copy, array $rec, $rid, $disagree, array $tracks, $school, array $records ) {
		$c       = $copy['row'];
		$r       = $rec['row'];
		$subject = 'institution:' . $school;
		$two     = count( $records ) > 2; // The school, the Students row, and a Students Reports row.
		$add     = static function ( $field, $copies, $record, $blocks, $word, array $keys = array() ) use ( &$work, $subject, $rid, $records, $two ) {
			self::diff( $work, $subject, $field . ':' . $rid, $copies, $record, $blocks, $word, 'school', '', $records, $two, $keys );
		};

		if ( $copy['school'] !== $rec['school'] ) {
			++$work['counts']['school_differs'];
			$add( 'institution', $copy['school'], $rec['school'], true, 'institution' );
		}

		if ( self::cell( $c, 'tutor' ) !== self::cell( $r, 'tutor' ) ) {
			++$work['counts']['tutor_differs'];
			$add( 'tutor', self::cell( $c, 'tutor' ), self::cell( $r, 'tutor' ), true, 'tutor' );
		}

		$dates = false;

		foreach ( array( 'start', 'end' ) as $key ) {
			if ( self::cell( $c, $key ) !== self::cell( $r, $key ) ) {
				$add( $key, self::cell( $c, $key ), self::cell( $r, $key ), true, 'dates' );
				$dates = true;
			}
		}

		if ( $dates ) {
			++$work['counts']['dates_differ'];
		}

		// Counted, not blocking: each view reads its own row for these (item 69).
		$counted = array(
			'name'     => 'name_differs',
			'username' => 'username_differs',
		);

		foreach ( $counted as $key => $count ) {
			if ( self::cell( $c, $key ) !== self::cell( $r, $key ) ) {
				++$work['counts'][ $count ];
				$add( $key, self::cell( $c, $key ), self::cell( $r, $key ), false, $key );
			}
		}

		if ( ! $disagree ) {
			$copy_state   = self::state( self::cell( $c, 'status' ), $tracks );
			$record_state = self::state( self::cell( $r, 'status' ), $tracks );

			if ( $copy_state !== $record_state ) {
				++$work['counts']['status_differs'];
				$add( 'status', $copy_state, $record_state, false, 'status' );
			}
		}

		if ( strtolower( self::cell( $c, 'email_key' ) ) !== strtolower( self::cell( $r, 'email_key' ) ) ) {
			++$work['counts']['email_differs'];
			$add( 'email_key', self::cell( $c, 'email_key' ), self::cell( $r, 'email_key' ), false, 'email' );
		}

		// Whose each side is, as this fill read it (fix 11): today's row's mentor, the paired enrollment's mentor, and
		// that enrollment's key. The privacy tools go by these alone, never by a name or by today's lists.
		if ( self::mentor_name_differs( $c, $r ) ) {
			++$work['counts']['mentor_name_differs'];
			$add(
				'mentor_name',
				self::cell( $c, 'mentor_name' ),
				self::cell( $r, 'mentor_name' ),
				false,
				'mentor_name',
				array(
					'copies'     => self::cell( $copy, 'mentor' ),
					'record'     => self::cell( $rec, 'mentor' ),
					'enrollment' => self::cell( $rec, 'key' ),
				)
			);
		}

		if ( self::first( $c, 'reports' ) !== self::first( $r, 'reports' ) ) {
			++$work['counts']['reports_differs'];
			$add( 'reports', self::first( $c, 'reports' ), self::first( $r, 'reports' ), false, 'reports' );
		}

		if ( ! empty( $c['has_mentor'] ) !== ! empty( $r['has_mentor'] ) ) {
			++$work['counts']['mentor_link_differs'];
			$work['rows'][] = self::row(
				self::CASE_MENTOR_LINK,
				false,
				'' !== self::cell( $r, 'email' ) ? self::cell( $r, 'email' ) : self::cell( $c, 'email' ),
				array_values( array_diff( $records, array( $school ) ) ),
				__( 'The Students row\'s Mentor link and the Students Reports row disagree on whether a mentor is assigned. The record follows the Students Reports row; make the two rows agree in Airtable.', 'wpcredits-program-manager' )
			);
		}
	}

	/**
	 * Every mentor, the two sides paired by key, then the accounts left on one side alone paired by account.
	 *
	 * @param array $work  The comparison being built.
	 * @param array $index `index()`.
	 */
	private static function compare_mentors( array &$work, array $index ) {
		$copies   = array();
		$record   = array();
		$skipped  = array();
		$accounts = array(); // `k:<key>` or `u:<account>` => array( 'c' => a copies row, 'r' => a record row, 'by_key' => bool ).

		foreach ( WPCPM_People::mentors( '', WPCPM_People::SOURCE_COPIES ) as $row ) {
			if ( isset( $copies[ $row['key'] ] ) ) {
				// A second account on one stamp: the first is the one the site uses today.
				++$work['counts']['mentors_shared_stamp'];
				continue;
			}

			if ( '' === self::text( get_user_meta( (int) $row['user_id'], WPCPM_Mentors_Sync::META_ACTIVE, true ) ) ) {
				// No Active flag at all: the mentors sync has not read this account; nothing of it is today's.
				++$work['counts']['mentors_not_read_today'];
				$skipped[ $row['key'] ] = true;
				continue;
			}

			$copies[ $row['key'] ] = $row;
		}

		foreach ( WPCPM_People::mentors( '', WPCPM_People::SOURCE_RECORD ) as $row ) {
			if ( ! isset( $record[ $row['key'] ] ) && ! isset( $skipped[ $row['key'] ] ) ) {
				$record[ $row['key'] ] = $row;
			}
		}

		foreach ( $copies as $key => $row ) {
			if ( isset( $record[ $key ] ) ) {
				$accounts[ 'k:' . $key ] = array(
					'c'      => $row,
					'r'      => $record[ $key ],
					'by_key' => true,
				);
				unset( $record[ $key ] );
				continue;
			}

			$accounts[ 'u:' . $row['user_id'] ]['c'] = $row;
		}

		foreach ( $record as $row ) {
			if ( (int) $row['user_id'] <= 0 ) {
				++$work['counts']['mentors_no_account'];
				continue;
			}

			$accounts[ 'u:' . $row['user_id'] ]['r'] = $row;
		}

		foreach ( $accounts as $pair ) {
			self::compare_mentor( $work, isset( $pair['c'] ) ? $pair['c'] : null, isset( $pair['r'] ) ? $pair['r'] : null, ! empty( $pair['by_key'] ), $index['resolve'] );
		}
	}

	/**
	 * One mentor account's differences.
	 *
	 * @param array      $work    The comparison being built.
	 * @param array|null $c       The copies' row, null for none.
	 * @param array|null $r       The record's row, null for none.
	 * @param bool       $by_key  Whether the two were paired by their key.
	 * @param callable   $resolve A copy's key to the enrollment's own key.
	 */
	private static function compare_mentor( array &$work, $c, $r, $by_key, $resolve ) {
		$user_id = (int) ( null !== $c ? $c['user_id'] : $r['user_id'] );
		$diffs   = array();

		++$work['counts']['answers_compared'];

		if ( ! $by_key ) {
			$diffs['key'] = array( null !== $c ? $c['key'] : '', null !== $r ? $r['key'] : '' );
		} elseif ( (int) $c['user_id'] !== (int) $r['user_id'] ) {
			$diffs['user_id'] = array( (int) $c['user_id'], (int) $r['user_id'] );
		}

		if ( null !== $c && null !== $r ) {
			if ( $c['state'] !== $r['state'] ) {
				$diffs['state'] = array( $c['state'], $r['state'] );
			}

			if ( strtolower( self::text( $c['email'] ) ) !== strtolower( self::text( $r['email'] ) ) ) {
				$diffs['email'] = array( $c['email'], $r['email'] );
			}
		}

		// The lists, compared whatever the state: an inactive mentor holds none on either side (item 85).
		$copy_list   = self::list_of( WPCPM_People::mentees_of( $user_id, WPCPM_People::SOURCE_COPIES ), $resolve );
		$record_list = self::list_of( WPCPM_People::mentees_of( $user_id, WPCPM_People::SOURCE_RECORD ), null );

		// One difference per student: a key on one side only, or a past flag that differs (round 2, point 1), so a
		// change to one student and then to another of the same mentor are two first sightings, not one that lasted.
		foreach ( array_keys( $copy_list + $record_list ) as $key ) {
			$copy = isset( $copy_list[ $key ] ) ? ( $copy_list[ $key ] ? 'past' : 'current' ) : '';
			$rec  = isset( $record_list[ $key ] ) ? ( $record_list[ $key ] ? 'past' : 'current' ) : '';

			if ( $copy !== $rec ) {
				$diffs[ 'mentees:' . $key ] = array( $copy, $rec );
			}
		}

		$lists_agree = $copy_list === $record_list;

		if ( null !== $c && null === $r ) {
			// No live record: the record would write no counts for the account.
			++$work['counts']['mentor_counts_no_record'];
		} elseif ( null !== $c && WPCPM_Mentor_Records::ACTIVE === $c['state'] ) {
			$counts   = self::record_counts( WPCPM_People_Views::mentees_for( $r['key'] ) );
			$sides_of = array(
				'mentee_count'      => array( WPCPM_Mentors_Sync::META_COUNT, $counts['current'] ),
				'mentee_past_count' => array( WPCPM_Mentors_Sync::META_PAST_COUNT, $counts['past'] ),
			);

			foreach ( $sides_of as $field => $sides ) {
				$copy = (int) get_user_meta( $user_id, $sides[0], true );

				if ( $copy === $sides[1] ) {
					continue;
				}

				if ( $lists_agree ) {
					$diffs[ $field ] = array( $copy, $sides[1] );
				} else {
					// While the lists differ, a count that differs only restates them: counted with the list's.
					++$work['counts']['mentee_counts_with_list'];
				}
			}
		} elseif ( null !== $c ) {
			// Today's sync writes the counts of active mentors only (`phase_assign()`): an inactive one's are stale.
			++$work['counts']['mentor_counts_not_read_today'];
		}

		$keys = array_values( array_unique( array_filter( array( null !== $c ? $c['key'] : '', null !== $r ? $r['key'] : '' ), array( self::class, 'filled' ) ) ) );
		$who  = self::text( null !== $c && '' !== self::text( $c['email'] ) ? $c['email'] : ( null !== $r ? $r['email'] : '' ) );

		foreach ( $diffs as $field => $values ) {
			$word = 0 === strpos( $field, 'mentees:' ) ? 'mentees' : $field;

			self::diff( $work, 'mentor:' . $user_id, $field, $values[0], $values[1], true, $word, 'mentor', $who, $keys, false );
		}
	}

	/**
	 * Keep one difference found by a comparison, for `finish()`.
	 *
	 * @param array    $work    The comparison being built.
	 * @param string   $subject `student:<ID>`, `mentor:<ID>` or `institution:<record ID>`.
	 * @param string   $field   The field, as `answers` names it.
	 * @param mixed    $copies  What the site shows today.
	 * @param mixed    $record  What the record holds.
	 * @param bool     $blocks  Whether it blocks the move (once seen twice, in a fill of one group).
	 * @param string   $word    The field's key in the sentence's words.
	 * @param string   $kind    `student`, `mentor` or `school`.
	 * @param string   $who     The subject's address, or ''.
	 * @param string[] $records  The subject's Airtable rows for this field.
	 * @param bool     $two_rows Whether the subject holds both a Students row and a Students Reports row, so a
	 *                           difference of the start, the end, the school or the tutor is the two rows disagreeing.
	 * @param string[] $keys     Whose each side is, as this fill read it, for a mentor's answer; array() for others.
	 */
	private static function diff( array &$work, $subject, $field, $copies, $record, $blocks, $word, $kind, $who, array $records, $two_rows, array $keys = array() ) {
		$work['diffs'][] = array(
			'keys'     => $keys,
			'two_rows' => (bool) $two_rows,
			'subject'  => $subject,
			'field'    => $field,
			'copies'   => $copies,
			'record'   => $record,
			'blocks'   => (bool) $blocks,
			'word'     => $word,
			'kind'     => $kind,
			'who'      => $who,
			'records'  => $records,
		);
	}

	/**
	 * A group's part from its comparison: every difference in `answers` with its first sighting, and one
	 * `answers_differ` row per subject for the fields that block now.
	 *
	 * A blocking difference blocks now in a fill of both groups, and in a fill of one group when the stored part
	 * already holds a sighting of it (same subject, same field) older than this fill's start; else it is a first
	 * sighting, counted `seen_once`. The first sighting's time is kept while the difference lasts.
	 *
	 * @param array  $work     The comparison.
	 * @param array  $previous The stored part's answers.
	 * @param int    $started  This fill's start.
	 * @param bool   $both     Whether the fill holds both groups.
	 * @param string $group    The group.
	 * @return array The part: `answers`, `rows`, `counts`.
	 */
	private static function finish( array $work, array $previous, $started, $both, $group ): array {
		$seen = array();

		foreach ( $previous as $answer ) {
			if ( is_array( $answer ) && isset( $answer['subject'], $answer['field'], $answer['first_seen'] ) ) {
				$seen[ $answer['subject'] . "\n" . $answer['field'] ] = (int) $answer['first_seen'];
			}
		}

		$answers  = array();
		$subjects = array();

		foreach ( $work['diffs'] as $diff ) {
			$key   = $diff['subject'] . "\n" . $diff['field'];
			$first = isset( $seen[ $key ] ) ? $seen[ $key ] : (int) $started;

			$answer = array(
				'subject'    => $diff['subject'],
				'field'      => $diff['field'],
				'copies'     => $diff['copies'],
				'record'     => $diff['record'],
				'first_seen' => $first,
			);

			if ( ! empty( $diff['keys'] ) ) {
				$answer['keys'] = $diff['keys'];
			}

			$answers[] = $answer;

			if ( ! $diff['blocks'] ) {
				continue;
			}

			if ( ! $both && ! ( isset( $seen[ $key ] ) && $seen[ $key ] < (int) $started ) ) {
				++$work['counts']['seen_once'];
				continue;
			}

			if ( ! isset( $subjects[ $diff['subject'] ] ) ) {
				$subjects[ $diff['subject'] ] = array(
					'kind'    => $diff['kind'],
					'who'     => $diff['who'],
					'records' => array(),
					'words'   => array(),
				);
			}

			$one = &$subjects[ $diff['subject'] ];

			$one['records'] = array_values( array_unique( array_merge( $one['records'], $diff['records'] ) ) );
			$one['words'][] = self::word_of( $diff );

			unset( $one );
		}

		$rows = $work['rows'];

		foreach ( $subjects as $one ) {
			$rows[] = self::row( self::CASE_ANSWERS, true, $one['who'], $one['records'], self::differ_note( $one['kind'], array_values( array_unique( $one['words'] ) ) ) );
		}

		unset( $group );

		return array(
			'compared' => 0,
			'started'  => 0,
			'problems' => array(),
			'rows'     => $rows,
			'answers'  => $answers,
			'counts'   => $work['counts'],
			'flags'    => array(),
		);
	}

	/**
	 * A difference's key in the sentence's words: a field of the two rows on a subject that holds one row alone is
	 * said plainly (`plain:`), and a school's field of the two rows that today's side holds blank is said apart
	 * (`blank:`), since its sentence is another.
	 *
	 * @param array $diff A difference.
	 * @return string
	 */
	private static function word_of( array $diff ): string {
		if ( ! in_array( $diff['word'], self::ROW_FIELDS, true ) ) {
			return $diff['word'];
		}

		if ( ! $diff['two_rows'] ) {
			return 'plain:' . $diff['word'];
		}

		return 'school' === $diff['kind'] && '' === self::text( $diff['copies'] ) ? 'blank:' . $diff['word'] : $diff['word'];
	}

	/**
	 * A report from its stored parts: the problems (each group's plan rows, then each group's rows, then each group's
	 * flags), the answers and the counts, with `answers_differ` and `by_case` counted over the problems.
	 *
	 * @param array $stored `built`, `fill`, `compared`, `parts`, `files`.
	 * @return array The report.
	 */
	private static function assemble( array $stored ): array {
		$problems = array();
		$answers  = array();
		$counts   = array();
		$parts    = isset( $stored['parts'] ) && is_array( $stored['parts'] ) ? $stored['parts'] : array();

		foreach ( array( 'problems', 'rows', 'flags' ) as $kind ) {
			foreach ( array_keys( self::GROUP_TABLES ) as $group ) {
				$problems = array_merge( $problems, isset( $parts[ $group ][ $kind ] ) && is_array( $parts[ $group ][ $kind ] ) ? $parts[ $group ][ $kind ] : array() );
			}
		}

		foreach ( array_keys( self::GROUP_TABLES ) as $group ) {
			$answers = array_merge( $answers, isset( $parts[ $group ]['answers'] ) && is_array( $parts[ $group ]['answers'] ) ? $parts[ $group ]['answers'] : array() );

			foreach ( isset( $parts[ $group ]['counts'] ) && is_array( $parts[ $group ]['counts'] ) ? $parts[ $group ]['counts'] : array() as $key => $value ) {
				$counts[ $key ] = isset( $counts[ $key ] ) && is_int( $counts[ $key ] ) && is_int( $value ) ? $counts[ $key ] + $value : $value;
			}
		}

		$counts['answers_differ'] = 0;
		$counts['by_case']        = array();

		foreach ( $problems as $row ) {
			$case = (string) $row['case'];

			if ( ! isset( $counts['by_case'][ $case ] ) ) {
				$counts['by_case'][ $case ] = array(
					'blocking'     => 0,
					'good_to_know' => 0,
				);
			}

			++$counts['by_case'][ $case ][ empty( $row['blocks'] ) ? 'good_to_know' : 'blocking' ];

			if ( self::CASE_ANSWERS === $case ) {
				++$counts['answers_differ'];
			}
		}

		return array(
			'built'    => isset( $stored['built'] ) ? (int) $stored['built'] : 0,
			'fill'     => isset( $stored['fill'] ) && is_array( $stored['fill'] ) ? $stored['fill'] : array(),
			'compared' => isset( $stored['compared'] ) && is_array( $stored['compared'] ) ? $stored['compared'] : array(),
			'parts'    => $parts,
			'problems' => $problems,
			'answers'  => $answers,
			'files'    => isset( $stored['files'] ) && is_array( $stored['files'] ) ? $stored['files'] : array(),
			'counts'   => $counts,
		);
	}

	/**
	 * The stored report as the option holds it, `array()` for none (or a value that is no report).
	 *
	 * @return array
	 */
	private static function stored(): array {
		$stored = get_option( self::OPT, array() );

		return is_array( $stored ) && isset( $stored['built'], $stored['parts'] ) && is_array( $stored['parts'] ) ? $stored : array();
	}

	/**
	 * One group's stored part, in its full shape; an empty one, never compared, when none is stored.
	 *
	 * @param array  $stored The stored report.
	 * @param string $group  The group.
	 * @return array
	 */
	private static function part_of( array $stored, $group ): array {
		$part = isset( $stored['parts'][ $group ] ) && is_array( $stored['parts'][ $group ] ) ? $stored['parts'][ $group ] : array();

		foreach ( array( 'compared', 'started' ) as $key ) {
			$part[ $key ] = isset( $part[ $key ] ) ? (int) $part[ $key ] : 0;
		}

		foreach ( array( 'problems', 'rows', 'answers', 'counts', 'flags' ) as $key ) {
			$part[ $key ] = isset( $part[ $key ] ) && is_array( $part[ $key ] ) ? $part[ $key ] : array();
		}

		return array(
			'compared' => $part['compared'],
			'started'  => $part['started'],
			'problems' => $part['problems'],
			'rows'     => $part['rows'],
			'answers'  => $part['answers'],
			'counts'   => $part['counts'],
			'flags'    => $part['flags'],
		);
	}

	/**
	 * The newest run row whose groups hold the group and that was not skipped, `array()` for none.
	 *
	 * @param array[] $runs  `WPCPM_People_Fill::runs()`, newest first.
	 * @param string  $group The group.
	 * @return array
	 */
	private static function run_of( array $runs, $group ): array {
		foreach ( $runs as $run ) {
			// A skipped run read nothing (another fill held the lock): it changes nothing in the group's part.
			if ( ! empty( $run['skipped'] ) ) {
				continue;
			}

			if ( isset( $run['groups'] ) && in_array( $group, (array) $run['groups'], true ) ) {
				return $run;
			}
		}

		return array();
	}

	/**
	 * A mentor's list as its keys and past flags, sorted by key, a copy's key resolved first.
	 *
	 * @param array         $rows    The list.
	 * @param callable|null $resolve A copy's key to the enrollment's own key, or null for the record's keys.
	 * @return array<string, bool>
	 */
	private static function list_of( array $rows, $resolve ): array {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$key = self::cell( $row, 'record_id' );

			if ( '' === $key ) {
				continue;
			}

			$out[ null === $resolve ? $key : call_user_func( $resolve, $key ) ] = ! empty( $row['is_past'] );
		}

		ksort( $out, SORT_STRING );

		return $out;
	}

	/**
	 * A list's two counts, as the mentors sync writes them: the rows not past, and the past ones.
	 *
	 * @param array $rows A list.
	 * @return array `current` and `past`.
	 */
	private static function record_counts( array $rows ): array {
		$past = 0;

		foreach ( $rows as $row ) {
			if ( ! empty( $row['is_past'] ) ) {
				++$past;
			}
		}

		return array(
			'current' => count( $rows ) - $past,
			'past'    => $past,
		);
	}

	/**
	 * Every live enrollment, read once a build from the views' one scan (`build_list()`) and each one's fields, which
	 * that scan put in the cache, so no key costs a query.
	 *
	 * `resolve` takes a copy's key to the key of the live enrollment `WPCPM_Enrollments::find_by_key()` finds for it:
	 * by its own key first, then by a Students Reports ID it came from, then by a Students ID, the lowest post first in
	 * each, compared exactly; a key no live enrollment holds stays as it is.
	 *
	 * @return array `rows` (the list view's rows), `airtable` (key => its Airtable IDs), `resolve` (callable).
	 */
	private static function index(): array {
		$maps     = array(
			'own'      => array(),
			'reports'  => array(),
			'students' => array(),
		);
		$airtable = array();
		$rows     = WPCPM_People_Views::build_list()['enrollments'];

		uasort(
			$rows,
			static function ( $a, $b ) {
				return (int) $a['post_id'] - (int) $b['post_id'];
			}
		);

		foreach ( $rows as $key => $row ) {
			$maps['own'][ (string) $key ] = (string) $key;

			$fields                    = WPCPM_Enrollments::get( $row['post_id'] );
			$airtable[ (string) $key ] = is_array( $fields ) && is_array( $fields['airtable'] ) ? $fields['airtable'] : array();

			foreach ( array( 'reports', 'students' ) as $table ) {
				$id = self::cell( $airtable[ (string) $key ], $table );

				if ( '' !== $id && ! isset( $maps[ $table ][ $id ] ) ) {
					$maps[ $table ][ $id ] = (string) $key;
				}
			}
		}

		return array(
			'rows'     => $rows,
			'airtable' => $airtable,
			'resolve'  => static function ( $key ) use ( $maps ) {
				foreach ( $maps as $map ) {
					if ( isset( $map[ $key ] ) ) {
						return $map[ $key ];
					}
				}

				return $key;
			},
		);
	}

	/**
	 * A roster row filed by its Students record ID, with the school whose roster shows it; today's Spam and Duplicated
	 * rows left out, as every reader leaves them out.
	 *
	 * @param array  $rows   Students record ID => `school` and `row`, by reference.
	 * @param string $school The school, '' for the rows with none.
	 * @param mixed  $key    The row's key.
	 * @param mixed  $row    The row.
	 * @param bool   $copy   Whether it is today's side.
	 */
	private static function file_row( array &$rows, $school, $key, $row, $copy ) {
		if ( ! is_array( $row ) ) {
			return;
		}

		if ( $copy && in_array( self::cell( $row, 'status' ), WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
			return;
		}

		$rid = self::text( isset( $row['record_id'] ) ? $row['record_id'] : $key );

		if ( '' !== $rid && ! isset( $rows[ $rid ] ) ) {
			$rows[ $rid ] = array(
				'school' => $school,
				'row'    => $row,
			);
		}
	}

	/**
	 * A record row filed by the Students ID its enrollment stores, read from the enrollment (`index()`), by its own
	 * key for an enrollment with no Students row; with the school whose roster shows it, the enrollment's key and the
	 * enrollment's mentor key. Every row of one Students ID is kept, in the order met.
	 *
	 * @param array  $found  Students record ID => list of `school`, `row`, `key`, `mentor`, by reference.
	 * @param array  $index  `index()`.
	 * @param string $school The school, '' for the rows with none.
	 * @param mixed  $key    The row's key: its enrollment's key.
	 * @param mixed  $row    The row.
	 */
	private static function file_record_row( array &$found, array $index, $school, $key, $row ) {
		if ( ! is_array( $row ) ) {
			return;
		}

		$own = self::text( isset( $row['record_id'] ) ? $row['record_id'] : $key );

		if ( '' === $own ) {
			return;
		}

		$students = isset( $index['airtable'][ $own ] ) ? self::cell( $index['airtable'][ $own ], 'students' ) : '';
		$rid      = '' !== $students ? $students : $own;

		$found[ $rid ][] = array(
			'school' => $school,
			'row'    => $row,
			'key'    => $own,
			'mentor' => isset( $index['rows'][ $own ] ) ? self::cell( $index['rows'][ $own ], 'mentor' ) : '',
		);
	}

	/**
	 * Whether a roster pair's mentor names differ. The record names a mentor only when the mentor has a live record.
	 *
	 * @param array $c Today's row.
	 * @param array $r The record's row.
	 * @return bool
	 */
	private static function mentor_name_differs( array $c, array $r ): bool {
		return '' !== self::cell( $r, 'mentor_name' ) && self::cell( $c, 'mentor_name' ) !== self::cell( $r, 'mentor_name' );
	}

	/**
	 * Each Students Reports row the copies' mentors lists name, with the key of each mentor whose list names it: the
	 * lists the mentors sync wrote (`WPCPM_People::mentees_of()` from the copies) on the account that carries a mentor
	 * key, the first account of a key alone, and none the sync has not read (as `compare_mentors()` reads them).
	 *
	 * @return array Students Reports ID => mentor key => true.
	 */
	private static function copies_listed(): array {
		$listed = array();
		$seen   = array();

		foreach ( WPCPM_People::mentors( '', WPCPM_People::SOURCE_COPIES ) as $mentor ) {
			$key     = self::cell( $mentor, 'key' );
			$user_id = isset( $mentor['user_id'] ) ? (int) $mentor['user_id'] : 0;

			if ( '' === $key || $user_id <= 0 || isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;

			if ( '' === self::text( get_user_meta( $user_id, WPCPM_Mentors_Sync::META_ACTIVE, true ) ) ) {
				continue;
			}

			foreach ( WPCPM_People::mentees_of( $user_id, WPCPM_People::SOURCE_COPIES ) as $item ) {
				$report = self::cell( $item, 'record_id' );

				if ( '' !== $report ) {
					$listed[ $report ][ $key ] = true;
				}
			}
		}

		return $listed;
	}

	/**
	 * The mentor names the copies' cards carry, by mentor key. The students sync writes a card's mentor name and a
	 * roster row's mentor name from one read of the mentor, so a key that a mentors list alone ties to a roster row
	 * stands only when a card of that key carries the row's name: the lists come from the mentors sync, which may
	 * have read a later assignment than the roster's (fix 11 look, N1). One query, and the meta `compare_students()`
	 * has primed already.
	 *
	 * @return array Mentor key => mentor name => true.
	 */
	private static function copies_card_names(): array {
		$ids   = array();
		$names = array();
		$found = get_users(
			array(
				'number'     => -1,
				'fields'     => 'ID',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One query, once a fill, and only when a roster row's mentor name differs.
					array(
						'key'     => self::KEY_MENTOR,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		foreach ( (array) $found as $row ) {
			$id = WPCPM_Roles::id_of( $row );

			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		if ( ! empty( $ids ) ) {
			update_meta_cache( 'user', $ids );
		}

		foreach ( $ids as $id ) {
			$card = get_user_meta( $id, self::KEY_MENTOR, true );
			$key  = self::cell( $card, 'record_id' );
			$name = self::cell( $card, 'name' );

			if ( '' !== $key && '' !== $name ) {
				$names[ $key ][ $name ] = true;
			}
		}

		return $names;
	}

	/**
	 * The mentor key today's roster row's mentor name is of, as this fill reads the copies, or '' when nothing proves
	 * one. The name is the mentor of a Students Reports row the row joins (the students sync names it so), so each of
	 * the row's Students Reports IDs is tied to the mentor of the account's card, when the account's program row is
	 * that report, and to every mentor whose list names it. One key must tie every report, and nothing else; a report
	 * tied only through a list counts for nothing while the Students row's enrollments name more than one mentor, as a
	 * list then may name an enrollment other than the one the name is of (third look, finding 2), and a key a list alone
	 * ties stands only when a card of that key carries the row's mentor name (fix 11 look, N1).
	 *
	 * @param array   $row    Today's roster row.
	 * @param array[] $found  The record's rows of the Students ID, each with its enrollment's `mentor`.
	 * @param array   $listed `copies_listed()`.
	 * @param array   $names  `copies_card_names()`.
	 * @return string
	 */
	private static function copies_mentor( array $row, array $found, array $listed, array $names ): string {
		$reports = array();

		foreach ( isset( $row['reports'] ) && is_array( $row['reports'] ) ? $row['reports'] : array() as $report ) {
			if ( '' !== self::text( $report ) ) {
				$reports[ self::text( $report ) ] = true;
			}
		}

		if ( array() === $reports ) {
			return '';
		}

		$mentors = array();

		foreach ( $found as $rec ) {
			if ( '' !== self::cell( $rec, 'mentor' ) ) {
				$mentors[ self::cell( $rec, 'mentor' ) ] = true;
			}
		}

		$user_id = (int) self::cell( $row, 'user_id' );
		$card    = $user_id > 0 ? get_user_meta( $user_id, self::KEY_MENTOR, true ) : array();
		$program = $user_id > 0 ? get_user_meta( $user_id, self::KEY_PROGRAM, true ) : array();
		$keys    = array();

		foreach ( array_keys( $reports ) as $report ) {
			$tie = array();

			if ( self::cell( $program, 'record_id' ) === (string) $report && '' !== self::cell( $card, 'record_id' ) ) {
				$tie[ self::cell( $card, 'record_id' ) ] = 'card';
			}

			foreach ( isset( $listed[ $report ] ) ? array_keys( $listed[ $report ] ) : array() as $key ) {
				$tie[ (string) $key ] = isset( $tie[ (string) $key ] ) ? $tie[ (string) $key ] : 'list';
			}

			if ( 1 !== count( $tie ) || ( 'list' === current( $tie ) && count( $mentors ) > 1 ) ) {
				return '';
			}

			if ( 'list' === current( $tie ) && ! isset( $names[ (string) array_keys( $tie )[0] ][ self::cell( $row, 'mentor_name' ) ] ) ) {
				return '';
			}

			$keys[ (string) array_keys( $tie )[0] ] = true;
		}

		return 1 === count( $keys ) ? (string) array_keys( $keys )[0] : '';
	}

	/**
	 * Which of the record rows from one Students row is paired with the base's row: the base's row shows one program,
	 * at one school and in one state. The row on that school and in that state first, then the one on that school,
	 * then the one in that state; of rows alike (the base row's school and state both missing among them), and with no
	 * base row, the current enrollment first, since the base's row shows the program its Students row was last
	 * switched to, then the later start, then the newer post.
	 *
	 * @param array      $rows   The record's rows from that Students row, each `school`, `row`, `key`.
	 * @param array|null $copy   The base's row, `school` and `row`, or null for none.
	 * @param array      $index  `index()`: the list view rows give each enrollment's post.
	 * @param string[]   $tracks The live tracks' statuses.
	 * @return int The index in `$rows` of the row to pair.
	 */
	private static function paired_row( array $rows, $copy, array $index, array $tracks ): int {
		$state = null !== $copy ? self::state( self::cell( $copy['row'], 'status' ), $tracks ) : '';
		$pick  = 0;
		$best  = null;

		foreach ( array_values( $rows ) as $n => $rec ) {
			$own   = self::state( self::cell( $rec['row'], 'status' ), $tracks );
			$rank  = null === $copy ? 0 : ( $rec['school'] === $copy['school'] ? 2 : 0 ) + ( $own === $state ? 1 : 0 );
			$ranks = array(
				$rank,
				WPCPM_Enrollment_States::is_current( $own ) ? 1 : 0,
				self::cell( $rec['row'], 'start' ),
				isset( $index['rows'][ $rec['key'] ]['post_id'] ) ? (int) $index['rows'][ $rec['key'] ]['post_id'] : 0,
			);

			if ( null === $best || self::outranks( $ranks, $best ) ) {
				$best = $ranks;
				$pick = $n;
			}
		}

		return $pick;
	}

	/**
	 * Whether one row's ranking comes before another's, part by part: the rank by the base row's school and state, the
	 * current enrollment, the start (as `Y-m-d`, so the later sorts after), the post.
	 *
	 * @param array $one   `array( rank, current, start, post )`.
	 * @param array $other The same.
	 * @return bool
	 */
	private static function outranks( array $one, array $other ): bool {
		if ( $one[0] !== $other[0] ) {
			return $one[0] > $other[0];
		}

		if ( $one[1] !== $other[1] ) {
			return $one[1] > $other[1];
		}

		$start = strcmp( $one[2], $other[2] );

		if ( 0 !== $start ) {
			return $start > 0;
		}

		return $one[3] > $other[3];
	}

	/**
	 * The plan's problems of one group. A row the fill tagged with its `group` is that group's, whatever its records
	 * name. Without one, and with both groups planned, a row whose every record ID is a Mentors row the plan holds is
	 * the mentors group's and any other the students group's: a fallback only, since a mentors row can name a row the
	 * plan no longer holds (one gone from Airtable).
	 *
	 * @param array    $plan    The plan.
	 * @param string   $group   The group.
	 * @param string[] $in_plan The groups the plan covers.
	 * @return array[]
	 */
	private static function plan_problems( array $plan, $group, array $in_plan ): array {
		$rows    = isset( $plan['problems'] ) && is_array( $plan['problems'] ) ? array_values( array_filter( $plan['problems'], 'is_array' ) ) : array();
		$mentors = isset( $plan['mentors'] ) && is_array( $plan['mentors'] ) ? $plan['mentors'] : array();
		$single  = count( $in_plan ) < 2;

		return array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $group, $mentors, $single ) {
					if ( isset( $row['group'] ) && is_string( $row['group'] ) && isset( self::GROUP_TABLES[ $row['group'] ] ) ) {
						return $row['group'] === $group;
					}

					if ( $single ) {
						return true;
					}

					$records = isset( $row['records'] ) && is_array( $row['records'] ) ? $row['records'] : array();
					$theirs  = array() !== $records && array() === array_diff( array_map( 'strval', $records ), array_map( 'strval', array_keys( $mentors ) ) );

					return 'mentors' === $group ? $theirs : ! $theirs;
				}
			)
		);
	}

	/**
	 * The plan's counts one group owns.
	 *
	 * @param array  $plan  The plan.
	 * @param string $group The group.
	 * @return array
	 */
	private static function plan_counts( array $plan, $group ): array {
		$counts = isset( $plan['counts'] ) && is_array( $plan['counts'] ) ? $plan['counts'] : array();
		$out    = array();

		foreach ( $counts as $key => $value ) {
			if ( in_array( (string) $key, self::MENTOR_COUNTS, true ) === ( 'mentors' === $group ) ) {
				$out[ $key ] = $value;
			}
		}

		return $out;
	}

	/**
	 * The Students record IDs of the pairs the plan lists as `status_disagree`.
	 *
	 * @param array[] $problems The plan's problems.
	 * @return array<string, true>
	 */
	private static function disagreeing( array $problems ): array {
		$out = array();

		foreach ( $problems as $row ) {
			if ( isset( $row['case'], $row['records'] ) && 'status_disagree' === $row['case'] && is_array( $row['records'] ) ) {
				foreach ( $row['records'] as $id ) {
					$out[ (string) $id ] = true;
				}
			}
		}

		return $out;
	}

	/**
	 * The records' keys the plan names in its `two_posts` rows: two live records that hold one enrollment's rows, one
	 * of them stale, which an Administrator removes.
	 *
	 * @param array[] $problems The plan's problems.
	 * @return array<string, true>
	 */
	private static function stale( array $problems ): array {
		$out = array();

		foreach ( $problems as $row ) {
			if ( isset( $row['case'], $row['records'] ) && 'two_posts' === $row['case'] && is_array( $row['records'] ) ) {
				foreach ( $row['records'] as $key ) {
					$out[ (string) $key ] = true;
				}
			}
		}

		return $out;
	}

	/**
	 * A row of the report, in the shape of the fill's problems.
	 *
	 * @param string   $kind    The case.
	 * @param bool     $blocks  Whether it blocks the move.
	 * @param string   $who     An address, or ''.
	 * @param string[] $records Record IDs.
	 * @param string   $note    What differs and what to do.
	 * @return array
	 */
	private static function row( $kind, $blocks, $who, array $records, $note ): array {
		return array(
			'case'    => $kind,
			'blocks'  => (bool) $blocks,
			'who'     => (string) $who,
			'records' => array_values( array_map( 'strval', $records ) ),
			'note'    => (string) $note,
		);
	}

	/**
	 * The sentence of an `answers_differ` row: who sees what, the fields in words, and what to do. The start, the end,
	 * the school and the tutor come from the Students row and the Students Reports row disagreeing (item 69: the
	 * record takes them from the Students row first, the student's program row today from the Students Reports row,
	 * the school's roster today from the Students row), so their sentence says so.
	 *
	 * @param string   $kind   `student`, `mentor` or `school`.
	 * @param string[] $fields The fields' keys in the words, as `word_of()` gives them.
	 * @return string
	 */
	private static function differ_note( $kind, array $fields ): string {
		$words  = array(
			'name'              => __( 'the name', 'wpcredits-program-manager' ),
			'email'             => __( 'the address', 'wpcredits-program-manager' ),
			'status'            => __( 'the status', 'wpcredits-program-manager' ),
			'track'             => __( 'the track', 'wpcredits-program-manager' ),
			'start'             => __( 'the start date', 'wpcredits-program-manager' ),
			'end'               => __( 'the end date', 'wpcredits-program-manager' ),
			'institution'       => __( 'the school', 'wpcredits-program-manager' ),
			'hours'             => __( 'the hours', 'wpcredits-program-manager' ),
			'mentor.record_id'  => __( 'the mentor', 'wpcredits-program-manager' ),
			'mentor.name'       => __( 'the mentor\'s name', 'wpcredits-program-manager' ),
			'mentor.email'      => __( 'the mentor\'s address', 'wpcredits-program-manager' ),
			'mentor.username'   => __( 'the mentor\'s WordPress.org username', 'wpcredits-program-manager' ),
			'key'               => __( 'the mentor record', 'wpcredits-program-manager' ),
			'user_id'           => __( 'the account', 'wpcredits-program-manager' ),
			'state'             => __( 'whether the mentor is active', 'wpcredits-program-manager' ),
			'mentees'           => __( 'the list of students', 'wpcredits-program-manager' ),
			'mentee_count'      => __( 'the count of current students', 'wpcredits-program-manager' ),
			'mentee_past_count' => __( 'the count of past students', 'wpcredits-program-manager' ),
			'row'               => __( 'a row on one side only', 'wpcredits-program-manager' ),
			'tutor'             => __( 'the tutor', 'wpcredits-program-manager' ),
			'dates'             => __( 'the dates', 'wpcredits-program-manager' ),
		);
		$plain  = array();
		$rows   = array();
		$blanks = array();

		foreach ( $fields as $field ) {
			// A field of the two rows on a subject that holds one row alone is said plainly.
			if ( 0 === strpos( $field, 'plain:' ) && isset( $words[ substr( $field, 6 ) ] ) ) {
				$plain[] = $words[ substr( $field, 6 ) ];
				continue;
			}

			// One today's side holds blank has a sentence of its own, naming the blank fields alone.
			if ( 0 === strpos( $field, 'blank:' ) && isset( $words[ substr( $field, 6 ) ] ) ) {
				$blanks[] = $words[ substr( $field, 6 ) ];
				continue;
			}

			if ( isset( $words[ $field ] ) ) {
				if ( 'mentor' !== $kind && in_array( $field, self::ROW_FIELDS, true ) ) {
					$rows[] = $words[ $field ];
				} else {
					$plain[] = $words[ $field ];
				}
			}
		}

		$said = array();

		if ( ! empty( $plain ) ) {
			switch ( $kind ) {
				case 'mentor':
					/* translators: %s: what differs, as "the list of students and the count of current students". */
					$text = __( 'What this mentor sees today and what the record holds differ on %s. Correct the row in Airtable; the next fill compares again.', 'wpcredits-program-manager' );
					break;
				case 'school':
					/* translators: %s: what differs, as "a row on one side only". */
					$text = __( 'What this school sees today and what the record holds differ on %s. Correct the row in Airtable; the next fill compares again.', 'wpcredits-program-manager' );
					break;
				default:
					/* translators: %s: what differs, as "the hours". */
					$text = __( 'What this student sees today and what the record holds differ on %s. Correct the row in Airtable; the next fill compares again.', 'wpcredits-program-manager' );
			}

			$said[] = sprintf( $text, self::listed( array_values( array_unique( $plain ) ) ) );
		}

		if ( ! empty( $blanks ) ) {
			/* translators: %s: what the Students row has none of, as "the dates". */
			$said[] = sprintf( __( 'The Students row has no %s, so the record keeps the Students Reports row\'s, which the school does not see today. Fill in the Students row in Airtable, or make the two rows agree.', 'wpcredits-program-manager' ), preg_replace( '/^the /', '', self::listed( array_values( array_unique( $blanks ) ) ) ) );
		}

		if ( ! empty( $rows ) ) {
			$rows = self::listed( array_values( array_unique( $rows ) ) );

			if ( 'school' !== $kind ) {
				/* translators: %s: what the two rows disagree on, as "the start date". */
				$said[] = sprintf( __( 'The Students row and the Students Reports row disagree on %s: the student sees the Students Reports row\'s today, and the record keeps the Students row\'s. Make the two rows agree in Airtable.', 'wpcredits-program-manager' ), $rows );
			} else {
				/* translators: %s: what the school sees, as "the dates". */
				$said[] = sprintf( __( 'The school sees the Students row\'s %s today, and the record holds others. Make the Students row and the Students Reports row agree in Airtable.', 'wpcredits-program-manager' ), preg_replace( '/^the /', '', $rows ) );
			}
		}

		return implode( ' ', $said );
	}

	/**
	 * Whether a group's newest fill did not read it whole: a table of the group is short, or the fill was not complete
	 * and names no table short (it ended with an error). A skipped run is never the one asked about (`run_of()`).
	 *
	 * @param array  $run   The newest run row that holds the group and was not skipped, `array()` for none.
	 * @param string $group The group.
	 * @return bool
	 */
	private static function short_of( array $run, $group ): bool {
		if ( empty( $run ) ) {
			return false;
		}

		if ( ! empty( $run['complete'] ) ) {
			return false;
		}

		$short = array_map( 'strval', (array) $run['short'] );

		return array() === $short || array() !== array_intersect( self::GROUP_TABLES[ $group ], $short );
	}

	/**
	 * The sentence of a group no complete fill has compared. It speaks of comparing, not of reading: a fill can end
	 * on an error after a whole read (section 11, item 168).
	 *
	 * @param string $group The group.
	 * @return string
	 */
	private static function not_compared_note( $group ): string {
		return 'mentors' === $group
			? __( 'The site was not compared with the record for the mentors: no complete fill has compared them yet. The next complete fill of the mentors compares them.', 'wpcredits-program-manager' )
			: __( 'The site was not compared with the record for the students: no complete fill has compared them yet. The next complete fill of the students compares them.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence of a group whose newest fill did not finish: it names its group, since a group's part is carried
	 * beside another group's newer fill (section 11, item 168), and the group's tables the fill was short of, or all
	 * of them when it ended with an error.
	 *
	 * @param string $group The group.
	 * @param array  $short The run row's `short`.
	 * @return string
	 */
	private static function incomplete_note( $group, array $short ): string {
		$tables = array_values( array_intersect( self::GROUP_TABLES[ $group ], array_map( 'strval', $short ) ) );
		$names  = self::listed( self::table_names( empty( $tables ) ? self::GROUP_TABLES[ $group ] : $tables ) );

		return 'mentors' === $group
			/* translators: %s: the tables, as "Mentors". */
			? sprintf( __( 'The last fill of the mentors did not finish: it ended with an error, or did not read every row of %s. The next complete fill of the mentors compares them again.', 'wpcredits-program-manager' ), $names )
			/* translators: %s: the tables, as "Students Reports". */
			: sprintf( __( 'The last fill of the students did not finish: it ended with an error, or did not read every row of %s. The next complete fill of the students compares them again.', 'wpcredits-program-manager' ), $names );
	}

	/**
	 * The fill's tables by their names in Airtable.
	 *
	 * @param string[] $keys Table keys.
	 * @return string[]
	 */
	private static function table_names( array $keys ): array {
		$names = array(
			'students' => __( 'Students', 'wpcredits-program-manager' ),
			'reports'  => __( 'Students Reports', 'wpcredits-program-manager' ),
			'feedback' => __( 'Feedback', 'wpcredits-program-manager' ),
			'mentors'  => __( 'Mentors', 'wpcredits-program-manager' ),
		);

		return array_values( array_intersect_key( $names, array_flip( $keys ) ) );
	}

	/**
	 * Words as a list: "a", "a and b", "a, b, and c".
	 *
	 * @param string[] $words The words.
	 * @return string
	 */
	private static function listed( array $words ): string {
		$words = array_values( $words );

		if ( count( $words ) < 3 ) {
			/* translators: Between the two items of a list of two. */
			return implode( __( ' and ', 'wpcredits-program-manager' ), $words );
		}

		$last = array_pop( $words );

		/* translators: 1: every item of a list but the last, joined by commas, 2: the last item. */
		return sprintf( __( '%1$s, and %2$s', 'wpcredits-program-manager' ), implode( ', ', $words ), $last );
	}

	/**
	 * The fill's line: when it finished and how it ended, never its error's words.
	 *
	 * @param array $fill The run row.
	 * @return string
	 */
	private static function fill_line( array $fill ): string {
		if ( empty( $fill['finished'] ) ) {
			return __( 'Last fill: none has run yet.', 'wpcredits-program-manager' );
		}

		if ( ! empty( $fill['skipped'] ) ) {
			$how = __( 'skipped, a fill was already running', 'wpcredits-program-manager' );
		} elseif ( ! empty( $fill['complete'] ) ) {
			$how = __( 'complete', 'wpcredits-program-manager' );
		} elseif ( ! empty( $fill['short'] ) ) {
			/* translators: %s: the tables not read whole, as "Students Reports". */
			$how = sprintf( __( 'not complete, short of %s', 'wpcredits-program-manager' ), self::listed( self::table_names( array_map( 'strval', (array) $fill['short'] ) ) ) );
		} else {
			$how = __( 'not complete', 'wpcredits-program-manager' );
		}

		if ( isset( $fill['error'] ) && is_string( $fill['error'] ) && '' !== $fill['error'] ) {
			$how .= __( ', ended with an error', 'wpcredits-program-manager' );
		}

		/* translators: 1: when the fill finished, as "Monday 1 December 2025, 12:00 UTC", 2: how it ended, as "complete". */
		return sprintf( __( 'Last fill: finished %1$s; %2$s.', 'wpcredits-program-manager' ), self::utc( (int) $fill['finished'] ), $how );
	}

	/**
	 * One count as lines of numbers and keys: a number, or a map of the state or case keys this class knows to
	 * numbers, any other key counted under `other`. Nothing a person wrote is ever in a count's line.
	 *
	 * @param string $key   The count's key.
	 * @param mixed  $value Its value.
	 * @return string[]
	 */
	private static function count_lines( $key, $value ): array {
		if ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( $value ) ) ) {
			return array( $key . ': ' . number_format_i18n( (float) $value ) );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		if ( 'compared_by_state' === $key ) {
			$lines = array();

			foreach ( array( 'copies', 'record' ) as $side ) {
				$lines[] = $key . ' ' . $side . ': ' . self::numbers( isset( $value[ $side ] ) && is_array( $value[ $side ] ) ? $value[ $side ] : array(), self::known_states() );
			}

			return $lines;
		}

		if ( 'by_case' === $key ) {
			$lines = array();
			$other = array(
				'blocking'     => 0,
				'good_to_know' => 0,
			);

			foreach ( $value as $case => $split ) {
				if ( ! in_array( (string) $case, self::KNOWN_CASES, true ) ) {
					$other['blocking']     += isset( $split['blocking'] ) ? (int) $split['blocking'] : 0;
					$other['good_to_know'] += isset( $split['good_to_know'] ) ? (int) $split['good_to_know'] : 0;
					continue;
				}

				$lines[] = self::case_line( $key, (string) $case, $split );
			}

			if ( $other['blocking'] + $other['good_to_know'] > 0 ) {
				$lines[] = self::case_line( $key, 'other', $other );
			}

			return $lines;
		}

		return array( $key . ': ' . self::numbers( $value, 'mentors_by_state' === $key ? array( 'active', 'inactive' ) : self::known_states() ) );
	}

	/**
	 * One case's line of the counts.
	 *
	 * @param string $key   The count's key.
	 * @param string $case_key A known case, or `other`.
	 * @param mixed  $split `blocking` and `good_to_know`.
	 * @return string
	 */
	private static function case_line( $key, $case_key, $split ): string {
		return sprintf(
			/* translators: 1: the count's key, 2: a case, 3: how many rows of it block, 4: how many are good to know. */
			__( '%1$s %2$s: %3$s blocking, %4$s good to know', 'wpcredits-program-manager' ),
			$key,
			$case_key,
			number_format_i18n( is_array( $split ) && isset( $split['blocking'] ) ? (int) $split['blocking'] : 0 ),
			number_format_i18n( is_array( $split ) && isset( $split['good_to_know'] ) ? (int) $split['good_to_know'] : 0 )
		);
	}

	/**
	 * The state keys a count may print: the enrollment states, and `none` for a status no state holds.
	 *
	 * @return string[]
	 */
	private static function known_states(): array {
		return array_merge( array_keys( WPCPM_Enrollment_States::states() ), array( 'none' ) );
	}

	/**
	 * A map of known keys to numbers, as text; any other key counted under `other`.
	 *
	 * @param array    $map   Key => number.
	 * @param string[] $known The keys that may be printed.
	 * @return string
	 */
	private static function numbers( array $map, array $known ): string {
		$parts = array();
		$other = 0;

		foreach ( $map as $key => $number ) {
			if ( ! is_scalar( $number ) || ! is_numeric( $number ) ) {
				continue;
			}

			if ( in_array( (string) $key, $known, true ) ) {
				$parts[] = $key . ' ' . number_format_i18n( (float) $number );
			} else {
				$other += (float) $number;
			}
		}

		if ( $other > 0 ) {
			$parts[] = 'other ' . number_format_i18n( $other );
		}

		return empty( $parts ) ? number_format_i18n( 0 ) : implode( ', ', $parts );
	}

	/**
	 * The files' line: listed, stored and failed, every column together; no column's or file's name.
	 *
	 * @param array $files Column => `listed`, `stored`, `failed`.
	 * @return string
	 */
	private static function files_line( array $files ): string {
		$listed = 0;
		$stored = 0;
		$failed = 0;

		foreach ( $files as $column ) {
			$listed += is_array( $column ) && isset( $column['listed'] ) ? (int) $column['listed'] : 0;
			$stored += is_array( $column ) && isset( $column['stored'] ) ? (int) $column['stored'] : 0;
			$failed += is_array( $column ) && isset( $column['failed'] ) && is_array( $column['failed'] ) ? count( $column['failed'] ) : 0;
		}

		/* translators: 1: files listed, 2: files stored, 3: files that failed. */
		return sprintf( __( 'files: %1$s listed, %2$s stored, %3$s failed', 'wpcredits-program-manager' ), number_format_i18n( $listed ), number_format_i18n( $stored ), number_format_i18n( $failed ) );
	}

	/**
	 * A time as a person reads it, with "UTC": "Monday 1 December 2025, 12:00 UTC".
	 *
	 * @param int $time A Unix time.
	 * @return string
	 */
	private static function utc( $time ): string {
		return gmdate( 'l j F Y, H:i', (int) $time ) . ' UTC';
	}

	/**
	 * A report's rows that block, or those that do not.
	 *
	 * @param array|null $report A report; null for the stored one.
	 * @param bool       $blocks Which.
	 * @return array[]
	 */
	private static function split( $report, $blocks ): array {
		$report = is_array( $report ) ? $report : self::read();
		$out    = array();

		foreach ( isset( $report['problems'] ) && is_array( $report['problems'] ) ? $report['problems'] : array() as $row ) {
			if ( is_array( $row ) && empty( $row['blocks'] ) !== $blocks ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * A status as its state, with the live tracks' statuses; '' for one no state holds.
	 *
	 * @param mixed    $status A status.
	 * @param string[] $tracks The live tracks' statuses.
	 * @return string
	 */
	private static function state( $status, array $tracks ): string {
		return WPCPM_Enrollment_States::from_airtable( self::text( $status ), $tracks );
	}

	/**
	 * Count one state.
	 *
	 * @param array  $counts State => n, by reference.
	 * @param string $state  A state, '' for none.
	 */
	private static function tally( array &$counts, $state ) {
		$state            = '' === $state ? 'none' : $state;
		$counts[ $state ] = isset( $counts[ $state ] ) ? $counts[ $state ] + 1 : 1;
	}

	/**
	 * The live tracks' statuses, as strings (plan section 11, item 9).
	 *
	 * @return string[]
	 */
	private static function track_statuses(): array {
		return array_map( 'strval', array_keys( WPCPM_Tracks::live() ) );
	}

	/**
	 * The first entry of a row's list, as text.
	 *
	 * @param array  $row A row.
	 * @param string $key The list's key.
	 * @return string
	 */
	private static function first( array $row, $key ): string {
		$items = isset( $row[ $key ] ) && is_array( $row[ $key ] ) ? array_values( $row[ $key ] ) : array();

		return isset( $items[0] ) ? self::text( $items[0] ) : '';
	}

	/**
	 * One key of a row, as trimmed text.
	 *
	 * @param mixed  $row A row.
	 * @param string $key The key.
	 * @return string
	 */
	private static function cell( $row, $key ): string {
		return is_array( $row ) && isset( $row[ $key ] ) ? self::text( $row[ $key ] ) : '';
	}

	/**
	 * A value of a difference as the full lines print it.
	 *
	 * @param mixed $value A value.
	 * @return string
	 */
	private static function value( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( is_array( $value ) ) {
			return (string) wp_json_encode( $value );
		}

		$text = self::text( $value );

		return '' === $text ? __( '(empty)', 'wpcredits-program-manager' ) : $text;
	}

	/**
	 * A scalar as trimmed text; anything else as ''.
	 *
	 * @param mixed $value A value.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Whether a value is a non-empty string once cast, as strlen() kept it: the filter for lists of IDs and cells.
	 *
	 * @param mixed $value A cell, an ID or a key.
	 * @return bool
	 */
	private static function filled( $value ): bool {
		return '' !== (string) $value;
	}
}
