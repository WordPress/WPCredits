<?php
/**
 * The per-institution roster index.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin, since many suites load this class with a handful of others.
require_once __DIR__ . '/class-wpcpm-read-once.php';

/**
 * One option per institution holding that institution's Students rows, plus the two
 * program-wide ones: the rows that name no institution, and the counts.
 *
 * Rebuilt by the students sync's `finish()` (design spec section 8.1). A `WP_User_Query`
 * cannot return a student who has no account, and the institution side needs exactly
 * those: the imported row whose account does not exist yet, the applicant who never
 * started, the graduate whose account was never made. So the roster is the Students
 * table, read once per run into these options, and every institution-side surface reads
 * the index and prints its read time rather than paging Airtable per render.
 *
 * Two other writers touch single rows between runs, and during them: `insert()` for a
 * student an import or a manager's link just created, `update()` for a status or a date a
 * school just changed. Both stamp the row with the time they wrote it, and `write_all()`
 * keeps a stamped row over the sync's copy when the stamp is later than the run's read
 * time. A students run takes minutes and reads the Students table in the middle of them;
 * without that rule a graduate press made during the provision phase was reverted when
 * the run finished, and the page then called the reverted row fresh.
 *
 * The rows hold what the roster needs and nothing a student told the program in
 * confidence: no accessibility disclosure, no free text. `clean()` enforces that at
 * every write, so a caller that hands over a wider row cannot widen the index.
 */
class WPCPM_Roster_Index {

	/** One option per institution: the prefix followed by the Institutions record ID. */
	const OPT_PREFIX = 'wpcpm_roster_';

	/** The rows that name no institution. Manager screen only. */
	const OPT_UNLINKED = 'wpcpm_roster_unlinked';

	/** Participation per institution per cohort, and the reconciliation summary. */
	const OPT_COUNTS = 'wpcpm_roster_counts';

	/**
	 * Envelope version; an option written by another version is discarded on read.
	 *
	 * Bumped to 4 when `hours` joined `KEYS`. A version 3 row has no such key, so a roster
	 * reading one back would print an empty hours cell for every student on it until the
	 * next sync finished - and an empty hours cell reads as "nobody has done anything"
	 * rather than "not read yet", which is the one thing that column must never say.
	 */
	const VERSION = 4;

	/**
	 * The keys a row holds, in the order they are stored.
	 *
	 * Anything else a caller passes is dropped, which is the point: the Students table
	 * also carries `Accessibility needs` and `Notes`, and neither may reach an index an
	 * institution reads from.
	 */
	const KEYS = array(
		'record_id',
		'name',
		'email',
		'email_key',
		'status',
		'institution',
		'start',
		'end',
		'has_mentor',
		'username',
		'field_of_study',
		'tutor',
		// **Both are on the Students Reports row, and both used to be read only off the
		// student's WordPress account.** That meant a school saw a mentor's name and a
		// contribution team for the two students in a cohort who happen to have signed in
		// here, and nothing for the other thirteen: at one university, thirteen of fifteen
		// rows said "A mentor is assigned. The report record has not been created yet." about
		// students whose report record this very index was already holding. The sync has both
		// values in hand when it joins the two tables, so it writes them here.
		'mentor_name',
		'team',
		'website',
		// **A Students Reports column like the three above, and here for the same reason.**
		// `Hours` is on 612 of the Students Reports rows, and "how far along are they" is the
		// question a school asks straight after "who is mentoring them". Read only off
		// `wpcpm_student_program`, it would be answered for the students who have signed in
		// here and blank for the rest, which at one university is two rows of fifteen.
		//
		// Kept as the string the base sends, and formatted where it is printed. The live
		// column is fractional for some students (6.2, 135.5), so an `intval()` on the way in
		// would round a term's work down, and it runs past the target for others (400 against
		// a 150-hour track), so nothing may treat the target as a ceiling.
		'hours',
		'import_key',
		'reports',
		'user_id',
		// **Unix time of the last write this site made to the row, 0 for a row as the sync
		// read it.** Stamped by `insert()` and `update()` and by nothing a caller passes, and
		// read by `write_all()`, which keeps a row stamped at or after the run's read time
		// over the sync's copy: the sync read the table before the edit and would otherwise
		// put the old value back. Added without a `VERSION` bump on purpose - a stored row
		// without the key reads as 0, which is the truth about it, and a bump would have
		// emptied every roster on the site until the next run finished.
		'touched',
	);

	/**
	 * Statuses that are never shown to an institution as a person.
	 *
	 * `SPAM` is somebody's abuse of the public form, and `Duplicated` is a row naming a
	 * student who is already on the list under another record. Neither is a person the
	 * school sent, and printing them would ask a school to explain a stranger. Dropped
	 * before the cohort filter and before every count, so no total can carry them either.
	 */
	const NEVER_SHOWN = array( 'SPAM', 'Duplicated' );

	/**
	 * The option name for one institution.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return string
	 */
	public static function option_name( $record_id ) {
		return self::OPT_PREFIX . trim( (string) $record_id );
	}

	/**
	 * The empty envelope, for a roster that has never been written.
	 *
	 * @return array{v: int, read: int, rows: array}
	 */
	private static function empty_shape() {
		return array(
			'v'    => self::VERSION,
			'read' => 0,
			'rows' => array(),
		);
	}

	/**
	 * Read one stored envelope, or the empty shape when it is absent or from another version.
	 *
	 * @param string $option Option name.
	 * @return array{v: int, read: int, rows: array}
	 */
	private static function read_option( $option ) {
		// A page asks for one school's roster many times, so it is taken apart once and kept while the option is the same.
		return WPCPM_Read_Once::option(
			$option,
			static function ( $stored ) {
				if ( ! is_array( $stored ) || ! isset( $stored['v'] ) || self::VERSION !== (int) $stored['v'] ) {
					return self::empty_shape();
				}

				return array(
					'v'    => self::VERSION,
					'read' => isset( $stored['read'] ) ? (int) $stored['read'] : 0,
					'rows' => isset( $stored['rows'] ) && is_array( $stored['rows'] ) ? $stored['rows'] : array(),
				);
			}
		);
	}

	/**
	 * One institution's roster envelope.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return array{v: int, read: int, rows: array} Rows keyed by Students record ID.
	 */
	public static function read( $record_id ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return self::empty_shape();
		}

		return self::read_option( self::option_name( $record_id ) );
	}

	/**
	 * Fetch the rosters of many institutions from the database in one query, before a list reads them one by one: each is an
	 * option of its own that WordPress does not load at the start (1.123.186).
	 *
	 * @param array $record_ids Institutions record IDs; anything else is passed over.
	 */
	public static function prime( array $record_ids ): void {
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( array_map( array( __CLASS__, 'option_name' ), array_values( array_filter( $record_ids, array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) ) ) );
		}
	}

	/**
	 * One institution's rows.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return array Rows keyed by Students record ID.
	 */
	public static function rows( $record_id ) {
		return self::read( $record_id )['rows'];
	}

	/**
	 * The rows that name no institution.
	 *
	 * @return array Rows keyed by Students record ID.
	 */
	public static function unlinked() {
		return self::read_option( self::OPT_UNLINKED )['rows'];
	}

	/**
	 * Participation per institution per cohort, and the reconciliation summary.
	 *
	 * @return array{v: int, read: int, institutions: array, reconciliation: array}
	 */
	public static function counts() {
		$stored = get_option( self::OPT_COUNTS );

		if ( ! is_array( $stored ) || ! isset( $stored['v'] ) || self::VERSION !== (int) $stored['v'] ) {
			$stored = array();
		}

		return array(
			'v'              => self::VERSION,
			'read'           => isset( $stored['read'] ) ? (int) $stored['read'] : 0,
			'institutions'   => isset( $stored['institutions'] ) && is_array( $stored['institutions'] ) ? $stored['institutions'] : array(),
			'reconciliation' => isset( $stored['reconciliation'] ) && is_array( $stored['reconciliation'] ) ? $stored['reconciliation'] : array(),
		);
	}

	/**
	 * One institution's rows in the five groups the dashboard prints.
	 *
	 * | Group         | Rows                                                        |
	 * | `registered`  | no status, once the site keeps the record: waiting for a decision |
	 * | `current`     | a tracked current status, with a mentor or a Students Reports row |
	 * | `waiting`     | a tracked current status, with neither: nobody has been assigned  |
	 * | `finished`    | a tracked past status                                       |
	 * | `not_started` | everything else: `Not moving forward`, `Fail`, `Interested`, and no status at all while the copies are in charge |
	 *
	 * The two tracked lists come from the settings through
	 * `WPCPM_Mentors_Sync::tracked_statuses()`, so the roster and the two syncs cannot
	 * disagree about what "current" means. `not_started` is the residue rather than a
	 * third list, which is what keeps the groups exhaustive: a status the base grows
	 * and nobody adds to the settings shows up under a heading with its own status printed
	 * beside it, instead of vanishing from a school's roster with no trace. `SPAM` and
	 * `Duplicated` are the one exception and are dropped outright.
	 *
	 * A student who waits for an Administrator's decision has no status, and since 1.123.162 a group
	 * of their own: under `not_started` a school never looked for them, and it can choose their track.
	 * While the copies are in charge an empty status is a gap in the copy and says nothing of the kind.
	 *
	 * The cohort filter runs **first**, before any row is placed, so the groups, their
	 * lengths and the comparison strip above them all describe the same semester. Note
	 * that a group's length and `WPCPM_Cohort::participation()`'s `signed_up` answer
	 * different questions: participation also drops `Interested`, which is a lead rather
	 * than an enrollment, while a lead that somehow reached a roster is still shown here.
	 *
	 * @param string $record_id Institutions record ID.
	 * @param string $cohort    A `WPCPM_Cohort` key to narrow to; anything else shows every row.
	 * @return array{registered: array, current: array, waiting: array, finished: array, not_started: array}
	 *         Each a set of rows keyed by Students record ID, in index order.
	 */
	public static function groups( $record_id, $cohort = '' ) {
		$groups = array(
			'registered'  => array(),
			'current'     => array(),
			'waiting'     => array(),
			'finished'    => array(),
			'not_started' => array(),
		);

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return $groups;
		}

		$tracked = WPCPM_Mentors_Sync::tracked_statuses();
		$active  = isset( $tracked['active'] ) ? (array) $tracked['active'] : array();
		$past    = isset( $tracked['past'] ) ? (array) $tracked['past'] : array();
		$narrow  = WPCPM_Cohort::is_key( $cohort );
		$on_site = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();

		foreach ( self::rows( $record_id ) as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$status = trim( isset( $row['status'] ) ? (string) $row['status'] : '' );

			if ( in_array( $status, self::NEVER_SHOWN, true ) ) {
				continue;
			}

			if ( $narrow && WPCPM_Cohort::key( isset( $row['start'] ) ? $row['start'] : '' ) !== $cohort ) {
				continue;
			}

			if ( $on_site && '' === $status && ! self::is_enrolled_bare( $row ) ) {
				$groups['registered'][ $key ] = $row;
				continue;
			}

			if ( in_array( $status, $active, true ) || self::is_enrolled_bare( $row ) ) {
				$groups[ self::is_waiting( $row ) ? 'waiting' : 'current' ][ $key ] = $row;
				continue;
			}

			if ( in_array( $status, $past, true ) ) {
				$groups['finished'][ $key ] = $row;
				continue;
			}

			$groups['not_started'][ $key ] = $row;
		}

		return $groups;
	}

	/**
	 * How many students one institution has on the program now.
	 *
	 * The `current` group's length, and deliberately not a count of its own: a school's own
	 * dashboard calls these students Current, and an Administrator reading the Institutions
	 * screen has to be shown the same number, or the two screens disagree about a school in
	 * front of the school. `groups()` already holds the rule, waiting students included or
	 * excluded exactly as the roster shows them (WPCredits#259).
	 *
	 * Waiting students count: they are enrolled, and whether a mentor has been assigned yet is a
	 * different question, asked and answered on the roster itself.
	 *
	 * One option read per institution, so a caller walking a list reads only the rows it means
	 * to mark rather than the whole index.
	 *
	 * @param string $record_id Institutions record ID.
	 * @param string $cohort    A `WPCPM_Cohort` key to narrow to; anything else counts every semester.
	 * @return int
	 */
	public static function current_count( $record_id, $cohort = '' ) {
		$groups = self::groups( $record_id, $cohort );

		return count( $groups['current'] ) + count( $groups['waiting'] );
	}

	/**
	 * `current_count()` for a list of institutions, their rosters read from the database in one go: a page that lists
	 * every school asks this once, not one query for each.
	 *
	 * @param string[] $record_ids Institutions record IDs.
	 * @return array<string, int> Record ID => the students enrolled there now.
	 */
	public static function current_counts( array $record_ids ): array {
		$out = array();
		$ids = array_values( array_filter( array_map( 'strval', $record_ids ), array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) );

		if ( array() !== $ids ) {
			wp_prime_option_caches( array_map( array( __CLASS__, 'option_name' ), $ids ) );
		}

		foreach ( $ids as $id ) {
			$out[ $id ] = self::current_count( $id );
		}

		return $out;
	}

	/**
	 * Whether a row is of an enrolled student who has no status to show (`clean()`, `enrolled`): current, and no
	 * registration waiting for a decision.
	 *
	 * @param array $row A roster row.
	 * @return bool
	 */
	public static function is_enrolled_bare( array $row ) {
		return ! empty( $row['enrolled'] ) && '' === trim( isset( $row['status'] ) && is_scalar( $row['status'] ) ? (string) $row['status'] : '' );
	}

	/**
	 * Whether a tracked current student is still waiting for a mentor.
	 *
	 * **Either signal is a mentor.** `reports` is the Students Reports rows behind this
	 * student, and the automation that creates one fires on a mentor being assigned;
	 * `has_mentor` is the assignment itself, read off the Students row. The reports list is
	 * joined by email alone, so a student whose two rows carry different addresses, or whose
	 * address is filed under a second institution, arrives here with a mentor and an empty
	 * list. Grouping on `reports` alone put that student under "Waiting for a mentor" while
	 * her own card named her mentor (WPCredits#222). Waiting is having neither.
	 *
	 * One predicate, here, because `groups()` and the Administrators Dashboard's "Waiting for
	 * a mentor" count both answer this question, and two copies of the rule is how two screens
	 * come to disagree. The mentor cell still tells "a mentor is assigned, no report record has
	 * reached this page" apart from "no mentor yet"; that is the screen's job, not this one's.
	 *
	 * @param array $row A row in the index shape. A row from before `has_mentor` existed reads
	 *                   as having no mentor link, which is the old rule and the safe one.
	 * @return bool
	 */
	public static function is_waiting( array $row ) {
		return empty( $row['reports'] ) && empty( $row['has_mentor'] );
	}

	/**
	 * The institution's students whose Students row the site could not find.
	 *
	 * The last list on the dashboard, "Enrollment not recorded yet": accounts the
	 * students sync could only place from the reports side, because the Students table
	 * has no row for their address at all. Nineteen such rows exist, seven of them with
	 * accounts. They are real students of this institution and are listed read-only, with
	 * a line saying a program manager has to complete the record - because the alternative
	 * is a school being told it has fewer students than it sent, with nothing to point at.
	 * A student whose own row is on the school's roster, under the key the account holds, is never one of them.
	 *
	 * The database compares meta under its own collation, which does not tell `recABC`
	 * from `recabc`; Airtable record IDs do, so every hit is checked again in PHP. Rows go
	 * through `clean()` like every other row in this index, which is what guarantees the
	 * accessibility disclosure on the program meta cannot arrive here by the back door.
	 *
	 * @param string $record_id Institutions record ID.
	 * @return array Rows in the index shape, keyed by user ID; `record_id` is empty because
	 *               that is exactly what these students do not have.
	 */
	public static function unlinked_for( $record_id ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return array();
		}

		$users = get_users(
			array(
				'number'     => -1,
				'meta_key'   => WPCPM_Students_Sync::META_INSTITUTION,
				'meta_value' => $record_id,
			)
		);

		$rows   = array();
		$roster = self::rows( $record_id );
		$live   = null;

		foreach ( (array) $users as $user ) {
			if ( ! $user instanceof WP_User || ! $user->exists() ) {
				continue;
			}

			if ( ! self::same_record( get_user_meta( $user->ID, WPCPM_Students_Sync::META_INSTITUTION, true ), $record_id ) ) {
				continue;
			}

			$program = get_user_meta( $user->ID, WPCPM_Students_Sync::META_PROGRAM, true );

			if ( ! is_array( $program ) ) {
				continue;
			}

			$source = isset( $program['institution_source'] ) ? (string) $program['institution_source'] : '';

			// The sync's own word for how it placed this account. `students` means the
			// authority answered and this student is on the roster proper; only `reports`
			// means the Students table was asked and had nothing.
			if ( 'reports' !== $source ) {
				continue;
			}

			$report = isset( $program['record_id'] ) ? (string) $program['record_id'] : '';

			// One whose own row is on the roster is in one place already, under the same key: an enrollment made on this
			// site, which never had a Students row, and, once the site keeps the record, one that came from a report
			// alone. A roster whose write was lost holds none, and the student stays listed here until it is written
			// again, so nobody a school sent is on no list.
			if ( isset( $roster[ trim( $report ) ] ) ) {
				continue;
			}

			// One no school is ever shown is on neither.
			if ( self::is_student_key( $report ) && 0 === strpos( trim( $report ), 'enr' ) && in_array( isset( $program['program'] ) ? $program['program'] : '', self::NEVER_SHOWN, true ) ) {
				continue;
			}

			// What the account holds can be older than the roster, when a rebuild was cut short between the two, so once
			// the site keeps the record it is the enrollment itself that says whether the student is this school's: a
			// removed one, or one that moved to another school, is not listed. The school's rows from the record are read
			// once, however many students are missing.
			if ( self::is_student_key( $report ) && class_exists( 'WPCPM_People_Views' ) && class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
				$live = null === $live ? WPCPM_People_Views::roster_rows_for( $record_id ) : $live;

				if ( ! isset( $live[ trim( $report ) ] ) ) {
					continue;
				}
			}

			$rows[ $user->ID ] = self::clean(
				array(
					// No Students record: that is the whole point of this list, and putting the
					// reports record here instead would hand a caller an ID that looks like a
					// Students row and is not one.
					'record_id'      => '',
					'name'           => isset( $program['name'] ) ? $program['name'] : $user->display_name,
					'email'          => isset( $program['email'] ) ? $program['email'] : $user->user_email,
					'status'         => isset( $program['program'] ) ? $program['program'] : '',
					'institution'    => $record_id,
					// The reports-side dates, because there is no Students row to take them
					// from. The roster's own dates come from the Students table; these do not,
					// and the screen says so.
					'start'          => isset( $program['start'] ) ? $program['start'] : '',
					'end'            => isset( $program['end'] ) ? $program['end'] : '',
					'has_mentor'     => ! empty( get_user_meta( $user->ID, WPCPM_Students_Sync::META_MENTOR, true ) ),
					'username'       => isset( $program['username'] ) ? $program['username'] : '',
					'field_of_study' => isset( $program['field_of_study'] ) ? $program['field_of_study'] : '',
					'tutor'          => isset( $program['tutor'] ) ? $program['tutor'] : '',
					'reports'        => self::is_student_key( $report ) ? array( $report ) : array(),
					'user_id'        => $user->ID,
				)
			);
		}

		return $rows;
	}

	/**
	 * Write every option from one completed sync.
	 *
	 * Called once, at the end of a run, so a run that fails part-way leaves last run's
	 * options in place rather than a half-written index. An institution that had rows last
	 * run and has none now is written empty with this run's read time, not deleted: a
	 * roster that reads "0 students as of today" is the truth, and one that reads "never
	 * read" is not.
	 *
	 * **A row written on this site since the run began is kept, not replaced.** The run's
	 * rows are the Students table as it stood when the `tutors` phase paged it, and the
	 * provision phase that follows takes minutes; a graduate press or an import slice that
	 * lands in those minutes has already changed Airtable and the roster, and the sync's
	 * copy of that row is the older of the two. So each stored row's `touched` stamp is
	 * compared with the run's read time, and a row stamped at or after it stands, on the
	 * roster the sync would have emptied as well as on the ones it refilled. The next run
	 * reads the table after the edit and replaces the kept row with its own. An
	 * institution whose only rows are kept ones stays in the counts, with no participation
	 * to report yet, so `index_subject()`'s walk and the sweep below both still reach it.
	 * Since 1.123.95 the rows that name no institution are kept by the same rule.
	 *
	 * @param array $by_institution Rows grouped by Institutions record ID, each keyed by Students record ID.
	 * @param array $unlinked       Rows with no institution, keyed by Students record ID.
	 * @param array $counts         Institution => cohort key => participation buckets.
	 * @param array $reconciliation The reconciliation summary for the manager screen.
	 * @param int   $read           Unix time the Students table was read.
	 */
	public static function write_all( array $by_institution, array $unlinked, array $counts, array $reconciliation, $read ) {
		$read = (int) $read;
		$kept = array();

		foreach ( $by_institution as $record_id => $rows ) {
			if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
				continue;
			}

			$record_id = trim( (string) $record_id );

			$kept[ $record_id ] = self::write_institution( $record_id, is_array( $rows ) ? $rows : array(), $read );
		}

		// Last run's institutions, from the counts option, so a stale roster is emptied
		// without a LIKE query over the options table on every run.
		foreach ( array_keys( self::counts()['institutions'] ) as $record_id ) {
			if ( isset( $kept[ $record_id ] ) || ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
				continue;
			}

			$kept[ $record_id ] = self::write_institution( $record_id, array(), $read );
		}

		foreach ( $kept as $record_id => $count ) {
			if ( $count > 0 && ! isset( $counts[ $record_id ] ) ) {
				$counts[ $record_id ] = array();
			}
		}

		// The same rule for the rows that name no institution (1.123.95): the status a finished Feedback form 3 sets is
		// written on them at once (`update_unlinked()`), and a run that read the table before it must not put it back.
		// A row the run put on an institution's roster is that roster's now: a touched copy of it here would list the
		// student twice, so it is not kept.
		$kept_unlinked = 0;
		$on_rosters    = array();

		foreach ( $by_institution as $rows ) {
			foreach ( is_array( $rows ) ? $rows : array() as $key => $row ) {
				$record                = is_array( $row ) && isset( $row['record_id'] ) ? trim( (string) $row['record_id'] ) : trim( (string) $key );
				$on_rosters[ $record ] = true;
			}
		}

		update_option(
			self::OPT_UNLINKED,
			array(
				'v'    => self::VERSION,
				'read' => $read,
				'rows' => self::keep_touched( self::clean_rows( $unlinked ), array_diff_key( self::read_option( self::OPT_UNLINKED )['rows'], $on_rosters ), $read, $kept_unlinked ),
			),
			false
		);

		update_option(
			self::OPT_COUNTS,
			array(
				'v'              => self::VERSION,
				'read'           => $read,
				'institutions'   => $counts,
				'reconciliation' => $reconciliation,
			),
			false
		);
	}

	/**
	 * Write one school's roster whole, from the site's record (People release 2): for one change of one student,
	 * once the site keeps the students' and mentors' record and no sync writes the index any more.
	 *
	 * The rows given are that school's rows as the record holds them now, so they are written as they are, cleaned,
	 * and no stored row is kept over them: the `touched` rule of `write_all()` is for a sync that read the table
	 * minutes before it writes, and there is no such read here. The read time is the time of this write. The school's
	 * counts entry is each cohort's participation of the rows written, in cohort order, as the views' `rosters()`
	 * counts it; a school left with no rows is taken out of the counts, as a whole rebuild leaves it out, and its
	 * roster is written empty. The counts' read time moves to now, since it is what the abilities report as the time
	 * the rosters were read. Every other school's option, every other counts entry and the reconciliation are left as
	 * they are.
	 *
	 * `''` is the rows that name no school (`OPT_UNLINKED`): they are written whole, and no school's option and no
	 * counts are written. A row that names another school than the one written, or a school when the rows of no
	 * school are written, is left out: the same fence `update()` keeps on `institution`, so no caller can put a
	 * student on another school's roster through here.
	 *
	 * @param mixed $institution An Institutions record ID, or '' for the rows that name no school.
	 * @param array $rows        The school's rows in the index shape, in any key order.
	 * @return bool Whether the rows, and a school's counts, are saved: false for a value that is neither a school's
	 *              record ID nor '', and for a save the host refused.
	 */
	public static function write_one( $institution, array $rows ): bool {
		if ( ! is_string( $institution ) ) {
			return false;
		}

		$institution = trim( $institution );
		$linked      = '' !== $institution;

		if ( $linked && ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			return false;
		}

		$own = array();

		foreach ( self::clean_rows( $rows ) as $key => $row ) {
			if ( $linked ? self::same_record( $row['institution'], $institution ) : ! WPCPM_Mentors_Sync::is_record_id( $row['institution'] ) ) {
				$own[ $key ] = $row;
			}
		}

		$saved = self::saved(
			$linked ? self::option_name( $institution ) : self::OPT_UNLINKED,
			array(
				'v'    => self::VERSION,
				'read' => time(),
				'rows' => $own,
			)
		);

		if ( ! $linked || ! $saved ) {
			return $saved;
		}

		$counts = self::counts();

		if ( array() === $own ) {
			unset( $counts['institutions'][ $institution ] );
		} else {
			$cohorts = array();

			foreach ( $own as $row ) {
				$cohorts[ WPCPM_Cohort::key( $row['start'] ) ] = true;
			}

			$cohorts = array_keys( $cohorts );
			usort( $cohorts, array( 'WPCPM_Cohort', 'compare' ) );

			// Replaced in place, so the school keeps its place among the others.
			$counts['institutions'][ $institution ] = array();

			foreach ( $cohorts as $cohort ) {
				$counts['institutions'][ $institution ][ $cohort ] = WPCPM_Cohort::participation( $own, $cohort );
			}
		}

		$counts['read'] = time();

		return self::saved( self::OPT_COUNTS, $counts );
	}
	/**
	 * Save an option, and say whether it holds the value now. A host can refuse a save without an error (WordPress.com
	 * does, past a limit on what is written to one option in a minute), and `update_option()` then answers false, as
	 * it also does for a value the option already holds.
	 *
	 * @param string $name  The option.
	 * @param array  $value What it is to hold.
	 * @return bool
	 */
	private static function saved( $name, array $value ): bool {
		return update_option( $name, $value, false ) || get_option( $name ) === $value;
	}


	/**
	 * Write one institution's roster from the sync's rows, keeping what was written since the read.
	 *
	 * @param string $record_id Institutions record ID, well-formed.
	 * @param array  $rows      The sync's rows for it, in any key order; empty for a roster the run found no rows for.
	 * @param int    $read      Unix time the Students table was read.
	 * @return int How many stored rows were kept over the sync's copy.
	 */
	private static function write_institution( $record_id, array $rows, $read ) {
		$kept = 0;
		$rows = self::keep_touched( self::clean_rows( $rows ), self::read_option( self::option_name( $record_id ) )['rows'], $read, $kept );

		update_option(
			self::option_name( $record_id ),
			array(
				'v'    => self::VERSION,
				'read' => $read,
				'rows' => $rows,
			),
			false
		);

		return $kept;
	}

	/**
	 * The sync's rows, unstamped, with every stored row written here at or after the run's read time kept over them.
	 *
	 * @param array $rows   The sync's rows, cleaned, keyed by Students record ID.
	 * @param array $stored The rows the option holds now.
	 * @param int   $read   Unix time the Students table was read.
	 * @param int   $kept   How many stored rows were kept, by reference.
	 * @return array
	 */
	private static function keep_touched( array $rows, array $stored, $read, &$kept ) {
		// The sync's copy is by definition not a write made here, whatever the caller put
		// under the key: a stamp that arrived with it would make the next run keep a row
		// nobody on this site had touched.
		foreach ( $rows as $students_record => $row ) {
			$rows[ $students_record ]['touched'] = 0;
		}

		foreach ( $stored as $students_record => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			// At or after, not strictly after: the read time is the run's start, and the
			// table was paged some minutes into it, so a row written in the run's first
			// second was written before the read as well as after the start.
			$touched = isset( $row['touched'] ) ? (int) $row['touched'] : 0;

			if ( $touched < (int) $read ) {
				continue;
			}

			$rows[ $students_record ] = $row;
			++$kept;
		}

		return $rows;
	}

	/**
	 * Add or replace one row on one institution's roster, keeping its read time.
	 *
	 * For the import path, so a student created a moment ago is on the roster now rather
	 * than after the next sync. The read time is the sync's, deliberately: the rest of the
	 * roster is still as old as it was. The row itself is stamped `touched` with the time
	 * of this write, whatever the caller sent under that key, which is what lets a run
	 * already in flight keep it rather than write the row out of the roster it was just put on.
	 *
	 * **The institution is registered in the counts option as well**, with no participation
	 * to report yet. The counts name the rosters the last sync wrote, and they are the only
	 * list of rosters the site has: `WPCPM_Institution_Roster::index_subject()` walks them to
	 * place a Students record and `write_all()` walks them to sweep stale rosters. An
	 * institution that had no Students rows at the last sync, which is exactly the newly
	 * approved one running its first import, was on neither walk, so every student it
	 * created was on its roster page and unknown to the fence until the next run.
	 *
	 * @param string $record_id Institutions record ID.
	 * @param array  $row       Row in the index shape; `record_id` is the Students record ID.
	 */
	public static function insert( $record_id, array $row ) {
		$record_id = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return;
		}

		$row['touched'] = time();
		$row            = self::clean( $row );

		if ( ! self::is_student_key( $row['record_id'] ) ) {
			return;
		}

		$stored = self::read( $record_id );

		$stored['rows'][ $row['record_id'] ] = $row;

		update_option( self::option_name( $record_id ), $stored, false );

		$counts = self::counts();

		if ( ! isset( $counts['institutions'][ $record_id ] ) ) {
			$counts['institutions'][ $record_id ] = array();

			update_option( self::OPT_COUNTS, $counts, false );
		}
	}

	/**
	 * Merge named keys into one stored row, keeping the roster's read time.
	 *
	 * For the edit form, so a date a school changed a moment ago is on its roster now rather
	 * than after tomorrow's sync. The read time is deliberately left where it was: one row is
	 * fresh and the other thirty-nine are as old as they were, and a page that moved the whole
	 * roster's timestamp because one cell changed would say something untrue about all of them.
	 *
	 * Only the keys `KEYS` names are merged, which is the same fence `clean()` applies on every
	 * other write to this index: a caller that hands over a wider row cannot widen the index,
	 * and the accessibility disclosure has no way in through here either. Three of those keys
	 * are refused even so. `record_id` is the row's identity, and moving it would leave the row
	 * filed under a key that no longer names it; `institution` is the fence's anchor, and a
	 * caller that could rewrite it could move a student onto another school's roster - which is
	 * precisely the thing this module's fence exists to make impossible; `touched` is this
	 * index's own word about when the row was last written here, set below to the time of this
	 * write, and a caller that could date it could make `write_all()` keep a stale row forever.
	 *
	 * @param string $record_id       Institutions record ID whose roster holds the row.
	 * @param string $students_record Students record ID of the row.
	 * @param array  $changes         Values to merge, keyed by the index's own key names.
	 * @return bool Whether the option was written.
	 */
	public static function update( $record_id, $students_record, array $changes ) {
		$record_id       = trim( (string) $record_id );
		$students_record = trim( (string) $students_record );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) || ! self::is_student_key( $students_record ) ) {
			return false;
		}

		$stored = self::read( $record_id );

		// An institution with no roster written yet, or a row this roster does not hold, is
		// not something to insert: `insert()` is the call that adds a row, and a caller that
		// reached here with a record this index has never seen is asking about somebody
		// else's student or about a sync that has not run.
		if ( ! isset( $stored['rows'][ $students_record ] ) || ! is_array( $stored['rows'][ $students_record ] ) ) {
			return false;
		}

		$row     = $stored['rows'][ $students_record ];
		$changed = false;

		foreach ( $changes as $key => $value ) {
			if ( ! in_array( $key, self::KEYS, true ) || in_array( $key, array( 'record_id', 'institution', 'touched' ), true ) ) {
				continue;
			}

			$row[ $key ] = $value;
			$changed     = true;
		}

		if ( ! $changed ) {
			return false;
		}

		$row['touched'] = time();
		$row            = self::clean( $row );

		// `clean()` keeps whatever `record_id` the row carried, so this only fails if the
		// stored row was already unfindable - in which case writing it back under a key it
		// does not name would make the index disagree with itself.
		if ( ! self::is_student_key( $row['record_id'] ) || 0 !== strcmp( $row['record_id'], $students_record ) ) {
			return false;
		}

		$stored['rows'][ $students_record ] = $row;

		update_option( self::option_name( $record_id ), $stored, false );

		return true;
	}

	/**
	 * Merge named keys into one of the rows that name no institution, as `update()` does on an institution's roster
	 * (1.123.95): the same keys refused, the row stamped `touched`, the read time left where it was. For the status a
	 * finished Feedback form 3 sets (`WPCPM_Student_Graduation`), on a student whose Students row has no institution.
	 *
	 * @param string $students_record Students record ID of the row.
	 * @param array  $changes         Values to merge, keyed by the index's own key names.
	 * @return bool Whether the option was written.
	 */
	public static function update_unlinked( $students_record, array $changes ) {
		$students_record = trim( (string) $students_record );

		if ( ! self::is_student_key( $students_record ) ) {
			return false;
		}

		$stored = self::read_option( self::OPT_UNLINKED );

		if ( ! isset( $stored['rows'][ $students_record ] ) || ! is_array( $stored['rows'][ $students_record ] ) ) {
			return false;
		}

		$row     = $stored['rows'][ $students_record ];
		$changed = false;

		foreach ( $changes as $key => $value ) {
			if ( ! in_array( $key, self::KEYS, true ) || in_array( $key, array( 'record_id', 'institution', 'touched' ), true ) ) {
				continue;
			}

			$row[ $key ] = $value;
			$changed     = true;
		}

		if ( ! $changed ) {
			return false;
		}

		$row['touched'] = time();
		$row            = self::clean( $row );

		if ( 0 !== strcmp( $row['record_id'], $students_record ) ) {
			return false;
		}

		$stored['rows'][ $students_record ] = $row;

		update_option( self::OPT_UNLINKED, $stored, false );

		return true;
	}

	/**
	 * Remove every roster option. Called on uninstall.
	 *
	 * The per-institution options are named by prefix rather than enumerable, so the names
	 * are read with a LIKE and each is deleted through `delete_option()`, which also drops
	 * it from the object cache; a raw DELETE would leave a cached copy behind on a host
	 * with a persistent cache. The two named options start with the same prefix, and are
	 * deleted by name as well so that a prefix change never orphans them.
	 */
	public static function delete_all() {
		global $wpdb;

		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::OPT_PREFIX ) . '%'
			)
		);

		foreach ( (array) $names as $name ) {
			delete_option( (string) $name );
		}

		delete_option( self::OPT_UNLINKED );
		delete_option( self::OPT_COUNTS );
	}

	/**
	 * Whether two values are the same institution record ID.
	 *
	 * Both must be well-formed before they are compared, for the reason
	 * `WPCPM_Institution_Members::same()` gives and this index has to repeat: two empty
	 * strings are equal and are not the same institution, and a fence built on that shape
	 * matches every unstamped student against every unnamed institution. Kept as one named
	 * helper so the comparison is not written inline anywhere in this file.
	 *
	 * @param string $one One value, as the database returned it.
	 * @param string $two The record ID asked for.
	 * @return bool
	 */
	private static function same_record( $one, $two ) {
		$one = trim( (string) $one );
		$two = trim( (string) $two );

		return WPCPM_Mentors_Sync::is_record_id( $one )
			&& WPCPM_Mentors_Sync::is_record_id( $two )
			&& 0 === strcmp( $one, $two );
	}

	/**
	 * Whether a value is a Students row's key: Airtable's `rec` and 14, or the site's own `enr` and 14.
	 *
	 * Only a student's key is tested here, a Students row ID or a report record ID; an
	 * institution's key stays Airtable's alone and is tested by `is_record_id()`. A value is
	 * tested as `is_record_id()` tests it, a scalar trimmed first, because
	 * `WPCPM_People_Keys::is_enrollment_key()` does neither: so a rec key, padded or not,
	 * answers exactly as it did before, and an `enr` key is taken beside it. When the keys class
	 * is not loaded (a suite that loads this file alone), its own pattern stands in for it.
	 *
	 * @param mixed $value The value to test.
	 * @return bool
	 */
	private static function is_student_key( $value ) {
		if ( ! is_scalar( $value ) ) {
			return false;
		}

		$value = trim( (string) $value );

		if ( class_exists( 'WPCPM_People_Keys' ) ) {
			return WPCPM_People_Keys::is_enrollment_key( $value );
		}

		return 1 === preg_match( '/^(rec|enr)[A-Za-z0-9]{14}\z/', $value );
	}

	/**
	 * Clean a set of rows, re-keyed by Students record ID.
	 *
	 * @param array $rows Rows in any key order.
	 * @return array
	 */
	private static function clean_rows( array $rows ) {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row = self::clean( $row );

			// A row is keyed by its record ID; one that is not a record ID cannot be
			// found again, joined, or inserted over, so it is not a row.
			if ( ! self::is_student_key( $row['record_id'] ) ) {
				continue;
			}

			$out[ $row['record_id'] ] = $row;
		}

		return $out;
	}

	/**
	 * A row reduced to the index shape, every key present and typed.
	 *
	 * @param array $row Row from the sync or from an import.
	 * @return array
	 */
	private static function clean( array $row ) {
		$out = array();

		foreach ( self::KEYS as $key ) {
			$value = isset( $row[ $key ] ) ? $row[ $key ] : null;

			switch ( $key ) {
				case 'has_mentor':
					$out[ $key ] = (bool) $value;
					break;

				case 'user_id':
					$out[ $key ] = (int) $value;
					break;

				case 'touched':
					// A row without the key, or with rubbish under it, was never written here.
					$out[ $key ] = max( 0, (int) $value );
					break;

				case 'reports':
					$ids = array();

					foreach ( is_array( $value ) ? $value : array() as $id ) {
						if ( self::is_student_key( $id ) ) {
							$ids[] = trim( (string) $id );
						}
					}

					$out[ $key ] = array_values( array_unique( $ids ) );
					break;

				default:
					$out[ $key ] = is_scalar( $value ) ? trim( (string) $value ) : '';
					break;
			}
		}

		// The key derives from the address; a caller that sends one without the other still
		// gets a row the email join can find. Lowercased here whichever way it arrived, because
		// the join is a comparison of these keys and one row in the wrong case is a student who
		// silently belongs to nobody.
		if ( '' === $out['email_key'] && '' !== $out['email'] ) {
			$out['email_key'] = $out['email'];
		}

		$out['email_key'] = strtolower( $out['email_key'] );

		// **Enrolled, with no status to show**, which only the site's own record can say: a student who came back and
		// whose enrollment holds no track the site knows. An empty status otherwise means a registration waiting for a
		// decision. Kept on those rows alone and no key of `KEYS`, so every row the sync writes is as it was.
		if ( ! empty( $row['enrolled'] ) && '' === $out['status'] ) {
			$out['enrolled'] = true;
		}

		return $out;
	}
}
