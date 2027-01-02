<?php
/**
 * The views of the site's record of students and mentors (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded here as well as by the plugin, since many suites load this class with a handful of others.
require_once dirname( __DIR__ ) . '/class-wpcpm-read-once.php';

/**
 * What every count, list and roster reads, computed from the record (design 4 and 13.3).
 *
 * **The list view.** `build_list()` reads every live enrollment and every live mentor record and keeps of each only
 * the fields a list or a count needs: for an enrollment its key, post, account, name, address, username, track,
 * state, school, mentor key, start and hours; for a mentor its key, post, account, name, address, state, country
 * and start. No answer, note, feedback, file, reason, tutor or accessibility disclosure reaches a row, and so no file
 * name either. `write_list()` keeps it in `OPT_LIST`, with autoload off, and `list_view()` reads it back. A later
 * task calls `write_list()` after each apply of the fill; no reader reads the option while the site does not keep
 * the record, so it may be written at any time.
 *
 * **One scan per request.** The lists are built from one query of every enrollment and one of every mentor record,
 * at the read status alone, each priming the post and meta caches once, so the number of queries does not grow with
 * the rows; and each scan is kept for the rest of the request until a post or its meta is written (`scan()`), so a
 * screen that builds a list per mentor scans once. No list looks a person up one at a time: only
 * `account_keys_for()`, which is for one person, asks `WPCPM_Enrollments::by_person()` and
 * `WPCPM_Mentor_Records::for_user()`, and the mentor card looks up one enrollment and one mentor record by key.
 * Nothing counts a person's notes. A removed enrollment or mentor record is in no answer.
 *
 * **An author whose account is gone.** The account is the post's author, read as it is stored. An enrollment whose
 * author is no account any more (an account deleted without "Attribute all content to") is listed under the author
 * ID it carries, like any other: no builder asks whether an account exists (plan section 11, item 38); a writer
 * does, and writes nothing to an account that is gone.
 *
 * **A school's roster rows** are computed from the record in `WPCPM_Roster_Index::KEYS`' shape, one row per
 * enrollment, filed and linked by the enrollment's own key, so two programs that came from one Students row are two
 * rows, each on its own school's roster; an enrollment from the base made from a report row alone has no Students
 * row, and a roster row only once the site keeps the record and it names a school. The status is the stored raw status while it still maps to the stored
 * state, so a row says what the base said, else the state's words
 * (`WPCPM_Enrollment_States::airtable_words()`, with the stored track status for an enrolled one, which says ''
 * when none is stored rather than invent a track). A Spam enrollment is left out, as `WPCPM_Roster_Index::NEVER_SHOWN`
 * keeps it from every reader today. `rosters()` groups the rows as the students sync's `write_roster()` does, and
 * `write_rosters()` hands them to `WPCPM_Roster_Index::write_all()`.
 *
 * **The copies a reader reads today** (design 5, I8), each computed from the record in the shape the syncs write
 * it, key for key, by the syncs' rules: a mentor's list (`mentees_for()`, `wpcpm_mentees`: the statuses on the
 * mentors sync's two lists, `WPCPM_Mentors_Sync::tracked_statuses()`), a student's mentor card (`mentor_card_for()`,
 * `wpcpm_student_mentor`), a person's account keys (`account_keys_for()`, following the enrollment the students
 * sync would choose), the public mentor directory (`directory()`, `WPCPM_Mentor_Directory::OPTION`) and the
 * sponsorship index (`sponsorship()`, `WPCPM_Mentors_Sync::OPT_SPONSORSHIP`). A row's status, tutor, team and hours
 * are read through one helper each, the roster rows' own, so the one place to change is here. A mentor card's
 * WordPress.org facts come from the profile reader's cache, never a fetch.
 *
 * **What a builder reads of an account.** Only `account_keys_for()`, and only two keys: the account's
 * `wpcpm_student_record_id`, the stamp `choose_report()` keeps an account on, and its stored `wpcpm_student_mentor`,
 * whose profile facts a card borrows when the profile cache holds nothing at all for that mentor. Every other
 * builder reads no account.
 *
 * **Invisible in release 1.** `write_rosters()`, `write_mentees()`, `write_account_keys()` and `write_directory()`
 * write nothing and delete nothing, and say why, while the site does not keep the record, unless the switch passes
 * `FOR_SWITCH`. They write only the plugin's own user meta keys and options the syncs write today, never a role, a
 * password, an address or a core field. They delete two keys only, each where the syncs delete it, because a
 * stale one grants access: the institution stamp `wpcpm_student_institution` when the enrollment names no school
 * (an empty stamp is a fence that fails open), and a mentor's `wpcpm_mentees` when the mentor record is inactive or
 * gone (the list is what lets an account read a student's report). Nothing here prints anything but `command()`: the
 * rows are data.
 *
 * **The whole rebuild** (release 2). `rebuild_all()` writes every view from the record in one run, in this order:
 * the list view, every roster option, the directory and the sponsorship index, every mentor's list, then every
 * account's keys, the stamp `wpcpm_student_record_id` among them, and last clears the keys of every account that holds
 * a student's or a mentor's keys and no live record of that kind (`clear_account_keys()`). `write_stamps()` sets only
 * that stamp, for the switch's step that follows, and deletes a stamp no live enrollment backs. Both refuse as the
 * writers do: they run inside the switch, with the record frozen and the token given, or, once the site keeps the
 * record, by an Administrator's `wp wpcredits people_views --rebuild`. Nothing holds the other writers while a
 * command's rebuild runs: its scan is per process, so a change saved by another request in the meantime can be
 * written over with what the scan read. The whole rebuild the command and the daily run call (`rebuild_whole()`)
 * therefore ends with a pass over the history rows written since it began, rebuilding each person they name from the
 * record read again (`rebuild_person()`), three passes at most. The shared views are written under the views lock,
 * which a person's rebuild takes too, and the accounts' keys after it is let go. Each
 * writer replaces what it writes whole, so a run stopped halfway is put right by running it again. `command()` is the
 * only method that prints, through WP-CLI, and it prints counts only.
 *
 * **One person's views, on each change** (release 2). `init()` hooks the four actions of the record
 * (`wpcpm_enrollment_made`, `wpcpm_enrollment_moved`, `wpcpm_enrollment_changed`, `wpcpm_mentor_rec_changed`), each
 * fired by the record's own writers once the person's lock is let go; every listener returns at once unless the site
 * keeps the record, and the fill fires none of them. Each rebuilds that person (`rebuild_person()`, `rebuild_set()`):
 * under the person's lock and then the views lock (`VIEWS_LOCK`, taken after a person's lock and never before one,
 * since the list view, the rosters and their counts, the mentors' lists and the directory are shared by many people),
 * with the record and the stored views read again, it rewrites the rosters of the school they are on and of the one
 * they left, the lists of their mentor and of the one they left, their account's keys (and the keys of an account a
 * record left, cleared when it holds no record) and the waiting-to-graduate stamp, and last their row of the list view;
 * a mentor record's change also reaches each of that mentor's students. When either lock is held, the person is tried
 * again at `shutdown`, and failing that by the single event `wpcpm_people_views_catchup` a minute later, whose one
 * argument is the key. A rebuild that fails never reaches the writer that fired the action: the change stays made,
 * and the catch-up puts the views right. Work that makes many changes runs inside `batch()`, which rebuilds the people
 * it changed once, after it.
 *
 * No email, no Airtable request, no network, no post or post meta written. The writers ask whether the account they
 * write to exists.
 */
final class WPCPM_People_Views {

	/** The list view: one row per live enrollment and per live mentor record, autoload off. */
	const OPT_LIST = 'wpcpm_people_list';

	/** The token only release 2's switch passes, to write the views before the setting is on. */
	const FOR_SWITCH = 'switch';

	/** The refusal of a writer while the site does not keep the record. */
	private const REFUSED = 'wpcpm_people_views_off';

	/** The registration answer a roster row's field of study is read from (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_FIELD_OF_STUDY = 'Your field of study';

	/** The registration answer a roster row's import key is read from (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_IMPORT_KEY = 'Site import key';

	/** The report answer a roster row's website is read from (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_WEBSITE = 'Personal Website URL';

	/** The report answer a roster row's contribution team is read from (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_TEAM = 'Main Contribution Team';

	/** The report answer a mentee row's and a program row's chat handle is read from (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_CHAT = 'Slack Name';

	/** The sponsorship answer that says a mentor is sponsored (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_SPONSORED = 'Sponsored';

	/** The sponsorship answer that says a mentor wants a sponsor (`WPCPM_People_Fill::COLUMNS`). */
	private const COLUMN_SPONSOR_LIST = 'Wants to be in the looking for sponsors list';

	/** The refusal of a writer handed an account that does not exist. */
	private const NO_ACCOUNT = 'wpcpm_people_views_account';

	/** The refusal of `write_mentees()` for an account that holds no live mentor record. */
	private const NO_MENTOR = 'wpcpm_people_views_no_mentor';

	/** The students sync's account keys (`WPCPM_Students_Sync::META_*`), named here so the class needs no sync loaded. */
	private const META_STUDENT_RECORD_ID   = 'wpcpm_student_record_id';
	private const META_STUDENT_PROGRAM     = 'wpcpm_student_program';
	private const META_STUDENT_MENTOR      = 'wpcpm_student_mentor';
	private const META_STUDENT_COURSE      = 'wpcpm_student_course';
	private const META_STUDENT_INSTITUTION = 'wpcpm_student_institution';
	private const META_STUDENT_ACTIVE      = 'wpcpm_student_active';

	/**
	 * The keys the class writes for a student's account, each deleted from an account that holds them and no live
	 * enrollment (`clear_account_keys()`); its active mark is written 0 instead.
	 */
	private const STUDENT_KEYS = array(
		self::META_STUDENT_RECORD_ID,
		self::META_STUDENT_PROGRAM,
		self::META_STUDENT_MENTOR,
		self::META_STUDENT_COURSE,
		self::META_STUDENT_INSTITUTION,
		self::META_STUDENT_UPDATED,
		self::META_STUDENT_PENDING,
	);

	/**
	 * The keys the class writes for a mentor's account (`WPCPM_Mentors_Sync::META_*`), the list first, each deleted
	 * from an account that holds them and no live mentor record; its active mark is written 0 instead.
	 */
	private const MENTOR_KEYS = array(
		'wpcpm_mentees',
		'wpcpm_mentees_updated',
		'wpcpm_mentor_record_id',
		'wpcpm_mentor_profile',
		'wpcpm_mentee_count',
		'wpcpm_mentee_past_count',
	);

	/** The most passes the command makes over the changes saved while it ran. */
	private const PASSES = 3;

	/** How long before its start the pass reads the history from, in seconds: servers' clocks differ. */
	private const CLOCK_SLACK = 300;

	/** The version the mentors sync stores its sponsorship index under. */
	private const SPONSORSHIP_VERSION = 1;

	/** Where a mentor's WordPress.org profile is, as the syncs write it. */
	private const PROFILE_BASE = 'https://profiles.wordpress.org/';

	/** The students sync's time of a student's last write (`WPCPM_Students_Sync::META_UPDATED`). */
	private const META_STUDENT_UPDATED = 'wpcpm_student_updated';

	/**
	 * The students sync's stamp of a student waiting to graduate (`WPCPM_Students_Sync::META_PENDING`): `at` and
	 * `before`, as the sync writes it.
	 */
	private const META_STUDENT_PENDING = 'wpcpm_student_pending_since';

	/**
	 * The single event that rebuilds one person's views a minute after the person's lock refused the rebuild twice,
	 * its one argument the key. Cleared at deactivation and at uninstall by this name.
	 */
	private const CATCHUP = 'wpcpm_people_views_catchup';

	/** How long after the second refusal the catch-up event runs, in seconds. */
	private const CATCHUP_AFTER = 60;

	/**
	 * The lock of the shared views (the list view, the rosters and their counts, the mentors' lists, the directory and
	 * the sponsorship index), a `WPCPM_Lock` row, never waited for, and always taken after a person's lock, never
	 * before one. Swept at uninstall with the other `wpcpm_people_` rows.
	 */
	private const VIEWS_LOCK = 'wpcpm_people_views';

	/** How long one person's rebuild may hold the views lock, in seconds. */
	private const VIEWS_LOCK_TTL = 30;

	/** How long the whole rebuild may hold the views lock for its shared writes, in seconds. */
	private const VIEWS_LOCK_WHOLE_TTL = 300;

	/**
	 * How many `batch()` calls are running, one inside another.
	 *
	 * @var int
	 */
	private static $batch_depth = 0;

	/**
	 * The keys the listeners noted while `batch()` runs, each with what it was before.
	 *
	 * @var array
	 */
	private static $batch_queue = array();

	/**
	 * The keys whose rebuild the person's lock refused in this request, each with what it was before, to be tried
	 * again at `shutdown`. Keys only: no name or address.
	 *
	 * @var array
	 */
	private static $waiting = array();

	/**
	 * Whether this request has hooked `retry_at_shutdown()`, once.
	 *
	 * @var bool
	 */
	private static $shutdown_hooked = false;

	/**
	 * The scans of this request, by post type: `changed` (the posts cache's last-changed value they were read under)
	 * and `records`. See `scan()`.
	 *
	 * @var array
	 */
	private static $scans = array();

	/**
	 * The profile reader's cache as `rebuild_all()` read it, by username, so a run reads it once per mentor and not
	 * once per student; null outside a run, when every read goes to the cache.
	 *
	 * @var array|null
	 */
	private static $profile_reads = null;

	/**
	 * The list view, built from the record now.
	 *
	 * @return array `built` (Unix time), `enrollments` (key => key, post_id, user_id, name, email, username, track,
	 *               state, institution, mentor, start, hours) and `mentors` (key => key, post_id, user_id, name,
	 *               email, state, country, since), each in post order, removed ones left out.
	 */
	public static function build_list(): array {
		$enrollments = array();

		foreach ( self::enrollment_records() as $record ) {
			$enrollments[ $record['key'] ] = self::list_enrollment_row( $record );
		}

		return array(
			'built'       => time(),
			'enrollments' => $enrollments,
			'mentors'     => self::mentor_rows(),
		);
	}

	/**
	 * The mentors of the list view, built from the record now: for a reader of the mentors alone, who would otherwise wait for
	 * every enrollment to be read too (1.123.186).
	 *
	 * @return array[] `build_list()`'s `mentors`.
	 */
	public static function mentor_rows(): array {
		$mentors = array();

		foreach ( self::mentor_records() as $record ) {
			$mentors[ $record['key'] ] = self::list_mentor_row( $record );
		}

		return $mentors;
	}

	/**
	 * One enrollment's row of the list view: the twelve fields a list or a count needs, and nothing else.
	 *
	 * @param array $record A live enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @return array
	 */
	private static function list_enrollment_row( array $record ): array {
		return array(
			'key'         => $record['key'],
			'post_id'     => $record['post_id'],
			'user_id'     => $record['user_id'],
			'name'        => self::text( $record['name'] ),
			'email'       => self::text( $record['email'] ),
			'username'    => self::text( $record['username'] ),
			'track'       => self::text( $record['track'] ),
			'state'       => self::text( $record['state'] ),
			'institution' => self::text( $record['institution'] ),
			'mentor'      => self::text( $record['mentor'] ),
			'start'       => self::text( $record['start'] ),
			'hours'       => self::text( $record['hours'] ),
		);
	}

	/**
	 * One mentor record's row of the list view: its eight fields, and nothing else.
	 *
	 * @param array $record A live mentor record, as `WPCPM_Mentor_Records::get()` answers it.
	 * @return array
	 */
	private static function list_mentor_row( array $record ): array {
		return array(
			'key'     => $record['key'],
			'post_id' => $record['post_id'],
			'user_id' => $record['user_id'],
			'name'    => self::text( $record['name'] ),
			'email'   => self::text( $record['email'] ),
			'state'   => self::text( $record['state'] ),
			'country' => self::text( $record['country'] ),
			'since'   => self::text( $record['since'] ),
		);
	}

	/**
	 * Put one record's row of the stored list view right, and only that row, never the whole build: replaced,
	 * added at the end, or, for a removed or gone record, dropped, in `build_list()`'s row shape, and the list stored
	 * with autoload off, its `built` time kept, since the other rows are as old as they were. With no list stored, the
	 * whole list is built and stored once (`write_list()`).
	 *
	 * @param mixed $key An enrollment key or an old Airtable ID it came from, or a mentor key.
	 * @return bool Whether the option holds the list as now computed for that row.
	 */
	public static function update_list_row( $key ): bool {
		$stored = get_option( self::OPT_LIST );

		if ( ! is_array( $stored ) || ! isset( $stored['enrollments'], $stored['mentors'] ) || ! is_array( $stored['enrollments'] ) || ! is_array( $stored['mentors'] ) ) {
			return self::write_list();
		}

		$stored = self::list_patched( $stored, $key );

		// update_option() answers false for a value it already holds as well as for a refused write.
		return update_option( self::OPT_LIST, $stored, false ) || get_option( self::OPT_LIST ) === $stored;
	}

	/**
	 * A stored list view with one record's row put right: replaced, added at the end, or, for a removed or gone
	 * record, dropped, in `build_list()`'s row shape.
	 *
	 * @param array $stored A stored list view.
	 * @param mixed $key    An enrollment key or an old Airtable ID it came from, or a mentor key.
	 * @return array
	 */
	private static function list_patched( array $stored, $key ): array {
		$post_id = WPCPM_People_Keys::is_enrollment_key( $key ) ? WPCPM_Enrollments::find_by_key( $key, true ) : 0;
		$record  = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;
		$group   = 'enrollments';

		if ( null === $record ) {
			$post_id = WPCPM_People_Keys::is_mentor_key( $key ) ? WPCPM_Mentor_Records::find_by_key( $key, true ) : 0;
			$record  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;
			$group   = 'mentors';
		}

		if ( null === $record ) {
			// No record holds the key any more: whatever row it had leaves the list.
			if ( is_string( $key ) ) {
				unset( $stored['enrollments'][ $key ], $stored['mentors'][ $key ] );
			}
		} elseif ( $record['removed'] ) {
			unset( $stored[ $group ][ $record['key'] ] );
		} else {
			$stored[ $group ][ $record['key'] ] = 'enrollments' === $group ? self::list_enrollment_row( $record ) : self::list_mentor_row( $record );
		}

		return $stored;
	}

	/**
	 * The stored list view, or one built now when none is stored. Writes nothing.
	 *
	 * @return array In `build_list()`'s shape.
	 */
	public static function list_view(): array {
		// A page asks for the list several times: taken apart once and kept while the option is the same.
		$stored = WPCPM_Read_Once::option(
			self::OPT_LIST,
			static function ( $stored ) {
				return is_array( $stored ) && isset( $stored['enrollments'], $stored['mentors'] ) && is_array( $stored['enrollments'] ) && is_array( $stored['mentors'] ) ? $stored : null;
			}
		);

		return null !== $stored ? $stored : self::build_list();
	}

	/**
	 * Build the list view and keep it, with autoload off. Allowed at any time: no reader reads it while the site
	 * does not keep the record.
	 *
	 * @return bool Whether the option holds the list built.
	 */
	public static function write_list(): bool {
		$list = self::build_list();

		// update_option() answers false for a value it already holds as well as for a refused write.
		return update_option( self::OPT_LIST, $list, false ) || get_option( self::OPT_LIST ) === $list;
	}

	/**
	 * One school's roster rows, computed from the record.
	 *
	 * @param mixed $institution An Institutions record ID.
	 * @return array Rows in `WPCPM_Roster_Index::KEYS`' shape, keyed by enrollment key; `array()` for a value that is
	 *               no record ID.
	 */
	public static function roster_rows_for( $institution ): array {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			return array();
		}

		$institution = trim( (string) $institution );
		$rows        = array();

		foreach ( self::roster_rows() as $record_id => $row ) {
			if ( $row['institution'] === $institution ) {
				$rows[ $record_id ] = $row;
			}
		}

		return $rows;
	}

	/**
	 * Every roster row, grouped as the students sync's `write_roster()` groups the Students table's.
	 *
	 * @return array `by_institution` (Institutions record ID => rows keyed by enrollment key), `unlinked` (the
	 *               rows that name no school) and `counts` (Institutions record ID => cohort key =>
	 *               `WPCPM_Cohort::participation()` of that school's rows, cohorts in `WPCPM_Cohort::compare()`'s order).
	 */
	public static function rosters(): array {
		$by_institution = array();
		$unlinked       = array();

		foreach ( self::roster_rows() as $record_id => $row ) {
			if ( WPCPM_Mentors_Sync::is_record_id( $row['institution'] ) ) {
				$by_institution[ $row['institution'] ][ $record_id ] = $row;
			} else {
				$unlinked[ $record_id ] = $row;
			}
		}

		$counts = array();

		foreach ( $by_institution as $institution => $rows ) {
			$keys = array();

			foreach ( $rows as $row ) {
				$keys[ WPCPM_Cohort::key( $row['start'] ) ] = true;
			}

			$keys = array_keys( $keys );
			usort( $keys, array( 'WPCPM_Cohort', 'compare' ) );

			$counts[ $institution ] = array();

			foreach ( $keys as $key ) {
				$counts[ $institution ][ $key ] = WPCPM_Cohort::participation( $rows, $key );
			}
		}

		return array(
			'by_institution' => $by_institution,
			'unlinked'       => $unlinked,
			'counts'         => $counts,
		);
	}

	/**
	 * Write every roster option from the record, through `WPCPM_Roster_Index::write_all()`: the rows, the rows with
	 * no school, the counts, the stored reconciliation unchanged (its numbers are about the two Airtable tables), and
	 * now as the read time.
	 *
	 * @param mixed $token `FOR_SWITCH` from the switch; anything else writes only while the site keeps the record.
	 * @return true|WP_Error `wpcpm_people_views_off` while the site does not keep the record, with nothing written.
	 */
	public static function write_rosters( $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		$rosters = self::rosters();

		WPCPM_Roster_Index::write_all(
			$rosters['by_institution'],
			$rosters['unlinked'],
			$rosters['counts'],
			WPCPM_Roster_Index::counts()['reconciliation'],
			time()
		);

		return true;
	}

	/**
	 * A mentor's list of students, as the mentors sync writes it into `wpcpm_mentees`: one row per live enrollment
	 * whose mentor is this key, current and past, from the one query of every enrollment.
	 *
	 * **Today's rule for who is on it** (plan section 11, item 70): an enrollment whose status is on one of the mentors
	 * sync's two lists (`WPCPM_Mentors_Sync::tracked_statuses()`, where a status on both counts as current), so a
	 * student waiting for a decision, not continuing, who did not complete, or Spam is on no list, as today. The list
	 * is computed for any mentor key, active or not.
	 *
	 * Each row holds the keys of the sync's row (`phase_reports()` less the two `phase_assign()` takes out), in its
	 * order: `record_id` is the enrollment key, `is_past` is whether its status is on the past list, `status` follows
	 * the roster rows' rule, `institution` is the school's name through the lookups the sync resolves its links by, and `link`,
	 * `accessibility` and `profile` are '' because the record holds none of them (plan section 5, item 7). A status in
	 * `WPCPM_Roster_Index::NEVER_SHOWN` (Spam, Duplicated) is left out as well. The mentors sync does not filter by
	 * it: the two agree only while neither status is on one of its lists, as neither is as shipped. Sorted by the
	 * sync's own `compare_mentees()`. Writes nothing; `write_mentees()` writes a list for an active mentor only.
	 *
	 * @param mixed $mentor_key A mentor key, as stored.
	 * @return array[] A list; `array()` for a value that is no mentor key.
	 */
	public static function mentees_for( $mentor_key ): array {
		if ( ! WPCPM_People_Keys::is_mentor_key( $mentor_key ) ) {
			return array();
		}

		$records = self::enrollments_by_mentor()[ $mentor_key ] ?? array();
		$tracked = WPCPM_Mentors_Sync::tracked_statuses();

		// A mentor's page asks for the list several times a student: it is made once while the enrollments, the tracks, the
		// settings' statuses and the schools' names are the same, so a change of any of them in this request is in the next one.
		return WPCPM_Read_Once::made(
			'mentees ' . $mentor_key,
			array( $records, class_exists( 'WPCPM_Tracks' ) ? WPCPM_Tracks::live() : array(), $tracked, WPCPM_Mentors_Sync::lookups() ),
			static function () use ( $records, $tracked ) {
				return self::mentees_from( $records, $tracked );
			}
		);
	}

	/**
	 * The live enrollments of each mentor, in post order: one pass over the scan, however many mentors are asked about.
	 *
	 * @return array[] Mentor key => records; '' holds the ones with no mentor.
	 */
	private static function enrollments_by_mentor(): array {
		$records = self::enrollment_records();

		return WPCPM_Read_Once::made(
			'enrollments by mentor',
			array( $records ),
			static function () use ( $records ) {
				$by_mentor = array();

				foreach ( $records as $record ) {
					$by_mentor[ self::text( $record['mentor'] ) ][] = $record;
				}

				return $by_mentor;
			}
		);
	}

	/**
	 * `mentees_for()`'s list, from the mentor's enrollments.
	 *
	 * @param array[] $records The mentor's live enrollments, in post order.
	 * @param array   $tracked `WPCPM_Mentors_Sync::tracked_statuses()`.
	 * @return array[]
	 */
	private static function mentees_from( array $records, array $tracked ): array {
		$tracks = self::track_statuses();
		$rows   = array();

		foreach ( $records as $record ) {
			$row = self::mentee_row( $record, $tracks, $tracked );

			if ( null !== $row ) {
				$rows[] = $row;
			}
		}

		usort( $rows, array( 'WPCPM_Mentors_Sync', 'compare_mentees' ) );

		return $rows;
	}

	/**
	 * A student's mentor card, as the students sync writes it into `wpcpm_student_mentor`, for one enrollment.
	 *
	 * @param mixed $enrollment_key An enrollment key, or an old Airtable ID it came from (`find_by_key()`).
	 * @return array The card, or `array()` for an enrollment with no mentor, one whose mentor record is gone or
	 *               removed, and a key no live enrollment holds.
	 */
	public static function mentor_card_for( $enrollment_key ): array {
		$post_id = WPCPM_Enrollments::find_by_key( $enrollment_key );
		$record  = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $record || $record['removed'] ) {
			return array();
		}

		return self::card_of( $record );
	}

	/**
	 * A person's account keys, as the two syncs write them (design 5, I8), computed for one account.
	 *
	 * **For a student** (an account that holds a live enrollment), every key follows one enrollment, chosen as the
	 * students sync chooses among an address's report rows (`followed()`, item 71): `wpcpm_student_record_id`, its
	 * key; `wpcpm_student_program`, its program row in the students sync's shape; `wpcpm_student_mentor`, its mentor
	 * card, with the profile facts of the stored card for the same mentor when the profile cache holds nothing at all
	 * (item 74); `wpcpm_student_course`, its status when that is on the current list and is not Paused or Pending
	 * graduation, as `remember_course()` writes one, and no key otherwise, so the stored course stays; `wpcpm_student_institution`, its
	 * school's record ID, or '' when it names none, which `write_account_keys()` deletes (item 72); and
	 * `wpcpm_student_active`, 1 only when its status is on the sync's current list, else 0 (item 70).
	 *
	 * **For a mentor** (an account that holds a live mentor record): `wpcpm_mentor_record_id`, `wpcpm_mentor_profile`
	 * (the record's profile cell, trimmed, as provisioning writes it), `wpcpm_mentor_active` (1 for an active record,
	 * else 0) and the two counts of `mentees_for()`, written for an inactive mentor too.
	 *
	 * For one person: the lookups by person are used here and nowhere else (plan section 11, item 44), `by_person()`
	 * once. An author that is no account any more is computed under the ID it carries (item 38). Of the account it
	 * reads two keys: `wpcpm_student_record_id`, for the stamp, and the stored `wpcpm_student_mentor`, only when the
	 * profile cache holds nothing at all for the mentor.
	 *
	 * **Without the profiles** (`$profiles` false, the report of differences' call): the card is built from the
	 * record alone, its profile facts empty, with no read of the profile reader's cache and nothing lent from the
	 * stored card, since core deletes an expired transient on read and the report must write nothing. Every other key
	 * is the same.
	 *
	 * @param mixed $user_id  An account's ID.
	 * @param bool  $profiles Whether the card carries the WordPress.org profile facts (true, as the syncs write it).
	 * @return array User meta key => value; `array()` for an account that holds neither.
	 */
	public static function account_keys_for( $user_id, $profiles = true ): array {
		$keys    = array();
		$records = self::records_of( $user_id );

		if ( array() !== $records ) {
			$tracks  = self::track_statuses();
			$tracked = WPCPM_Mentors_Sync::tracked_statuses();
			$chosen  = self::followed( $records, self::current_in( $records ), self::stamp_of( $user_id ), $tracks, $tracked );
			$status  = self::status_of( $chosen, $tracks );

			$keys[ self::META_STUDENT_RECORD_ID ] = $chosen['key'];
			$keys[ self::META_STUDENT_PROGRAM ]   = self::program_row( $chosen, $tracks, $tracked );
			$keys[ self::META_STUDENT_MENTOR ]    = $profiles ? self::lend_facts( self::card_of( $chosen ), $user_id ) : self::card_of( $chosen, false );

			// As `remember_course()`: a status on the current list that is not one of the two states on no track
			// names the course; any other leaves the key out, so the stored course stays.
			if ( in_array( $status, $tracked['active'], true ) && ! isset( WPCPM_Program::states()[ $status ] ) ) {
				$keys[ self::META_STUDENT_COURSE ] = $status;
			}

			$institution = self::text( $chosen['institution'] );

			$keys[ self::META_STUDENT_INSTITUTION ] = WPCPM_Mentors_Sync::is_record_id( $institution ) ? $institution : '';
			$keys[ self::META_STUDENT_ACTIVE ]      = 'active' === self::list_of( $chosen, $status, $tracked ) ? 1 : 0;
		}

		$mentor = self::mentor_of( $user_id );

		if ( null !== $mentor ) {
			$list = self::mentor_list( $mentor );

			$keys[ WPCPM_Mentors_Sync::META_RECORD_ID ]  = $mentor['key'];
			$keys[ WPCPM_Mentors_Sync::META_PROFILE ]    = self::text( $mentor['profile'] );
			$keys[ WPCPM_Mentors_Sync::META_ACTIVE ]     = WPCPM_Mentor_Records::ACTIVE === self::text( $mentor['state'] ) ? 1 : 0;
			$keys[ WPCPM_Mentors_Sync::META_COUNT ]      = $list['current'];
			$keys[ WPCPM_Mentors_Sync::META_PAST_COUNT ] = $list['past'];
		}

		return $keys;
	}

	/**
	 * An account's live enrollments: the lookup by person, once, for one person.
	 *
	 * @param mixed $user_id An account's ID.
	 * @return array[] Post ID => the enrollment, as `WPCPM_Enrollments::get()` answers it, in `by_person()`'s order.
	 */
	private static function records_of( $user_id ): array {
		$records = array();

		foreach ( WPCPM_Enrollments::by_person( $user_id ) as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && ! $record['removed'] ) {
				$records[ $post_id ] = $record;
			}
		}

		return $records;
	}

	/**
	 * The record ID an account is stamped with (`wpcpm_student_record_id`), trimmed; '' for none.
	 *
	 * @param mixed $user_id An account's ID.
	 * @return string
	 */
	private static function stamp_of( $user_id ): string {
		$stamped = get_user_meta( (int) $user_id, self::META_STUDENT_RECORD_ID, true );

		return is_scalar( $stamped ) ? trim( (string) $stamped ) : '';
	}

	/**
	 * The public list of active mentors, in `WPCPM_Mentor_Directory::OPTION`'s shape, from the one query of every
	 * mentor record.
	 *
	 * A row per active record with a name, keyed by its key: the name, the profile's address made from the username
	 * as `WPCPM_Mentor_Directory::row()` makes it, the country's name (as stored, or from the countries map for a
	 * record ID, `country_of()`), the languages by name
	 * (a record ID among them left out, as the directory leaves out one it cannot name), and whether the record's
	 * sponsorship says Sponsored.
	 *
	 * @return array `v`, `read` (now) and `rows`.
	 */
	public static function directory(): array {
		$countries = class_exists( 'WPCPM_Countries' ) ? WPCPM_Countries::all() : array();
		$rows      = array();

		foreach ( self::mentor_records() as $record ) {
			$name = self::text( $record['name'] );

			if ( WPCPM_Mentor_Records::ACTIVE !== self::text( $record['state'] ) || '' === $name ) {
				continue;
			}

			$username = class_exists( 'WPCPM_Mentor_Checker_Profile' ) ? WPCPM_Mentor_Checker_Profile::normalize_username( self::text( $record['profile'] ) ) : WPCPM_Mentors_Sync::wporg_username( $record['profile'] );

			$rows[ $record['key'] ] = array(
				'name'      => $name,
				'profile'   => '' === $username ? '' : self::PROFILE_BASE . rawurlencode( $username ) . '/',
				'country'   => self::country_of( $record['country'], $countries ),
				'languages' => self::names_of( $record['languages'] ),
				'sponsored' => 'Yes' === self::cell( $record['sponsorship'], self::COLUMN_SPONSORED ),
			);
		}

		return array(
			'v'    => WPCPM_Mentor_Directory::VERSION,
			'read' => time(),
			'rows' => $rows,
		);
	}

	/**
	 * Every active mentor's sponsorship facts, in `WPCPM_Mentors_Sync::OPT_SPONSORSHIP`'s shape, from the one query
	 * of every mentor record. The sync reads Active mentors only, so only active records are listed, each under the
	 * mentor status the sync reads by.
	 *
	 * @return array `v`, `read` (now) and `rows` (key => `name`, `profile`, `status`, `user_id`, `sponsored`, `wants`,
	 *               `expertise`, the types `WPCPM_Mentors_Sync::sponsorship_row()` gives).
	 */
	public static function sponsorship(): array {
		$status = class_exists( 'WPCPM_Settings' ) ? (string) WPCPM_Settings::get_value( 'mentor_status', 'Active' ) : 'Active';
		$rows   = array();

		foreach ( self::mentor_records() as $record ) {
			if ( WPCPM_Mentor_Records::ACTIVE !== self::text( $record['state'] ) ) {
				continue;
			}

			$expertise = $record['expertise'];
			$expertise = is_array( $expertise ) ? array_values( array_filter( array_map( 'strval', $expertise ) ) ) : ( '' === self::text( $expertise ) ? array() : array( self::text( $expertise ) ) );

			$rows[ $record['key'] ] = array(
				'name'      => self::text( $record['name'] ),
				'profile'   => self::text( $record['profile'] ),
				'status'    => $status,
				'user_id'   => (int) $record['user_id'],
				'sponsored' => 'Yes' === self::cell( $record['sponsorship'], self::COLUMN_SPONSORED ),
				'wants'     => 'Yes' === self::cell( $record['sponsorship'], self::COLUMN_SPONSOR_LIST ),
				'expertise' => $expertise,
			);
		}

		return array(
			'v'    => self::SPONSORSHIP_VERSION,
			'read' => time(),
			'rows' => $rows,
		);
	}

	/**
	 * Write one mentor's list as the mentors sync does: `wpcpm_mentees` (slashed, since user meta unslashes what it
	 * is handed), the current and the past counts, and the time. The list is written for an active record only: for
	 * an inactive one it is deleted, as the mentors sync's revoke deletes it, and the two counts computed and the time
	 * are written; for an account with no live record it is deleted too, so it fails closed. An empty list of an
	 * active mentor is written empty.
	 *
	 * @param mixed $mentor_user_id The mentor's account.
	 * @param mixed $token          `FOR_SWITCH` from the switch; anything else writes only while the site keeps the
	 *                              record.
	 * @return true|WP_Error `wpcpm_people_views_off` while the site does not keep the record;
	 *                       `wpcpm_people_views_account` for an account that does not exist;
	 *                       `wpcpm_people_views_no_mentor` for one with no live mentor record, its list deleted and
	 *                       nothing written. With the setting off and no token nothing is written or deleted.
	 */
	public static function write_mentees( $mentor_user_id, $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		$user_id = self::existing_account( $mentor_user_id );

		if ( 0 === $user_id ) {
			return self::no_account();
		}

		$mentor = self::mentor_of( $user_id );

		// The list is what lets an account read a student's report (`WPCPM_Student_Report_Form::rest_permission()`,
		// `audience_for()`), whatever its role or flag: an account with no live record, or an inactive one, holds
		// none, as the mentors sync's revoke deletes it. Deleted, so it fails closed.
		if ( null === $mentor ) {
			delete_user_meta( $user_id, WPCPM_Mentors_Sync::META_MENTEES );

			return new WP_Error( self::NO_MENTOR, __( 'That account holds no mentor record, so no list was written.', 'wpcredits-program-manager' ) );
		}

		$list = self::mentor_list( $mentor );

		if ( WPCPM_Mentor_Records::ACTIVE === self::text( $mentor['state'] ) ) {
			update_user_meta( $user_id, WPCPM_Mentors_Sync::META_MENTEES, wp_slash( $list['rows'] ) );
		} else {
			delete_user_meta( $user_id, WPCPM_Mentors_Sync::META_MENTEES );
		}

		update_user_meta( $user_id, WPCPM_Mentors_Sync::META_COUNT, $list['current'] );
		update_user_meta( $user_id, WPCPM_Mentors_Sync::META_PAST_COUNT, $list['past'] );
		update_user_meta( $user_id, WPCPM_Mentors_Sync::META_UPDATED, time() );

		return true;
	}

	/**
	 * Write one account's keys, `account_keys_for()`'s, each slashed, as the syncs write them. Writes only those
	 * keys: no role, no password, no address, no core field. It deletes one key only, the institution stamp when the
	 * enrollment names no school, as the students sync does; a key the answer leaves out (a course never known)
	 * keeps what it holds.
	 *
	 * @param mixed $user_id An account's ID.
	 * @param mixed $token   `FOR_SWITCH` from the switch; anything else writes only while the site keeps the record.
	 * @return true|WP_Error `wpcpm_people_views_off` while the site does not keep the record;
	 *                       `wpcpm_people_views_account` for an account that does not exist, such as the author an
	 *                       enrollment still carries after its account was deleted (item 38). Nothing is written then.
	 */
	public static function write_account_keys( $user_id, $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		$user_id = self::existing_account( $user_id );

		if ( 0 === $user_id ) {
			return self::no_account();
		}

		$student = false;

		foreach ( self::account_keys_for( $user_id ) as $key => $value ) {
			// Deleted, never written empty: `meta_value => ''` matches every empty stamp, so an empty one is a fence
			// that fails open (`WPCPM_Students_Sync::META_INSTITUTION`). The one key ever deleted here.
			if ( self::META_STUDENT_INSTITUTION === $key && '' === $value ) {
				delete_user_meta( $user_id, $key );
				continue;
			}

			update_user_meta( $user_id, $key, wp_slash( $value ) );

			$student = $student || self::META_STUDENT_RECORD_ID === $key;
		}

		// The time of the write, as the students sync stamps a student it writes; a builder holds no clock.
		if ( $student ) {
			update_user_meta( $user_id, self::META_STUDENT_UPDATED, time() );
		}

		return true;
	}

	/**
	 * Write the mentor directory through `WPCPM_Mentor_Directory::store()` and the sponsorship index, each with
	 * autoload off, as the mentors sync writes them.
	 *
	 * @param mixed $token `FOR_SWITCH` from the switch; anything else writes only while the site keeps the record.
	 * @return true|WP_Error `wpcpm_people_views_off` while the site does not keep the record, with nothing written.
	 */
	public static function write_directory( $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		WPCPM_Mentor_Directory::store( self::directory()['rows'] );
		update_option( WPCPM_Mentors_Sync::OPT_SPONSORSHIP, self::sponsorship(), false );

		return true;
	}

	/**
	 * Write every view and every account's keys from the record, in one run (plan frame 4.9).
	 *
	 * In this order: the list view; every roster option; the directory and the sponsorship index; the list of every
	 * live mentor record's account, each once; then the keys of every account that is the author of a live enrollment
	 * or mentor record, each once, the stamp `wpcpm_student_record_id` among them; last, every account that holds a
	 * mentor's list, a student's stamp or a mentor's stamp (the views' one query of accounts, by those three meta keys)
	 * and is the author of no live record of a kind has that kind's keys cleared (`clear_account_keys()`), so a stale
	 * list, stamp or program row goes. An account that holds a closed enrollment is its author, written and not cleared.
	 * Every writer is called with the token given. An author of 0 (an enrollment held by an address with no account)
	 * is no account and is passed over; an author whose account is gone is refused by the writer and counted under
	 * `refused`.
	 *
	 * The list view, the rosters, the directory and the mentors' lists are written under the views lock (`VIEWS_LOCK`),
	 * so no person's rebuild writes one of them between this run's read and its write; it is let go before the
	 * accounts' keys, each the person's own. The record is scanned once for the whole run (`scan()`), and the profile
	 * reader's cache is read once per mentor. No network call, no email, no history row: the views are copies of the
	 * record, and the run names no actor.
	 *
	 * @param mixed $token `FOR_SWITCH` from the switch; anything else runs only while the site keeps the record.
	 * @return array|WP_Error `list` (bool, whether the list view was written), `rosters` (the schools whose roster
	 *                        holds rows), `mentors` (the lists written: an active mentor's; an inactive one's is
	 *                        deleted and not counted), `accounts` (the accounts whose keys were written), `refused`
	 *                        (account ID => `wpcpm_people_views_account`, in the order met), `cleared` (the accounts
	 *                        cleared of a student's or a mentor's keys, each once) and `seconds`;
	 *                        `wpcpm_people_views_off` while the site does not keep the record, with nothing written,
	 *                        and the same, with what was written so far kept, when the setting is turned off mid-run;
	 *                        `wpcpm_people_views_busy` while another request holds the views lock, with nothing
	 *                        written.
	 */
	public static function rebuild_all( $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		$started = microtime( true );
		$answer  = array(
			'list'     => false,
			'rosters'  => 0,
			'mentors'  => 0,
			'accounts' => 0,
			'refused'  => array(),
			'cleared'  => 0,
			'seconds'  => 0.0,
		);

		// The shared views are written under the views lock, so no person's rebuild writes one between this run's read
		// and its write; the accounts' keys after it, each the person's own.
		$views = WPCPM_Lock::take( self::VIEWS_LOCK, self::VIEWS_LOCK_WHOLE_TTL );

		if ( '' === $views ) {
			return self::views_busy();
		}

		// A scan this process took before the lock, a cron run's say, is not what is written: the record is read again.
		self::$scans = array();
		self::flush_runtime();

		self::$profile_reads = array();

		try {
			$answer['list'] = self::write_list();

			$done = self::write_rosters( $token );

			if ( is_wp_error( $done ) ) {
				return $done;
			}

			$answer['rosters'] = count( WPCPM_Roster_Index::counts()['institutions'] );

			$done = self::write_directory( $token );

			if ( is_wp_error( $done ) ) {
				return $done;
			}

			// Asked before any key is written, so the answer is the accounts that held a key before this run.
			$holders = self::key_holders();
			$mentors = array();

			foreach ( self::mentor_records() as $record ) {
				$user_id = (int) $record['user_id'];

				if ( $user_id <= 0 || isset( $mentors[ $user_id ] ) ) {
					continue;
				}

				$mentors[ $user_id ] = true;

				$done = self::write_mentees( $user_id, $token );

				if ( true === $done ) {
					// An inactive mentor's list is deleted, not written.
					if ( WPCPM_Mentor_Records::ACTIVE === self::text( $record['state'] ) ) {
						++$answer['mentors'];
					}

					continue;
				}

				if ( self::REFUSED === $done->get_error_code() ) {
					return $done;
				}

				self::note_refused( $answer['refused'], $user_id, $done );
			}

			WPCPM_Lock::release( self::VIEWS_LOCK, $views );
			$views = '';

			foreach ( self::authors( true ) as $user_id ) {
				$done = self::write_account_keys( $user_id, $token );

				if ( true === $done ) {
					++$answer['accounts'];
					continue;
				}

				if ( self::REFUSED === $done->get_error_code() ) {
					return $done;
				}

				self::note_refused( $answer['refused'], $user_id, $done );
			}

			$students = array_flip( self::authors( false ) );

			foreach ( $holders as $user_id ) {
				if ( isset( $students[ $user_id ], $mentors[ $user_id ] ) ) {
					continue;
				}

				if ( ! self::may_write( $token ) ) {
					return self::refused();
				}

				$done = self::clear_kinds( $user_id, isset( $students[ $user_id ] ), isset( $mentors[ $user_id ] ) );

				if ( $done['student'] || $done['mentor'] ) {
					++$answer['cleared'];
				}
			}
		} finally {
			self::$profile_reads = null;

			if ( '' !== $views ) {
				WPCPM_Lock::release( self::VIEWS_LOCK, $views );
			}
		}

		$answer['seconds'] = round( microtime( true ) - $started, 3 );

		return $answer;
	}

	/**
	 * Set each student account's stamp `wpcpm_student_record_id` to the key `account_keys_for()` chooses (design 8.4,
	 * step 5): for each author of a live enrollment, once, written only when it differs from the stored one, compared
	 * exactly; and delete the stamp of every account that holds one and is the author of no live enrollment, since a
	 * stamp opens the record it names. Both count as changed. After `rebuild_all()`, which writes the stamp among the
	 * keys and clears a stale one, it changes none: its count of 0 is the check that the rebuild left none behind. An
	 * account that does not exist is passed over and not counted. It reads no profile.
	 *
	 * @param mixed $token `FOR_SWITCH` from the switch; anything else runs only while the site keeps the record.
	 * @return array|WP_Error `accounts` (how many it looked at) and `changed`; `wpcpm_people_views_off` while the site
	 *                        does not keep the record, with nothing written.
	 */
	public static function write_stamps( $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		$answer = array(
			'accounts' => 0,
			'changed'  => 0,
		);

		foreach ( self::authors( false ) as $user_id ) {
			if ( 0 === self::existing_account( $user_id ) ) {
				continue;
			}

			$keys = self::account_keys_for( $user_id, false );

			if ( ! isset( $keys[ self::META_STUDENT_RECORD_ID ] ) ) {
				continue;
			}

			++$answer['accounts'];

			$stored = get_user_meta( $user_id, self::META_STUDENT_RECORD_ID, true );

			// Compared exactly, as a key is: a padded stamp is not the key and is written.
			if ( is_string( $stored ) && $stored === $keys[ self::META_STUDENT_RECORD_ID ] ) {
				continue;
			}

			update_user_meta( $user_id, self::META_STUDENT_RECORD_ID, wp_slash( $keys[ self::META_STUDENT_RECORD_ID ] ) );

			++$answer['changed'];
		}

		$authors = array_flip( self::authors( false ) );
		$holders = get_users(
			array(
				'meta_key'    => self::META_STUDENT_RECORD_ID,
				'fields'      => 'ID',
				'count_total' => false,
			)
		);

		foreach ( (array) $holders as $user_id ) {
			$user_id = is_numeric( $user_id ) ? (int) $user_id : 0;

			if ( $user_id <= 0 || isset( $authors[ $user_id ] ) ) {
				continue;
			}

			++$answer['accounts'];

			delete_user_meta( $user_id, self::META_STUDENT_RECORD_ID );

			++$answer['changed'];
		}

		return $answer;
	}

	/**
	 * Clear the keys of an account that holds no live record of a kind: with no live enrollment of which it is the
	 * author, every key the class writes for a student's account is deleted, the stamp among them, and `wpcpm_student_active` is written 0 as the students sync's revoke writes it; with no live mentor
	 * record, the mentor's list and keys are deleted and `wpcpm_mentor_active` is written 0 as the mentors sync's revoke
	 * writes it. A missing mark reads as active, so it is written, never deleted. A kind is cleared only when the
	 * account holds one of its keys, so an account cleared once is cleared of nothing the next time. No role is changed.
	 * For the whole rebuild, and for the per-person rebuild of the account a record left.
	 *
	 * @param mixed $user_id An account's ID.
	 * @param mixed $token   `FOR_SWITCH` from the switch; anything else clears only while the site keeps the record.
	 * @return array|WP_Error `student` and `mentor`, each whether that kind was cleared;
	 *                        `wpcpm_people_views_off` while the site does not keep the record, and
	 *                        `wpcpm_people_views_account` for an account that does not exist, each with nothing read
	 *                        of the record and nothing written.
	 */
	public static function clear_account_keys( $user_id, $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		$user_id = self::existing_account( $user_id );

		if ( 0 === $user_id ) {
			return self::no_account();
		}

		return self::clear_kinds( $user_id, array() !== self::records_of( $user_id ), null !== self::mentor_of( $user_id ) );
	}

	/**
	 * How many accounts a whole rebuild would clear now (`rebuild_all()`'s `cleared`), for the switch's dry run to
	 * show before anyone commits: the same query of accounts and the same test as the clearing, one count per account
	 * whatever it would lose. It writes nothing and takes no lock.
	 *
	 * @param mixed $token `FOR_SWITCH` from the switch; anything else answers only while the site keeps the record.
	 * @return int|WP_Error The count; `wpcpm_people_views_off` while the site does not keep the record, with nothing
	 *                      read.
	 */
	public static function to_clear( $token = '' ) {
		if ( ! self::may_write( $token ) ) {
			return self::refused();
		}

		$students = array_flip( self::authors( false ) );
		$mentors  = array();
		$count    = 0;

		foreach ( self::mentor_records() as $record ) {
			if ( (int) $record['user_id'] > 0 ) {
				$mentors[ (int) $record['user_id'] ] = true;
			}
		}

		foreach ( self::key_holders() as $user_id ) {
			if ( isset( $students[ $user_id ], $mentors[ $user_id ] ) ) {
				continue;
			}

			$would = self::clear_kinds( $user_id, isset( $students[ $user_id ] ), isset( $mentors[ $user_id ] ), false );

			if ( $would['student'] || $would['mentor'] ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * The clearing of `clear_account_keys()`, told which kinds the account holds a live record of.
	 *
	 * @param int  $user_id      An existing account.
	 * @param bool $student_live Whether it is the author of a live enrollment.
	 * @param bool $mentor_live  Whether it is the author of a live mentor record.
	 * @param bool $write        False to write nothing and only say what would be cleared.
	 * @return array `student` and `mentor`, each whether that kind was cleared, or would be.
	 */
	private static function clear_kinds( $user_id, $student_live, $mentor_live, $write = true ): array {
		$cleared = array(
			'student' => false,
			'mentor'  => false,
		);

		foreach ( array(
			'mentor'  => array( $mentor_live, self::MENTOR_KEYS, WPCPM_Mentors_Sync::META_ACTIVE ),
			'student' => array( $student_live, self::STUDENT_KEYS, self::META_STUDENT_ACTIVE ),
		) as $kind => $clearing ) {
			list( $live, $keys, $active ) = $clearing;

			if ( $live ) {
				continue;
			}

			foreach ( $keys as $key ) {
				$held = get_user_meta( $user_id, $key, true );

				if ( '' === $held || false === $held || array() === $held ) {
					continue;
				}

				$cleared[ $kind ] = true;

				if ( $write ) {
					delete_user_meta( $user_id, $key );
				}
			}

			if ( $cleared[ $kind ] && $write ) {
				update_user_meta( $user_id, $active, 0 );
			}
		}

		return $cleared;
	}

	/**
	 * Hook the four actions of the record and the catch-up event (plan frame 4.9). Each listener returns at once
	 * unless the site keeps the record, so with the setting off nothing here reads or writes anything.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wpcpm_enrollment_made', array( __CLASS__, 'on_enrollment_made' ), 10, 4 );
		add_action( 'wpcpm_enrollment_moved', array( __CLASS__, 'on_enrollment_moved' ), 10, 4 );
		add_action( 'wpcpm_enrollment_changed', array( __CLASS__, 'on_enrollment_changed' ), 10, 3 );
		add_action( 'wpcpm_mentor_rec_changed', array( __CLASS__, 'on_mentor_rec_changed' ), 10, 3 );
		add_action( self::CATCHUP, array( __CLASS__, 'catch_up' ), 10, 1 );
	}

	/**
	 * `wpcpm_enrollment_made`: an enrollment made on the site reaches the views.
	 *
	 * @param mixed $key    The enrollment's key.
	 * @param mixed $state  Its state.
	 * @param mixed $actor  Who made it.
	 * @param mixed $source Where it came from.
	 * @return void
	 */
	public static function on_enrollment_made( $key, $state, $actor, $source ): void {
		if ( ! WPCPM_People::on_site() ) {
			return;
		}

		unset( $state, $actor, $source );

		self::follow( $key, array() );
	}

	/**
	 * `wpcpm_enrollment_moved`: an enrollment's new state reaches the views.
	 *
	 * @param mixed $key   The enrollment's key.
	 * @param mixed $from  The state before.
	 * @param mixed $to    The state after.
	 * @param mixed $actor Who moved it.
	 * @return void
	 */
	public static function on_enrollment_moved( $key, $from, $to, $actor ): void {
		if ( ! WPCPM_People::on_site() ) {
			return;
		}

		unset( $from, $to, $actor );

		self::follow( $key, array() );
	}

	/**
	 * `wpcpm_enrollment_changed`: an enrollment's changed fields reach the views, and the school and the mentor it
	 * left are rebuilt too, read from the change's `from`.
	 *
	 * @param mixed $key     The enrollment's key.
	 * @param mixed $changes Field => `array( 'from' => ..., 'to' => ... )`.
	 * @param mixed $actor   Who changed it.
	 * @return void
	 */
	public static function on_enrollment_changed( $key, $changes, $actor ): void {
		if ( ! WPCPM_People::on_site() ) {
			return;
		}

		if ( is_array( $changes ) && array( 'feedback' ) === array_keys( $changes ) ) {
			return;
		}

		unset( $actor );

		$before = array();

		foreach ( array( 'institution', 'mentor', 'user_id' ) as $field ) {
			if ( is_array( $changes ) && isset( $changes[ $field ] ) && is_array( $changes[ $field ] ) && array_key_exists( 'from', $changes[ $field ] ) ) {
				$before[ $field ] = $changes[ $field ]['from'];
			}
		}

		self::follow( $key, $before );
	}

	/**
	 * `wpcpm_mentor_rec_changed`: a mentor record's change reaches the mentor's list and keys, the directory and the
	 * sponsorship index. A removed record is read as removed: its row leaves the list view and its list is deleted. The
	 * hours a mentor gave and how many students they can take are on none of them, so a save of those alone rebuilds
	 * nothing.
	 *
	 * @param mixed $key     The mentor key.
	 * @param mixed $changes Field => `array( 'from' => ..., 'to' => ... )`.
	 * @param mixed $actor   Who changed it.
	 * @return void
	 */
	public static function on_mentor_rec_changed( $key, $changes, $actor ): void {
		if ( ! WPCPM_People::on_site() ) {
			return;
		}

		if ( is_array( $changes ) && array() !== $changes && array() === array_diff( array_keys( $changes ), array( 'given', 'places' ) ) ) {
			return;
		}

		unset( $actor );

		// The account the record left, when the change moved it: its keys are cleared with the rebuild.
		$before = array();

		if ( is_array( $changes ) && isset( $changes['user_id'] ) && is_array( $changes['user_id'] ) && array_key_exists( 'from', $changes['user_id'] ) ) {
			$before['user_id'] = $changes['user_id']['from'];
		}

		self::follow( $key, $before );
	}

	/**
	 * The catch-up event: one person's rebuild, a minute after it was refused in the action and again at `shutdown`.
	 * What the person was before is read from the stored list view, whose row a refused or failed rebuild never
	 * changed. A person refused once more books the next one; a fault is kept to itself and books nothing, so a cron
	 * run goes on to its next event: the daily whole rebuild puts it right.
	 *
	 * @param mixed $key The enrollment or mentor key.
	 * @return void
	 */
	public static function catch_up( $key ): void {
		if ( ! WPCPM_People::on_site() ) {
			return;
		}

		if ( ! is_string( $key ) ) {
			return;
		}

		try {
			$done = self::rebuild_set( array( $key => array() ) );
		} catch ( \Throwable $fault ) {
			unset( $fault );
			return;
		}

		foreach ( array_keys( $done['deferred'] ) as $waiting ) {
			self::book_catch_up( (string) $waiting );
		}
	}

	/**
	 * At `shutdown`, the people whose rebuild was refused in this request, rebuilt together once more; each refused
	 * again books the catch-up event for its key, and so does each of them when the rebuild fails. Hooked by the first
	 * refusal of a request, and by nothing else.
	 *
	 * @return void
	 */
	public static function retry_at_shutdown(): void {
		$waiting = self::$waiting;

		// A batch still open at shutdown is one whose request died inside its work (a fatal error runs no `finally`):
		// what it noted is rebuilt here with the rest.
		foreach ( self::$batch_queue as $key => $before ) {
			$waiting[ $key ] = self::merged( isset( $waiting[ $key ] ) ? $waiting[ $key ] : array(), $before );
		}

		self::$waiting     = array();
		self::$batch_queue = array();

		if ( array() === $waiting ) {
			return;
		}

		try {
			$done = self::rebuild_set( $waiting );
		} catch ( \Throwable $fault ) {
			unset( $fault );

			foreach ( array_keys( $waiting ) as $key ) {
				self::book_catch_up( (string) $key );
			}

			return;
		}

		foreach ( array_keys( $done['deferred'] ) as $key ) {
			self::book_catch_up( (string) $key );
		}
	}

	/**
	 * Run work that makes many changes, and rebuild the people it changed once, after it: for a school's import, the
	 * hourly run of registrations and the daily run. While `$work` runs, the listeners
	 * only note each key with what it was before; when it returns or throws, the people noted are rebuilt in one
	 * pass (`rebuild_set()`: the views lock once, one scan, each school's roster, mentor's list and account written
	 * once, the list view once), then what `$work` answered is answered, or what it threw is thrown on. A call inside
	 * another rebuilds at the outermost. With the setting off it runs `$work` and nothing else.
	 *
	 * @param callable $work The changes, called with no arguments.
	 * @return mixed What `$work` answers.
	 * @throws \Throwable What `$work` throws, after the rebuild of what it changed.
	 */
	public static function batch( callable $work ) {
		if ( ! WPCPM_People::on_site() ) {
			return $work();
		}

		++self::$batch_depth;

		try {
			return $work();
		} finally {
			--self::$batch_depth;

			if ( 0 === self::$batch_depth && array() !== self::$batch_queue ) {
				$queued            = self::$batch_queue;
				self::$batch_queue = array();

				try {
					$done = self::rebuild_set( $queued );
					self::wait( $done['deferred'] );
				} catch ( \Throwable $fault ) {
					unset( $fault );

					foreach ( array_keys( $queued ) as $key ) {
						self::book_catch_up( (string) $key );
					}
				}
			}
		}
	}

	/**
	 * Rebuild one person's views from the record, for one change (plan frame 4.9): `rebuild_set()` of that one key.
	 * A person it could not lock waits for this request's `shutdown` try, and so does each student of a mentor whose
	 * lock was held.
	 *
	 * @param mixed $key    An enrollment key, an old Airtable ID it came from, or a mentor key.
	 * @param array $before `institution`, `mentor` and `user_id`: a value or a list of values the enrollment held
	 *                      before.
	 * @return true|WP_Error True, also for a key no record holds (its list view row is dropped);
	 *                       `wpcpm_people_views_off` while the site does not keep the record, with nothing read or
	 *                       written; `wpcpm_person_locked` while another request holds the person's lock, and
	 *                       `wpcpm_people_views_busy` while another holds the views lock, each with nothing shared
	 *                       written and the person waiting for `shutdown`.
	 */
	public static function rebuild_person( $key, array $before = array() ) {
		if ( ! self::on_site() ) {
			return self::refused();
		}

		if ( ! is_string( $key ) || ( ! WPCPM_People_Keys::is_enrollment_key( $key ) && ! WPCPM_People_Keys::is_mentor_key( $key ) ) ) {
			return true;
		}

		$done = self::rebuild_set( array( $key => $before ) );

		self::wait( $done['deferred'] );

		if ( null !== $done['error'] ) {
			return $done['error'];
		}

		$own = isset( $done['own'][ $key ] ) ? $done['own'][ $key ] : $key;

		if ( isset( $done['deferred'][ $own ] ) ) {
			return 'views' === $done['refused'] ? self::views_busy() : self::person_locked();
		}

		return true;
	}

	/**
	 * Rebuild a set of people from the record, each shared view once (plan frame 4.9).
	 *
	 * **Who.** Each key's record, found by its key, a removed one included. A mentor record brings in each student the
	 * stored list view names with that mentor, so a change or an erasure of the mentor reaches their cards and their
	 * schools' rosters. A key no record holds only leaves the list view.
	 *
	 * **The locks, in this order.** Each person's lock (`WPCPM_Enrollments::lock_name()`, by account, or by address for
	 * a record no account holds), not waiting; a person whose lock is held, or whose record names another person once
	 * the lock is taken (an account given meanwhile), is deferred. Then the views lock, `VIEWS_LOCK`, not waiting, and
	 * never before a person's: the list view, a school's roster and the counts, a mentor's list and the directory are
	 * shared by many people, and two rebuilds writing one of them from two reads lose a change. Taken, the scan and the
	 * request's caches are let go, so the record and the stored views are read again, newer than every change saved
	 * before the lock. Refused, the accounts' keys are still written, under their persons' locks alone, and every
	 * person is deferred, for the shared views.
	 *
	 * **What, in this order.** The roster of every school a person is at or was at (`$before`, and the stored list
	 * view's row, which a refused or failed rebuild never changed), each once; the list of every mentor a student has
	 * or had, and of a mentor record's own account, each once; the directory and the sponsorship index when a mentor
	 * record is among them; each account's keys once, the account a record left among them (cleared,
	 * `clear_account_keys()`, when it holds no live record of a kind) and the waiting-to-graduate stamp; last, the
	 * list view's rows, in one write, so a rebuild cut short leaves the row that names what the person left.
	 *
	 * @param array $people Key => what it was before (`institution`, `mentor`, `user_id`: a value or a list).
	 * @return array `error` (`wpcpm_people_views_off`, or null), `deferred` (own key => before: the people to try
	 *               again), `refused` (`person` or `views`, why the last was deferred, '' for none) and `own` (each key
	 *               given => its record's own key).
	 */
	private static function rebuild_set( array $people ): array {
		$answer = array(
			'error'    => null,
			'deferred' => array(),
			'refused'  => '',
			'own'      => array(),
		);

		if ( ! self::on_site() ) {
			$answer['error'] = self::refused();
			return $answer;
		}

		$subjects = array();
		$gone     = array();

		foreach ( $people as $key => $before ) {
			$own = self::subject( $subjects, $gone, (string) $key, is_array( $before ) ? $before : array() );

			$answer['own'][ (string) $key ] = $own;
		}

		// A mentor's students, as the stored list view names them: each joins the set with nothing before. The list is
		// read here only for a mentor record.
		$stored = null;

		foreach ( $subjects as $subject ) {
			if ( 'mentor' !== $subject['type'] ) {
				continue;
			}

			$stored = null === $stored ? get_option( self::OPT_LIST ) : $stored;

			if ( ! is_array( $stored ) || ! isset( $stored['enrollments'] ) || ! is_array( $stored['enrollments'] ) ) {
				continue;
			}

			foreach ( $stored['enrollments'] as $row ) {
				if ( is_array( $row ) && isset( $row['mentor'], $row['key'] ) && $row['mentor'] === $subject['key'] && ! isset( $subjects[ $row['key'] ] ) ) {
					self::subject( $subjects, $gone, (string) $row['key'], array(), true );
				}
			}
		}

		$held = array();
		$list = get_option( self::OPT_LIST );

		try {
			foreach ( $subjects as $own => $subject ) {
				// A mentor's student is not locked for the length of the set: its rows are written from the record as it
				// stands, and its own keys after the shared writes, under its lock alone.
				if ( $subject['follower'] ) {
					continue;
				}

				$name = $subject['lock'];

				if ( ! isset( $held[ $name ] ) ) {
					$held[ $name ] = WPCPM_Lock::take( $name, WPCPM_Enrollments::LOCK_TTL );
				}

				$now  = '' === $held[ $name ] ? null : self::read_subject( $subject );
				$left = null === $now ? array() : self::accounts_left( $now, $list );

				// The account the record left is another person: its lock too, not waiting.
				foreach ( $left as $account ) {
					$other = WPCPM_Enrollments::lock_name( $account );

					if ( ! isset( $held[ $other ] ) ) {
						$held[ $other ] = WPCPM_Lock::take( $other, WPCPM_Enrollments::LOCK_TTL );
					}

					if ( '' === $held[ $other ] ) {
						$now = null;
						break;
					}
				}

				// Refused, or the record names another person now that the lock is taken: the person waits, with the
				// account it left carried along.
				if ( null === $now || $now['lock'] !== $name ) {
					$answer['deferred'][ $own ] = array() === $left ? $subject['before'] : self::merged( $subject['before'], array( 'user_id' => $left ) );
					$answer['refused']          = 'person';
					unset( $subjects[ $own ] );
					continue;
				}

				$subjects[ $own ] = $now;
			}

			if ( array() === $subjects && array() === $gone ) {
				return $answer;
			}

			$views = WPCPM_Lock::take( self::VIEWS_LOCK, self::VIEWS_LOCK_TTL );

			$locked = array_filter(
				$subjects,
				static function ( $subject ) {
					return ! $subject['follower'];
				}
			);

			if ( '' === $views ) {
				// The accounts' keys are the persons' own, written under their locks alone; the shared views wait.
				$answer['error'] = self::write_keys( self::accounts_of( $locked, array() ) );

				return self::views_deferred( $answer, $locked, $gone );
			}

			$lost = false;

			try {
				$answer['error'] = self::write_shared( $subjects, $gone, $views, $lost );
			} finally {
				WPCPM_Lock::release( self::VIEWS_LOCK, $views );
			}

			// The views lock ran out while it wrote and another request took it, or the host refused a save: what is
			// left waits.
			if ( $lost ) {
				return self::views_deferred( $answer, $locked, $gone );
			}

			// A mentor's students' own keys, each under its lock taken alone, not waiting, and let go at once.
			foreach ( $subjects as $own => $subject ) {
				if ( ! $subject['follower'] || null !== $answer['error'] || (int) $subject['record']['user_id'] <= 0 ) {
					continue;
				}

				$name  = $subject['lock'];
				$token = isset( $held[ $name ] ) ? '' : WPCPM_Lock::take( $name, WPCPM_Enrollments::LOCK_TTL );

				if ( isset( $held[ $name ] ) && '' !== $held[ $name ] ) {
					// The set holds that lock already, for a person of its own. Refused for that person (''), the
					// student is deferred below, as a refused take defers them.
					$answer['error'] = self::write_keys( array( (int) $subject['record']['user_id'] ) );
					continue;
				}

				if ( '' === $token ) {
					$answer['deferred'][ $own ] = array();
					$answer['refused']          = 'person';
					continue;
				}

				try {
					$now = self::read_subject( $subject );

					if ( null === $now || $now['lock'] !== $name ) {
						$answer['deferred'][ $own ] = array();
						$answer['refused']          = 'person';
					} else {
						$answer['error'] = self::write_keys( array( (int) $now['record']['user_id'] ) );
					}
				} finally {
					WPCPM_Lock::release( $name, $token );
				}
			}
		} finally {
			foreach ( $held as $name => $token ) {
				if ( '' !== $token ) {
					WPCPM_Lock::release( $name, $token );
				}
			}
		}

		return $answer;
	}

	/**
	 * A rebuild's people deferred for the shared views: each locked person (a mentor's students come back with the
	 * mentor) and each key no record holds.
	 *
	 * @param array $answer `rebuild_set()`'s answer so far.
	 * @param array $locked Own key => a subject the set locked.
	 * @param array $gone   Keys no record holds.
	 * @return array The answer.
	 */
	private static function views_deferred( array $answer, array $locked, array $gone ): array {
		foreach ( $locked as $own => $subject ) {
			$answer['deferred'][ $own ] = $subject['before'];
		}

		foreach ( $gone as $key ) {
			$answer['deferred'][ $key ] = array();
		}

		$answer['refused'] = 'views';

		return $answer;
	}

	/**
	 * Keep the views lock before one more shared write: its time moved on while this request still holds it.
	 *
	 * @param string $views The views lock's token, by reference: the new one once extended.
	 * @return bool False when it can no longer be extended: it ran out and another request took it.
	 */
	private static function keep_views( &$views ): bool {
		$views = WPCPM_Lock::extend( self::VIEWS_LOCK, $views, self::VIEWS_LOCK_TTL );

		return '' !== $views;
	}

	/**
	 * The accounts a subject's record left: those its `$before` and its stored list view row name, other than its
	 * author now.
	 *
	 * @param array $subject A subject, read under its person's lock.
	 * @param mixed $stored  The stored list view.
	 * @return int[]
	 */
	private static function accounts_left( array $subject, $stored ): array {
		$group = 'enrollment' === $subject['type'] ? 'enrollments' : 'mentors';
		$was   = is_array( $stored ) && isset( $stored[ $group ][ $subject['key'] ]['user_id'] ) ? array( $stored[ $group ][ $subject['key'] ]['user_id'] ) : array();
		$left  = array();

		foreach ( array_merge( isset( $subject['before']['user_id'] ) ? (array) $subject['before']['user_id'] : array(), $was ) as $account ) {
			if ( is_numeric( $account ) && (int) $account > 0 && (int) $account !== (int) $subject['record']['user_id'] ) {
				$left[ (int) $account ] = (int) $account;
			}
		}

		return array_values( $left );
	}

	/**
	 * Add one key's record to a rebuild's set, by its own key, with what it was before merged in.
	 *
	 * @param array  $subjects Own key => subject, by reference.
	 * @param array  $gone     Keys no record holds, by reference.
	 * @param string $key      The key given.
	 * @param array  $before   What it was before.
	 * @param bool   $follower Whether it is a mentor's student brought in by the mentor's change, locked only for its
	 *                         own keys, after the shared writes.
	 * @return string The record's own key, or the key given when no record holds it.
	 */
	private static function subject( array &$subjects, array &$gone, $key, array $before, $follower = false ): string {
		$post_id = WPCPM_People_Keys::is_enrollment_key( $key ) ? WPCPM_Enrollments::find_by_key( $key, true ) : 0;
		$type    = 'enrollment';

		if ( 0 === $post_id ) {
			$post_id = WPCPM_People_Keys::is_mentor_key( $key ) ? WPCPM_Mentor_Records::find_by_key( $key, true ) : 0;
			$type    = 'mentor';
		}

		$subject = $post_id > 0 ? self::read_subject(
			array(
				'type'    => $type,
				'post_id' => $post_id,
				'before'  => array(),
			)
		) : null;

		if ( null === $subject ) {
			if ( WPCPM_People_Keys::is_enrollment_key( $key ) || WPCPM_People_Keys::is_mentor_key( $key ) ) {
				$gone[ $key ] = $key;
			}

			return $key;
		}

		$own    = $subject['key'];
		$merged = isset( $subjects[ $own ] ) ? $subjects[ $own ]['before'] : array();

		foreach ( array( 'institution', 'mentor', 'user_id' ) as $field ) {
			if ( array_key_exists( $field, $before ) ) {
				$merged[ $field ] = array_merge( isset( $merged[ $field ] ) ? $merged[ $field ] : array(), (array) $before[ $field ] );
			}
		}

		$subject['before']   = $merged;
		$subject['follower'] = $follower && ! isset( $subjects[ $own ] );
		$subjects[ $own ]    = $subject;

		return $own;
	}

	/**
	 * A subject's record read now, with the name of its person's lock.
	 *
	 * @param array $subject `type`, `post_id` and `before`.
	 * @return array|null The subject with `key`, `record` and `lock`; null when the post holds no record any more.
	 */
	private static function read_subject( array $subject ): ?array {
		$record = 'enrollment' === $subject['type'] ? WPCPM_Enrollments::get( $subject['post_id'] ) : WPCPM_Mentor_Records::get( $subject['post_id'] );

		if ( null === $record ) {
			return null;
		}

		$subject['key']    = (string) $record['key'];
		$subject['record'] = $record;
		$subject['lock']   = WPCPM_Enrollments::lock_name( $record['user_id'], self::text( $record['email'] ) );

		return $subject;
	}

	/**
	 * The shared writes of a rebuild and the accounts' keys, under the views lock and the persons' locks: the record
	 * and the stored views read again first.
	 *
	 * Before each shared write the views lock is extended; once it cannot be (it ran out and another request took it),
	 * nothing more is written and `$lost` says so. It says so too when the host refused to save a roster, the counts or
	 * the list view: the caller then tries the set again. A mentor's students' rows are written here, their keys by the caller.
	 *
	 * @param array  $subjects Own key => subject, each read under its person's lock, or a mentor's student.
	 * @param array  $gone     Keys no record holds.
	 * @param string $views    The views lock's token, by reference.
	 * @param bool   $lost     Set to true when the views lock was lost or a save refused, by reference.
	 * @return WP_Error|null `wpcpm_people_views_off` when the setting was turned off meanwhile, else null.
	 */
	private static function write_shared( array $subjects, array $gone, &$views, &$lost ): ?WP_Error {
		// Another request's change, saved before the lock was taken, is read: the scan is keyed by the posts'
		// last-changed value, which another request's write does not move here, and the request's caches keep what
		// it read before.
		self::$scans = array();

		self::flush_runtime();

		foreach ( $subjects as $own => $subject ) {
			$now = self::read_subject( $subject );

			if ( null !== $now ) {
				$subjects[ $own ] = $now;
			}
		}

		$stored   = get_option( self::OPT_LIST );
		$unsaved  = false;
		$schools  = array();
		$mentors  = array();
		$accounts = array();
		$listed   = array();

		foreach ( $subjects as $own => $subject ) {
			$record = $subject['record'];
			$before = $subject['before'];
			$group  = 'enrollment' === $subject['type'] ? 'enrollments' : 'mentors';
			$was    = is_array( $stored ) && isset( $stored[ $group ][ $own ] ) && is_array( $stored[ $group ][ $own ] ) ? $stored[ $group ][ $own ] : array();

			$listed[] = $own;

			foreach ( $subject['follower'] ? array() : array_merge( array( $record['user_id'] ), isset( $before['user_id'] ) ? $before['user_id'] : array(), isset( $was['user_id'] ) ? array( $was['user_id'] ) : array() ) as $account ) {
				if ( is_numeric( $account ) && (int) $account > 0 ) {
					$accounts[ (int) $account ] = true;
				}
			}

			if ( 'mentor' === $subject['type'] ) {
				$mentors[ $own ] = true;
				continue;
			}

			foreach ( array_merge( array( $record['institution'] ), isset( $before['institution'] ) ? $before['institution'] : array(), isset( $was['institution'] ) ? array( $was['institution'] ) : array() ) as $school ) {
				$school = self::text( $school );
				$schools[ WPCPM_Mentors_Sync::is_record_id( $school ) ? $school : '' ] = true;
			}

			foreach ( array_merge( array( $record['mentor'] ), isset( $before['mentor'] ) ? $before['mentor'] : array(), isset( $was['mentor'] ) ? array( $was['mentor'] ) : array() ) as $mentor ) {
				$mentor = self::text( $mentor );

				if ( WPCPM_People_Keys::is_mentor_key( $mentor ) ) {
					$mentors[ $mentor ] = true;
				}
			}
		}

		// Each school once; a value that is none is the rows that name no school.
		if ( array() !== $schools ) {
			$rows = self::roster_rows();

			foreach ( array_keys( $schools ) as $school ) {
				$school = (string) $school;
				$own    = array();

				foreach ( $rows as $record_id => $row ) {
					if ( ( '' === $school && ! WPCPM_Mentors_Sync::is_record_id( $row['institution'] ) ) || ( '' !== $school && $row['institution'] === $school ) ) {
						$own[ $record_id ] = $row;
					}
				}

				if ( ! self::keep_views( $views ) ) {
					$lost = true;
					return null;
				}

				// Refused by the host: the rest is written all the same, and the set is tried again.
				if ( ! WPCPM_Roster_Index::write_one( $school, $own ) ) {
					$unsaved = true;
				}
			}
		}

		// Each mentor's account once: a removed record's too, whose list is then deleted (`write_mentees()`).
		$lists = array();

		foreach ( array_keys( $mentors ) as $mentor ) {
			$post_id = WPCPM_Mentor_Records::find_by_key( (string) $mentor, true );
			$holder  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

			if ( null === $holder || (int) $holder['user_id'] <= 0 || isset( $lists[ (int) $holder['user_id'] ] ) ) {
				continue;
			}

			$lists[ (int) $holder['user_id'] ] = true;

			if ( ! self::keep_views( $views ) ) {
				$lost = true;
				return null;
			}

			$done = self::write_mentees( (int) $holder['user_id'] );

			if ( is_wp_error( $done ) && self::REFUSED === $done->get_error_code() ) {
				return $done;
			}
		}

		foreach ( $subjects as $subject ) {
			if ( 'mentor' === $subject['type'] ) {
				if ( ! self::keep_views( $views ) ) {
					$lost = true;
					return null;
				}

				$done = self::write_directory();

				if ( is_wp_error( $done ) ) {
					return $done;
				}

				break;
			}
		}

		$error = self::write_keys( array_keys( $accounts ) );

		if ( null !== $error ) {
			return $error;
		}

		// Last: the list view, in one write, so a rebuild cut short before it leaves the rows that name what each
		// person left, for the catch-up to read. The same after a roster the host refused.
		if ( $unsaved || ! self::keep_views( $views ) ) {
			$lost = true;
			return null;
		}

		if ( ! is_array( $stored ) || ! isset( $stored['enrollments'], $stored['mentors'] ) || ! is_array( $stored['enrollments'] ) || ! is_array( $stored['mentors'] ) ) {
			$lost = ! self::write_list();
			return null;
		}

		foreach ( array_merge( $listed, array_values( $gone ) ) as $key ) {
			$stored = self::list_patched( $stored, $key );
		}

		// update_option() answers false for a value it already holds as well as for a refused write.
		$lost = ! update_option( self::OPT_LIST, $stored, false ) && get_option( self::OPT_LIST ) !== $stored;

		return null;
	}

	/**
	 * The accounts a set of subjects writes keys for: each record's author, and the accounts named before.
	 *
	 * @param array $subjects Own key => subject.
	 * @param array $more     More accounts.
	 * @return int[]
	 */
	private static function accounts_of( array $subjects, array $more ): array {
		$accounts = array_fill_keys( $more, true );

		foreach ( $subjects as $subject ) {
			foreach ( array_merge( array( $subject['record']['user_id'] ), isset( $subject['before']['user_id'] ) ? $subject['before']['user_id'] : array() ) as $account ) {
				if ( is_numeric( $account ) && (int) $account > 0 ) {
					$accounts[ (int) $account ] = true;
				}
			}
		}

		return array_keys( $accounts );
	}

	/**
	 * Write each account's keys once, then clear the kinds it holds no live record of (`clear_account_keys()`), then
	 * keep its waiting-to-graduate stamp true. An account that is gone is passed over.
	 *
	 * @param int[] $accounts Accounts.
	 * @return WP_Error|null `wpcpm_people_views_off` when the setting was turned off meanwhile, else null.
	 */
	private static function write_keys( array $accounts ): ?WP_Error {
		foreach ( $accounts as $user_id ) {
			$done = self::write_account_keys( (int) $user_id );

			if ( is_wp_error( $done ) ) {
				if ( self::REFUSED === $done->get_error_code() ) {
					return $done;
				}

				continue;
			}

			// An account whose last live record of a kind this was holds none of that kind's keys any more, as a whole
			// rebuild leaves it; a mentor's account and a student's alike.
			self::clear_account_keys( (int) $user_id );

			self::stamp_pending( (int) $user_id );
		}

		return null;
	}

	/**
	 * Note people whose rebuild was refused, to be tried again at this request's `shutdown`: each key with what it
	 * was before, merged with what it already waits with.
	 *
	 * @param array $deferred Own key => before.
	 * @return void
	 */
	private static function wait( array $deferred ): void {
		if ( array() === $deferred ) {
			return;
		}

		foreach ( $deferred as $key => $before ) {
			self::$waiting[ (string) $key ] = self::merged( isset( self::$waiting[ (string) $key ] ) ? self::$waiting[ (string) $key ] : array(), $before );
		}

		self::hook_shutdown();
	}

	/**
	 * Hook `retry_at_shutdown()` to this request's `shutdown`, once: asked of WordPress's own hooks, and of a mark of
	 * this class's where they cannot be asked.
	 *
	 * @return void
	 */
	private static function hook_shutdown(): void {
		$callback = array( __CLASS__, 'retry_at_shutdown' );

		if ( function_exists( 'has_action' ) ? false !== has_action( 'shutdown', $callback ) : self::$shutdown_hooked ) {
			return;
		}

		add_action( 'shutdown', $callback );
		self::$shutdown_hooked = true;
	}

	/**
	 * Let go of what this request's object cache holds in memory, only where the cache offers it
	 * (`wp_cache_supports( 'flush_runtime' )`): without it, core's own `wp_cache_flush_runtime()` only says it was
	 * called wrongly and flushes nothing. Where it is not offered, the scan is still read again (its memo is emptied
	 * by the caller) and a post this request never read comes from the database, but a post, its meta or an option
	 * this request read before is served as it was read then.
	 *
	 * @return void
	 */
	private static function flush_runtime(): void {
		if ( function_exists( 'wp_cache_supports' ) && function_exists( 'wp_cache_flush_runtime' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Two `$before`s as one: each field's values, the earlier first.
	 *
	 * @param array $one   A before.
	 * @param array $other Another.
	 * @return array
	 */
	private static function merged( array $one, array $other ): array {
		foreach ( $other as $field => $value ) {
			$one[ $field ] = array_merge( isset( $one[ $field ] ) ? (array) $one[ $field ] : array(), (array) $value );
		}

		return $one;
	}

	/**
	 * Run a listener's rebuild so that nothing it meets reaches the writer that fired the action: the person's
	 * change is made, and the views are put right later. Inside `batch()` the key is only noted. Refused, the key
	 * waits for `shutdown` (`rebuild_person()`); a fault books the catch-up event.
	 *
	 * @param mixed $key    The key the action named.
	 * @param array $before What the enrollment held before.
	 * @return void
	 */
	private static function follow( $key, array $before ): void {
		if ( self::$batch_depth > 0 ) {
			if ( is_string( $key ) ) {
				self::$batch_queue[ $key ] = self::merged( isset( self::$batch_queue[ $key ] ) ? self::$batch_queue[ $key ] : array(), $before );

				// Should the request die inside the work, `shutdown` still rebuilds what was noted.
				self::hook_shutdown();
			}

			return;
		}

		try {
			self::rebuild_person( $key, $before );
		} catch ( \Throwable $fault ) {
			unset( $fault );
			self::book_catch_up( $key );
		}
	}

	/**
	 * Book the catch-up event for a key a minute on, unless one is booked for it already. Its one argument is the key:
	 * no name and no address reach the cron entry.
	 *
	 * @param mixed $key An enrollment or mentor key.
	 * @return void
	 */
	private static function book_catch_up( $key ): void {
		if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) && ! WPCPM_People_Keys::is_mentor_key( $key ) ) {
			return;
		}

		$args = array( $key );

		if ( false === wp_next_scheduled( self::CATCHUP, $args ) ) {
			wp_schedule_single_event( time() + self::CATCHUP_AFTER, self::CATCHUP, $args );
		}
	}

	/**
	 * Keep the students sync's stamp of a student waiting to graduate true, as the sync keeps it
	 * (`stamp_pending()`): written with the time and `before` false when the enrollment the account follows is at
	 * Pending graduation and no stamp is held, kept as it is while it stays there, deleted when it is not.
	 *
	 * @param int $user_id An existing account.
	 * @return void
	 */
	private static function stamp_pending( $user_id ): void {
		$records = self::records_of( $user_id );

		// No live enrollment, no word: the stamp is left as it is, as the sync leaves an account it read no row for.
		if ( array() === $records ) {
			return;
		}

		$chosen = self::followed( $records, self::current_in( $records ), self::stamp_of( $user_id ), self::track_statuses(), WPCPM_Mentors_Sync::tracked_statuses() );
		$held   = get_user_meta( $user_id, self::META_STUDENT_PENDING, true );

		if ( WPCPM_Enrollment_States::PENDING !== self::text( $chosen['state'] ) ) {
			if ( '' !== $held && false !== $held ) {
				delete_user_meta( $user_id, self::META_STUDENT_PENDING );
			}

			return;
		}

		if ( is_array( $held ) && ! empty( $held['at'] ) ) {
			return;
		}

		update_user_meta(
			$user_id,
			self::META_STUDENT_PENDING,
			array(
				'at'     => time(),
				'before' => false,
			)
		);
	}

	/**
	 * The refusal of a rebuild whose person's lock is held, in the words of the enrollments' own.
	 *
	 * @return WP_Error
	 */
	private static function person_locked(): WP_Error {
		return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of a rebuild while another request holds the views lock.
	 *
	 * @return WP_Error
	 */
	private static function views_busy(): WP_Error {
		return new WP_Error( 'wpcpm_people_views_busy', __( 'Another change is being written to the students\' and mentors\' views. Try again in a minute.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The whole rebuild with its pass, once the site keeps the record: `rebuild_all()`, then every person a history
	 * row written since it began names, rebuilt from the record read again (`put_right()`, three passes at most), so a
	 * change saved while it ran is not left written over from its older scan. What `wp wpcredits people_views
	 * --rebuild` and the daily run call. The switch calls `rebuild_all( FOR_SWITCH )` alone: the record is frozen then,
	 * and no change is saved meanwhile.
	 *
	 * @param mixed $token As `rebuild_all()` takes it.
	 * @return array|WP_Error `rebuild_all()`'s answer and `put_right` (how many people the pass rebuilt); or
	 *                        `rebuild_all()`'s refusal, or `wpcpm_people_views_off` when the setting was turned off
	 *                        during the pass.
	 */
	public static function rebuild_whole( $token = '' ) {
		// Read from a while before the start, since a row is dated by the clock of the server that wrote it; the rows
		// already there at the start are not changes made while it ran.
		$since = time() - self::CLOCK_SLACK;
		$seen  = self::history_since( $since );
		$done  = self::rebuild_all( $token );

		if ( is_wp_error( $done ) ) {
			return $done;
		}

		$put_right = self::put_right( $since, $seen );

		if ( is_wp_error( $put_right ) ) {
			return $put_right;
		}

		$done['put_right'] = $put_right;

		return $done;
	}

	/**
	 * `wp wpcredits people_views --rebuild [--yes]`: every view rebuilt from the record, once the site keeps it.
	 *
	 * With the setting off it refuses with the writers' sentence and writes nothing; without `--yes` it says what it
	 * would do and writes nothing; with it, it runs `rebuild_whole()` with no token (the whole rebuild, then every
	 * person a change saved meanwhile named, put right), and prints what it wrote, counts only: no name, no address, no
	 * key.
	 * One run on the live site's size makes some 20,000 to 36,000 queries and takes some 10 to 40 seconds.
	 *
	 * @param array $args       Positional arguments: none.
	 * @param array $assoc_args `rebuild` and `yes`.
	 * @return void
	 */
	public static function command( array $args, array $assoc_args ): void {
		unset( $args );

		if ( empty( $assoc_args['rebuild'] ) ) {
			WP_CLI::error( __( 'Say what to do: wp wpcredits people_views --rebuild.', 'wpcredits-program-manager' ) );
			return;
		}

		if ( ! self::on_site() ) {
			WP_CLI::error( self::refused()->get_error_message() );
			return;
		}

		if ( empty( $assoc_args['yes'] ) ) {
			WP_CLI::log( __( 'This rebuilds every view of the students\' and mentors\' record from the record. Run it again with --yes.', 'wpcredits-program-manager' ) );
			return;
		}

		$done = self::rebuild_whole();

		if ( is_wp_error( $done ) ) {
			WP_CLI::error( self::REFUSED === $done->get_error_code() ? __( 'The site stopped keeping the students\' and mentors\' record while the views were being written. Run it again once the site keeps it.', 'wpcredits-program-manager' ) : $done->get_error_message() );
			return;
		}

		$refused = count( $done['refused'] );

		WP_CLI::log( $done['list'] ? __( 'List view: written.', 'wpcredits-program-manager' ) : __( 'List view: not written.', 'wpcredits-program-manager' ) );
		/* translators: %d: how many schools' rosters were written. */
		WP_CLI::log( sprintf( _n( 'Rosters: %d school.', 'Rosters: %d schools.', $done['rosters'], 'wpcredits-program-manager' ), $done['rosters'] ) );
		/* translators: %d: how many mentors' lists of students were written. */
		WP_CLI::log( sprintf( _n( 'Mentors\' lists: %d.', 'Mentors\' lists: %d.', $done['mentors'], 'wpcredits-program-manager' ), $done['mentors'] ) );
		/* translators: %d: how many accounts' keys were written. */
		WP_CLI::log( sprintf( _n( 'Accounts\' keys: %d.', 'Accounts\' keys: %d.', $done['accounts'], 'wpcredits-program-manager' ), $done['accounts'] ) );
		/* translators: %d: how many accounts a writer refused. */
		WP_CLI::log( sprintf( _n( 'Refused: %d account.', 'Refused: %d accounts.', $refused, 'wpcredits-program-manager' ), $refused ) );
		/* translators: %d: how many accounts that held a student's or a mentor's keys and hold no record had them cleared. */
		WP_CLI::log( sprintf( _n( 'Cleared: %d account.', 'Cleared: %d accounts.', $done['cleared'], 'wpcredits-program-manager' ), $done['cleared'] ) );
		/* translators: %s: how long the run took, in seconds, with two decimals. */
		WP_CLI::log( sprintf( __( 'Took %s seconds.', 'wpcredits-program-manager' ), number_format( (float) $done['seconds'], 2, '.', '' ) ) );

		if ( $done['put_right'] > 0 ) {
			/* translators: %d: how many people's views were rebuilt again after a change saved while the command ran. */
			WP_CLI::log( sprintf( _n( 'Put right after a change made meanwhile: %d person.', 'Put right after a change made meanwhile: %d people.', $done['put_right'], 'wpcredits-program-manager' ), $done['put_right'] ) );
		}

		WP_CLI::success( __( 'The views were rebuilt.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Every account that holds a mentor's list, a student's stamp or a mentor's stamp: the views' one query of accounts
	 * by meta key, for the whole rebuild's clearing.
	 *
	 * @return int[]
	 */
	private static function key_holders(): array {
		$holders = get_users(
			array(
				'meta_query'  => array(
					'relation' => 'OR',
					array(
						'key'     => WPCPM_Mentors_Sync::META_MENTEES,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => self::META_STUDENT_RECORD_ID,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => WPCPM_Mentors_Sync::META_RECORD_ID,
						'compare' => 'EXISTS',
					),
				),
				'fields'      => 'ID',
				'count_total' => false,
			)
		);

		$accounts = array();

		foreach ( (array) $holders as $user_id ) {
			if ( is_numeric( $user_id ) && (int) $user_id > 0 ) {
				$accounts[ (int) $user_id ] = true;
			}
		}

		return array_keys( $accounts );
	}

	/**
	 * After a command's whole rebuild, rebuild each person a history row written since it began names, from the
	 * record read again: every change of an enrollment or a mentor record writes its row before its action fires, so
	 * a change saved while the run read its scan is found here. The scan and the request's caches are let go first, so
	 * nothing is served from what the run read. A pass that finds rows newer than the last one's is followed by another,
	 * three at most; a change saved after the last is left to its own listener. A person whose lock is held is left to
	 * the listener's catch-up and not counted.
	 *
	 * @param int   $since The time the command began, before the scan.
	 * @param int[] $seen  The history rows of that second written before it began.
	 * @return int|WP_Error How many people were rebuilt; `wpcpm_people_views_off` when the setting was turned off.
	 */
	private static function put_right( $since, array $seen ) {
		$seen   = array_flip( $seen );
		$people = array();
		$wrote  = self::what_the_scan_held();

		for ( $pass = 0; $pass < self::PASSES; $pass++ ) {
			$keys    = array();
			$waiting = false;

			foreach ( self::history_since( $since ) as $row ) {
				if ( isset( $seen[ $row ] ) ) {
					continue;
				}

				$key = self::key_of_row( $row );

				if ( '' === $key ) {
					// A row's key is written right after its post, before its kind and the rest: one with no key yet,
					// and so no kind, may be about a person and is read again next pass, and keeps the passes going; a
					// row of another kind is done with.
					if ( self::row_of_a_person( $row ) ) {
						$waiting = true;
					} else {
						$seen[ $row ] = true;
					}

					continue;
				}

				$seen[ $row ] = true;
				$keys[ $key ] = true;
			}

			// Done only when a pass met neither a row to put right nor one whose key is not written yet.
			if ( array() === $keys && ! $waiting ) {
				break;
			}

			if ( array() === $keys ) {
				continue;
			}

			// What this process read before is not read again: the scan is keyed by the posts' last-changed value,
			// which another request's write does not move here, and the object cache keeps what this request read.
			self::$scans = array();

			self::flush_runtime();

			foreach ( array_keys( $keys ) as $key ) {
				$key  = (string) $key;
				$done = self::rebuild_person( $key, isset( $wrote[ $key ] ) ? $wrote[ $key ] : array() );

				if ( true === $done ) {
					$people[ $key ] = true;
					continue;
				}

				if ( is_wp_error( $done ) && self::REFUSED === $done->get_error_code() ) {
					return $done;
				}
			}
		}

		return count( $people );
	}

	/**
	 * What the whole rebuild wrote of each person, from its own scan, before the pass lets it go: an enrollment's
	 * school, mentor and account, a mentor record's account. These may be stale where the person changed meanwhile, so
	 * the pass hands them to `rebuild_person()` as what the person was before, and the views it wrote from them are
	 * rewritten. Empty where the scan is not kept.
	 *
	 * @return array Key => `institution`, `mentor` and `user_id` (a mentor record's: `user_id` alone).
	 */
	private static function what_the_scan_held(): array {
		$wrote = array();

		foreach ( array( WPCPM_Enrollments::POST_TYPE, WPCPM_Mentor_Records::POST_TYPE ) as $type ) {
			if ( ! isset( self::$scans[ $type ]['records'] ) ) {
				continue;
			}

			foreach ( self::$scans[ $type ]['records'] as $record ) {
				$wrote[ (string) $record['key'] ] = WPCPM_Enrollments::POST_TYPE === $type ? array(
					'institution' => $record['institution'],
					'mentor'      => $record['mentor'],
					'user_id'     => $record['user_id'],
				) : array( 'user_id' => $record['user_id'] );
			}
		}

		return $wrote;
	}

	/**
	 * The history rows written in the second given or later, by post ID, of every kind: the rows' readers read one
	 * record's rows at a time, so the time is asked of the posts' own date here.
	 *
	 * @param int $since A Unix time.
	 * @return int[]
	 */
	private static function history_since( $since ): array {
		if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
			return array();
		}

		$rows = get_posts(
			array(
				'post_type'        => WPCPM_Institution_Audit::POST_TYPE,
				'post_status'      => array( 'private' ),
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
				'date_query'       => array(
					array(
						'column'    => 'post_date_gmt',
						'after'     => gmdate( 'Y-m-d H:i:s', (int) $since ),
						'inclusive' => true,
					),
				),
			)
		);

		return array_map( 'intval', (array) $rows );
	}

	/**
	 * Whether a history row with no key is, or may yet be, about an enrollment or a mentor record: its kind is one of
	 * theirs, or not written yet (a row's key is written right after its post and its kind after the key, so a row
	 * stopped before its key has no kind either).
	 *
	 * @param int $row A history row's post ID.
	 * @return bool
	 */
	private static function row_of_a_person( $row ): bool {
		$kind = get_post_meta( $row, WPCPM_Institution_Audit::META_KIND, true );

		return '' === $kind || in_array( $kind, array( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::KIND_ENROLLMENT_FILLED, WPCPM_Institution_Audit::KIND_ENROLLMENT_IMPORTED, WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED ), true );
	}

	/**
	 * The enrollment or mentor key a history row names, or '' for none yet or a row of another kind.
	 *
	 * @param int $row A history row's post ID.
	 * @return string
	 */
	private static function key_of_row( $row ): string {
		$enrollment = get_post_meta( $row, WPCPM_Institution_Audit::META_ENROLLMENT, true );
		$mentor     = get_post_meta( $row, WPCPM_Institution_Audit::META_MENTOR_REC, true );

		if ( WPCPM_People_Keys::is_enrollment_key( $enrollment ) ) {
			return $enrollment;
		}

		return WPCPM_People_Keys::is_mentor_key( $mentor ) ? $mentor : '';
	}

	/**
	 * The authors of the live enrollments and, when asked, of the live mentor records, each once, in post order. An
	 * author of 0 is no account and is left out.
	 *
	 * @param bool $mentors Whether the mentor records' authors are listed too.
	 * @return int[]
	 */
	private static function authors( $mentors ): array {
		$accounts = array();
		$records  = $mentors ? array_merge( self::enrollment_records(), self::mentor_records() ) : self::enrollment_records();

		foreach ( $records as $record ) {
			if ( (int) $record['user_id'] > 0 ) {
				$accounts[ (int) $record['user_id'] ] = true;
			}
		}

		return array_keys( $accounts );
	}

	/**
	 * Keep a writer's refusal of an account, the first one met for it.
	 *
	 * @param array    $refused Account ID => error code, by reference.
	 * @param int      $user_id The account.
	 * @param WP_Error $error   The writer's refusal.
	 */
	private static function note_refused( array &$refused, $user_id, WP_Error $error ) {
		if ( ! isset( $refused[ $user_id ] ) ) {
			$refused[ $user_id ] = (string) $error->get_error_code();
		}
	}

	/**
	 * Every roster row, in post order: one per enrollment, filed by its `record_id`, the enrollment's own key, so no
	 * two enrollments share a row, though both came from one Students row.
	 *
	 * @return array Rows keyed by enrollment key.
	 */
	private static function roster_rows(): array {
		$names = array();

		foreach ( self::mentor_records() as $record ) {
			$names[ $record['key'] ] = self::text( $record['name'] );
		}

		// Read once per build: the track statuses a stored status is mapped to a state by.
		$tracks = self::track_statuses();
		$rows   = array();

		foreach ( self::enrollment_records() as $record ) {
			$row = self::roster_row( $record, $names, $tracks );

			if ( null !== $row ) {
				$rows[ $row['record_id'] ] = $row;
			}
		}

		return $rows;
	}

	/**
	 * One enrollment's roster row, in `WPCPM_Roster_Index::KEYS`' order.
	 *
	 * **The status is the one the base said, while the state still agrees with it.** The stored raw status is kept
	 * when it maps to the stored state (`WPCPM_Enrollment_States::from_airtable()`), so a row from "Interested" says
	 * "Interested" and `WPCPM_Cohort::participation()` leaves it out of the signed-up count as it does today, a row
	 * from an empty cell says '', and a track status keeps its words. Once the state has moved on the site, the row
	 * says the new state's words (`airtable_words()`).
	 *
	 * **The row is the enrollment's, named by its key.** `record_id` is the enrollment's own key: for one from the
	 * base its Students Reports ID, else its Students ID, and for one made on the site its `enr` key. A second program
	 * the base made by switching the same Students row is an enrollment of its own, so it has a row of its own, on its
	 * own school's roster and in its own cohort, and a link from the row opens that enrollment. An enrollment made on
	 * the site has no Students row (it stores no Airtable row at all) and still has its row, so a school sees a student
	 * registered or imported after the move. An enrollment imported from a Students Reports row alone has one once the
	 * site keeps the record and the enrollment names a school (`school_of_a_report()`).
	 *
	 * @param array    $record An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @param array    $names  Mentor key => the live mentor record's name.
	 * @param string[] $tracks The live tracks' statuses, as `WPCPM_Tracks::live()` keys them.
	 * @return array|null Null for an imported enrollment with no Students row that `school_of_a_report()` keeps off the
	 *                    rosters, and for one no school is ever shown.
	 */
	private static function roster_row( array $record, array $names, array $tracks ): ?array {
		$airtable = is_array( $record['airtable'] ) ? $record['airtable'] : array();
		$students = isset( $airtable['students'] ) ? self::text( $airtable['students'] ) : '';
		$reports  = isset( $airtable['reports'] ) ? self::text( $airtable['reports'] ) : '';

		if ( '' === $students && ! WPCPM_People_Keys::is_site_key( $record['key'] ) && ! self::school_of_a_report( $record ) ) {
			return null;
		}

		$status = self::status_of( $record, $tracks );

		if ( in_array( $status, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
			return null;
		}

		$email  = self::text( $record['email'] );
		$mentor = self::text( $record['mentor'] );

		$row = array(
			'record_id'      => self::text( $record['key'] ),
			'name'           => self::text( $record['name'] ),
			'email'          => $email,
			'email_key'      => strtolower( $email ),
			'status'         => $status,
			'institution'    => self::text( $record['institution'] ),
			'start'          => self::text( $record['start'] ),
			'end'            => self::text( $record['end'] ),
			'has_mentor'     => '' !== $mentor,
			'username'       => self::text( $record['username'] ),
			'field_of_study' => self::cell( $record['registration'], self::COLUMN_FIELD_OF_STUDY ),
			'tutor'          => self::tutor_of( $record ),
			'mentor_name'    => '' !== $mentor && isset( $names[ $mentor ] ) ? $names[ $mentor ] : '',
			'team'           => self::team_of( $record ),
			'website'        => self::cell( $record['answers'], self::COLUMN_WEBSITE ),
			'hours'          => self::hours_of( $record ),
			'import_key'     => self::cell( $record['registration'], self::COLUMN_IMPORT_KEY ),
			'reports'        => '' !== $reports ? array( $reports ) : array(),
			'user_id'        => (int) $record['user_id'],
			'touched'        => 0,
		);

		// Enrolled with no track the site knows: said, or the empty status reads as a registration waiting for a decision.
		if ( '' === $status && WPCPM_Enrollment_States::ENROLLED === self::text( $record['state'] ) ) {
			$row['enrolled'] = true;
		}

		return $row;
	}

	/**
	 * Whether an enrollment imported from a Students Reports row alone is on the roster of the school it names: once
	 * the site keeps the record, since the enrollment is then the whole of what is known. Before that the rosters are
	 * compared with the base's, which has no Students row to show for it.
	 *
	 * @param array $record An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @return bool
	 */
	private static function school_of_a_report( array $record ): bool {
		return WPCPM_People::on_site() && WPCPM_Mentors_Sync::is_record_id( self::text( $record['institution'] ) );
	}

	/**
	 * One enrollment's row on its mentor's list, in the mentors sync's order of keys.
	 *
	 * @param array    $record  An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @param string[] $tracks  The live tracks' statuses.
	 * @param array    $tracked `WPCPM_Mentors_Sync::tracked_statuses()`.
	 * @return array|null Null for one on neither of the sync's lists, and for one no reader is ever shown.
	 */
	private static function mentee_row( array $record, array $tracks, array $tracked ): ?array {
		$status = self::status_of( $record, $tracks );

		$list   = self::list_of( $record, $status, $tracked );

		if ( '' === $list || in_array( $status, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
			return null;
		}

		return array(
			'record_id'      => $record['key'],
			'name'           => self::text( $record['name'] ),
			'email'          => self::text( $record['email'] ),
			'status'         => $status,
			'is_past'        => 'past' === $list,
			'start'          => self::text( $record['start'] ),
			'end'            => self::text( $record['end'] ),
			'institution'    => WPCPM_Mentors_Sync::resolve_stored( self::text( $record['institution'] ), 'institutions' ),
			'profile'        => '',
			'username'       => self::text( $record['username'] ),
			'slack'          => self::cell( $record['answers'], self::COLUMN_CHAT ),
			'team'           => self::team_of( $record ),
			'website'        => self::cell( $record['answers'], self::COLUMN_WEBSITE ),
			'hours'          => self::hours_of( $record ),
			'link'           => '',
			'tutor'          => self::tutor_of( $record ),
			'field_of_study' => self::cell( $record['registration'], self::COLUMN_FIELD_OF_STUDY ),
			'accessibility'  => '',
		);
	}

	/**
	 * One enrollment's program row, in the students sync's order of keys (`wpcpm_student_program`).
	 *
	 * `profile`, `link` and `accessibility` are '': the record holds no profile cell, no personal form link (plan
	 * section 5, item 7) and, in release 1, no accessibility disclosure. `report_files` counts each screenshot column's
	 * stored files, only the columns that hold one, as the sync counts the base's. `institution_source` is `students`
	 * for an enrollment with a Students row, whose school is that row's, else `reports`.
	 *
	 * @param array    $record  An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @param string[] $tracks  The live tracks' statuses.
	 * @param array    $tracked `WPCPM_Mentors_Sync::tracked_statuses()`: `is_past` is whether the status is on the past list, as the sync reads it.
	 * @return array
	 */
	private static function program_row( array $record, array $tracks, array $tracked ): array {
		$airtable = is_array( $record['airtable'] ) ? $record['airtable'] : array();
		$status   = self::status_of( $record, $tracks );

		return array(
			'record_id'          => $record['key'],
			'name'               => self::text( $record['name'] ),
			'email'              => self::text( $record['email'] ),
			'program'            => $status,
			'is_past'            => 'past' === self::list_of( $record, $status, $tracked ),
			'start'              => self::text( $record['start'] ),
			'end'                => self::text( $record['end'] ),
			'institution'        => WPCPM_Mentors_Sync::resolve_stored( self::text( $record['institution'] ), 'institutions' ),
			'profile'            => '',
			'username'           => self::text( $record['username'] ),
			'slack'              => self::cell( $record['answers'], self::COLUMN_CHAT ),
			'team'               => self::team_of( $record ),
			'website'            => self::cell( $record['answers'], self::COLUMN_WEBSITE ),
			'hours'              => self::hours_of( $record ),
			'link'               => '',
			'tutor'              => self::tutor_of( $record ),
			'field_of_study'     => self::cell( $record['registration'], self::COLUMN_FIELD_OF_STUDY ),
			'accessibility'      => '',
			'report_files'       => self::file_counts( $record['files'] ),
			'institution_source' => isset( $airtable['students'] ) && '' !== self::text( $airtable['students'] ) ? 'students' : 'reports',
		);
	}

	/**
	 * The mentor card of one enrollment, in the students sync's order of keys: the live mentor record's name, address
	 * and profile, and what the WordPress.org profile says, from the profile reader's cache only. Nothing here fetches
	 * a profile: a mentor whose profile was never read has those facts empty.
	 *
	 * @param array $record   An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @param bool  $profiles Whether to read the profile reader's cache for the facts.
	 * @return array The card, or `array()` with no live mentor record.
	 */
	private static function card_of( array $record, $profiles = true ): array {
		$key     = self::text( $record['mentor'] );
		$post_id = '' !== $key ? WPCPM_Mentor_Records::find_by_key( $key ) : 0;
		$mentor  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

		if ( null === $mentor || $mentor['removed'] ) {
			return array();
		}

		$profile = self::text( $mentor['profile'] );
		$user    = WPCPM_Mentors_Sync::wporg_username( $profile );

		$card = array(
			'record_id'     => $mentor['key'],
			'name'          => self::text( $mentor['name'] ),
			'email'         => self::text( $mentor['email'] ),
			'username'      => $user,
			'profile'       => '' !== $user ? self::PROFILE_BASE . rawurlencode( $user ) . '/' : $profile,
			'slack'         => '',
			'jobline'       => '',
			'location'      => '',
			'website'       => '',
			'website_label' => '',
			'github'        => '',
			'teams'         => array(),
			'avatar'        => '',
		);

		$read = $profiles ? self::cached_profile( $user ) : null;

		if ( null !== $read ) {
			$card['name'] = '' !== $card['name'] ? $card['name'] : self::cell( $read, 'name' );

			foreach ( array( 'slack', 'jobline', 'location', 'website', 'website_label', 'github', 'avatar' ) as $fact ) {
				$card[ $fact ] = isset( $read[ $fact ] ) && is_scalar( $read[ $fact ] ) ? (string) $read[ $fact ] : '';
			}

			$card['teams'] = isset( $read['teams'] ) && is_array( $read['teams'] ) ? $read['teams'] : array();
		}

		return $card;
	}

	/**
	 * A WordPress.org profile as the profile reader cached it, never fetched.
	 *
	 * @param string $username A normalized username.
	 * @return array|null Null with none cached, or a cached "no profile".
	 */
	private static function cached_profile( $username ): ?array {
		if ( '' === $username || ! class_exists( 'WPCPM_WPorg_Profile' ) ) {
			return null;
		}

		$cached = self::profile_cache( $username );

		return is_array( $cached ) && array() !== $cached ? $cached : null;
	}

	/**
	 * What the profile reader's cache holds for a username, as `get_transient()` answers it: read once per run while
	 * `rebuild_all()` runs, every time otherwise.
	 *
	 * @param string $username A normalized username.
	 * @return mixed
	 */
	private static function profile_cache( $username ) {
		if ( null === self::$profile_reads ) {
			return get_transient( WPCPM_WPorg_Profile::CACHE_PREFIX . md5( $username ) );
		}

		if ( ! array_key_exists( $username, self::$profile_reads ) ) {
			self::$profile_reads[ $username ] = get_transient( WPCPM_WPorg_Profile::CACHE_PREFIX . md5( $username ) );
		}

		return self::$profile_reads[ $username ];
	}

	/**
	 * How many stored files each screenshot column of an enrollment holds, only the columns that hold one: of the
	 * columns the Student Report Card shows (`WPCPM_Student_Report_Form::image_columns()`) when that class is loaded,
	 * in their order, else of every column stored.
	 *
	 * @param mixed $files The enrollment's `files` field.
	 * @return array<string, int>
	 */
	private static function file_counts( $files ): array {
		$files   = is_array( $files ) ? $files : array();
		$columns = class_exists( 'WPCPM_Student_Report_Form' ) ? WPCPM_Student_Report_Form::image_columns() : array_keys( $files );
		$counts  = array();

		foreach ( $columns as $column ) {
			$held = isset( $files[ $column ] ) && is_array( $files[ $column ] ) ? count( $files[ $column ] ) : 0;

			if ( $held > 0 ) {
				$counts[ $column ] = $held;
			}
		}

		return $counts;
	}

	/**
	 * The live mentor record an account holds.
	 *
	 * @param mixed $user_id An account's ID.
	 * @return array|null As `WPCPM_Mentor_Records::get()` answers it.
	 */
	private static function mentor_of( $user_id ): ?array {
		$post_id = WPCPM_Mentor_Records::for_user( $user_id );
		$mentor  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

		return null === $mentor || $mentor['removed'] ? null : $mentor;
	}

	/**
	 * The list a mentor's account holds and its two counts: `mentees_for()` of the record, whatever its state.
	 *
	 * @param array $mentor A live mentor record.
	 * @return array `rows`, `current` and `past`.
	 */
	private static function mentor_list( array $mentor ): array {
		$rows = self::mentees_for( $mentor['key'] );
		$past = 0;

		foreach ( $rows as $row ) {
			if ( $row['is_past'] ) {
				++$past;
			}
		}

		return array(
			'rows'    => $rows,
			'current' => count( $rows ) - $past,
			'past'    => $past,
		);
	}

	/**
	 * The account a writer writes to, when it exists.
	 *
	 * @param mixed $user_id An account's ID, as an integer or its digits.
	 * @return int The ID, or 0 for anything that is no existing account.
	 */
	private static function existing_account( $user_id ): int {
		$user_id = is_int( $user_id ) || ( is_string( $user_id ) && ctype_digit( $user_id ) ) ? (int) $user_id : 0;

		return $user_id > 0 && get_userdata( $user_id ) instanceof WP_User ? $user_id : 0;
	}

	/**
	 * The refusal of a writer handed an account that does not exist.
	 *
	 * @return WP_Error
	 */
	private static function no_account(): WP_Error {
		return new WP_Error( self::NO_ACCOUNT, __( 'That account does not exist, so nothing was written to it.', 'wpcredits-program-manager' ) );
	}

	/**
	 * A mentor's country by name. The fill stores one value (plan section 11, item 109): the country's name where
	 * it resolved the link, which is answered as stored, else its Countries record ID, which is named through the
	 * countries map.
	 *
	 * @param mixed $value     The record's country: a name, or a Countries record ID.
	 * @param array $countries `WPCPM_Countries::all()`.
	 * @return string The name; '' for an ID the map does not hold.
	 */
	private static function country_of( $value, array $countries ): string {
		$value = self::text( $value );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $value ) ) {
			return $value;
		}

		return isset( $countries[ $value ] ) ? self::cell( $countries[ $value ], 'name' ) : '';
	}

	/**
	 * A list of names, each once, trimmed and not empty, in order; a record ID is left out.
	 *
	 * @param mixed $value A list, or text with commas between the names.
	 * @return string[]
	 */
	private static function names_of( $value ): array {
		$names = array();

		foreach ( is_array( $value ) ? $value : explode( ',', self::text( $value ) ) as $item ) {
			$item = self::text( $item );

			if ( '' !== $item && ! WPCPM_Mentors_Sync::is_record_id( $item ) && ! in_array( $item, $names, true ) ) {
				$names[] = $item;
			}
		}

		return $names;
	}

	/**
	 * The live tracks' statuses, read once per build.
	 *
	 * @return string[]
	 */
	private static function track_statuses(): array {
		return class_exists( 'WPCPM_Tracks' ) ? array_map( 'strval', array_keys( WPCPM_Tracks::live() ) ) : array();
	}

	/**
	 * The status a row shows: the stored raw status while it still maps to the stored state, else the state's words
	 * (`airtable_words()`, with the stored track status).
	 *
	 * A move writes the state and never the status, so an enrollment that is enrolled again (Resume, Reopen, Return)
	 * can still store the words of the state it left. Those say something untrue of an enrolled student: the track the
	 * record holds is named instead, and no words when it holds none the site knows. Words that map to no state at all,
	 * such as those of a track taken down since, are the enrollment's own and stay.
	 *
	 * @param array    $record An enrollment.
	 * @param string[] $tracks The live tracks' statuses.
	 * @return string
	 */
	private static function status_of( array $record, array $tracks ): string {
		$state  = self::text( $record['state'] );
		$stored = self::text( $record['status'] );

		$meant  = WPCPM_Enrollment_States::from_airtable( $stored, $tracks );

		if ( $meant === $state ) {
			return $stored;
		}

		if ( WPCPM_Enrollment_States::ENROLLED === $state && '' !== $meant ) {
			return self::track_status( self::text( $record['track'] ) );
		}

		return WPCPM_Enrollment_States::airtable_words( $state, $stored );
	}

	/**
	 * The status of a live track, by the key an enrollment stores.
	 *
	 * @param string $key A track's key.
	 * @return string The status, '' for a key no live track has.
	 */
	private static function track_status( $key ): string {
		if ( '' === $key || ! class_exists( 'WPCPM_Tracks' ) ) {
			return '';
		}

		foreach ( WPCPM_Tracks::live() as $status => $track ) {
			if ( (string) $track['key'] === $key ) {
				return trim( (string) $status );
			}
		}

		return '';
	}

	/**
	 * Which of the sync's two lists an enrollment is on: by the status its row shows, as the mentors sync reads it. An
	 * enrolled student with no status to show, since the record holds no track the site knows, is current all the same:
	 * the state says so, and a student on neither list is one their mentor cannot see.
	 *
	 * @param array  $record  An enrollment.
	 * @param string $status  `status_of()` of it.
	 * @param array  $tracked `WPCPM_Mentors_Sync::tracked_statuses()`.
	 * @return string `active`, `past`, or '' for neither.
	 */
	private static function list_of( array $record, $status, array $tracked ): string {
		if ( in_array( $status, $tracked['active'], true ) || ( '' === $status && WPCPM_Enrollment_States::ENROLLED === self::text( $record['state'] ) ) ) {
			return 'active';
		}

		return in_array( $status, $tracked['past'], true ) ? 'past' : '';
	}

	/**
	 * The enrollment an account follows, as the students sync chooses among an address's report rows
	 * (`governing_reports()`, `choose_report()`, `newest()`). First, as `choose_report()` does, the enrollment the
	 * account is stamped with (`wpcpm_student_record_id`, matched by its key or by an Airtable ID it came from), when
	 * it is on the sync's lists and on the current one, or none is. Otherwise, of the enrollments on the lists, the
	 * newest on the current list, else the newest; when none is on a list, the current one, else the newest.
	 *
	 * @param array[]  $records Post ID => a live enrollment of the person.
	 * @param int      $current The current enrollment's post ID, 0 for none.
	 * @param string   $stamped The account's stamped record ID, '' for none.
	 * @param string[] $tracks  The live tracks' statuses.
	 * @param array    $tracked `WPCPM_Mentors_Sync::tracked_statuses()`.
	 * @return array
	 */
	private static function followed( array $records, $current, $stamped, array $tracks, array $tracked ): array {
		$active = array();
		$listed = array();

		foreach ( $records as $post_id => $record ) {
			$list = self::list_of( $record, self::status_of( $record, $tracks ), $tracked );

			if ( 'active' === $list ) {
				$active[ $post_id ] = $record;
			}

			if ( '' !== $list ) {
				$listed[ $post_id ] = $record;
			}
		}

		foreach ( $listed as $post_id => $record ) {
			if ( '' !== $stamped && self::holds_id( $record, $stamped ) && ( isset( $active[ $post_id ] ) || array() === $active ) ) {
				return $record;
			}
		}

		if ( array() !== $active ) {
			return self::newest( $active );
		}

		if ( array() !== $listed ) {
			return self::newest( $listed );
		}

		return isset( $records[ $current ] ) ? $records[ $current ] : self::newest( $records );
	}

	/**
	 * Whether an enrollment is the one a record ID names: its own key, or an Airtable ID it came from.
	 *
	 * @param array  $record An enrollment.
	 * @param string $id     A record ID.
	 * @return bool
	 */
	private static function holds_id( array $record, $id ): bool {
		if ( (string) $record['key'] === $id ) {
			return true;
		}

		foreach ( is_array( $record['airtable'] ) ? $record['airtable'] : array() as $from ) {
			if ( self::text( $from ) === $id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The current enrollment among a person's, found as the enrollments' own lookup of the current one finds it: the
	 * first in their order by person at a current state, with no second query.
	 *
	 * @param array[] $records Post ID => a live enrollment, in `by_person()`'s order.
	 * @return int The post ID, 0 for none.
	 */
	private static function current_in( array $records ): int {
		foreach ( $records as $post_id => $record ) {
			if ( WPCPM_Enrollment_States::is_current( self::text( $record['state'] ) ) ) {
				return (int) $post_id;
			}
		}

		return 0;
	}

	/**
	 * The newest enrollment, as `WPCPM_Students_Sync::newest()` picks the newest report row: the record holds no
	 * `createdTime`, so its start date (Y-m-d, which orders as the days do) stands in; one with none sorts first, as a
	 * row with no time does there; a tie goes to the greater key, as a tie goes to the greater record ID there.
	 *
	 * @param array[] $records At least one enrollment.
	 * @return array
	 */
	private static function newest( array $records ): array {
		$chosen = null;

		foreach ( $records as $record ) {
			if ( null === $chosen ) {
				$chosen = $record;
				continue;
			}

			$cmp = strcmp( self::text( $record['start'] ), self::text( $chosen['start'] ) );

			if ( $cmp > 0 || ( 0 === $cmp && strcmp( (string) $record['key'], (string) $chosen['key'] ) > 0 ) ) {
				$chosen = $record;
			}
		}

		return $chosen;
	}

	/**
	 * A card with its profile facts lent from the account's stored card, when the profile cache holds nothing at all
	 * for a mentor who has a username and the stored card is the same mentor's (item 74). No network call.
	 *
	 * @param array $card    `card_of()`'s card.
	 * @param int   $user_id The account the card is written to.
	 * @return array
	 */
	private static function lend_facts( array $card, $user_id ): array {
		// Lent only when the cache holds nothing at all: a cached read gave the card its facts already, and a cached
		// "no profile" (`array()`) is a profile known to be empty, for which the profile reader answers null today.
		if ( array() === $card || '' === $card['username'] || ! class_exists( 'WPCPM_WPorg_Profile' ) || false !== self::profile_cache( $card['username'] ) ) {
			return $card;
		}

		$stored = get_user_meta( (int) $user_id, self::META_STUDENT_MENTOR, true );

		if ( ! is_array( $stored ) || ! isset( $stored['record_id'] ) || (string) $stored['record_id'] !== $card['record_id'] ) {
			return $card;
		}

		foreach ( array( 'slack', 'jobline', 'location', 'website', 'website_label', 'github', 'avatar' ) as $fact ) {
			$card[ $fact ] = isset( $stored[ $fact ] ) && is_scalar( $stored[ $fact ] ) ? (string) $stored[ $fact ] : '';
		}

		$card['teams'] = isset( $stored['teams'] ) && is_array( $stored['teams'] ) ? $stored['teams'] : array();

		return $card;
	}

	/**
	 * The tutor as text, as the syncs write it today: the Students row's "Tutor " cell, else its "Tutors official"
	 * links joined by ", ". The fill stores the tutor as `name`, `email` and `official`, the official record IDs
	 * (plan section 11, item 84), so the text is the stored name, else those IDs joined. The one reading of the tutor.
	 *
	 * @param array $record An enrollment.
	 * @return string
	 */
	private static function tutor_of( array $record ): string {
		if ( ! is_array( $record['tutor'] ) ) {
			return self::text( $record['tutor'] );
		}

		$name = self::cell( $record['tutor'], 'name' );

		if ( '' !== $name ) {
			return $name;
		}

		$official = isset( $record['tutor']['official'] ) && is_array( $record['tutor']['official'] ) ? $record['tutor']['official'] : array();

		return implode( ', ', array_filter( array_map( array( __CLASS__, 'text' ), $official ), array( self::class, 'filled' ) ) );
	}

	/**
	 * The contribution team as text, from the report answers. The one reading of the team.
	 *
	 * @param array $record An enrollment.
	 * @return string
	 */
	private static function team_of( array $record ): string {
		return self::cell( $record['answers'], self::COLUMN_TEAM );
	}

	/**
	 * The hours as text, as typed. The one reading of the hours.
	 *
	 * @param array $record An enrollment.
	 * @return string
	 */
	private static function hours_of( array $record ): string {
		return self::text( $record['hours'] );
	}

	/**
	 * Every live enrollment, from one query.
	 *
	 * @return array[] Each as `WPCPM_Enrollments::get()` answers it, in post order.
	 */
	private static function enrollment_records(): array {
		return self::scan( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::READ_STATUSES, array( 'WPCPM_Enrollments', 'get' ) );
	}

	/**
	 * Every live mentor record, from one query.
	 *
	 * @return array[] Each as `WPCPM_Mentor_Records::get()` answers it, in post order.
	 */
	private static function mentor_records(): array {
		return self::scan( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::READ_STATUSES, array( 'WPCPM_Mentor_Records', 'get' ) );
	}

	/**
	 * Every live post of a type, read once per request while nothing is written: one scan, however many lists a
	 * request builds (the Administrator Dashboard asks for one per mentor).
	 *
	 * **Why the memo is keyed by `wp_cache_get_last_changed( 'posts' )`.** WordPress moves that value whenever a post
	 * or its meta is written (`clean_post_cache()` and the post meta hooks call `wp_cache_set_posts_last_changed()`),
	 * so any write, the fill's included, gives the next build a new key and a fresh scan, with no hook of this class
	 * to keep in step. Without the function there is no memo: every build scans.
	 *
	 * @param string   $post_type A post type.
	 * @param string[] $statuses  The statuses to read.
	 * @param callable $get       The type's reader of one post.
	 * @return array[] The live records, in post order; a removed one is in no answer.
	 */
	private static function scan( $post_type, array $statuses, callable $get ): array {
		$changed = function_exists( 'wp_cache_get_last_changed' ) ? (string) wp_cache_get_last_changed( 'posts' ) : '';

		if ( '' !== $changed && isset( self::$scans[ $post_type ] ) && self::$scans[ $post_type ]['changed'] === $changed ) {
			return self::$scans[ $post_type ]['records'];
		}

		$records = array();

		foreach ( self::posts( $post_type, $statuses ) as $post_id ) {
			$record = call_user_func( $get, $post_id );

			if ( null !== $record && ! $record['removed'] ) {
				$records[] = $record;
			}
		}

		if ( '' !== $changed ) {
			self::$scans[ $post_type ] = array(
				'changed' => $changed,
				'records' => $records,
			);

			if ( WPCPM_Enrollments::POST_TYPE === $post_type ) {
				WPCPM_Enrollments::read_all( $records, $changed );
			}
		}

		return $records;
	}

	/**
	 * Every post of a type at the statuses named, in one query that primes the post and meta caches, so the reads of
	 * each post that follow ask the database nothing more.
	 *
	 * @param string   $post_type A post type.
	 * @param string[] $statuses  The statuses to read: named, never `any`.
	 * @return int[] Post IDs, in post order.
	 */
	private static function posts( $post_type, array $statuses ): array {
		/**
		 * What get_posts() answers, or a stand-in's rows in the suites.
		 *
		 * @var mixed[] $posts
		 */
		$posts = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => $statuses,
				'numberposts'            => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'suppress_filters'       => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		$ids = array();

		foreach ( (array) $posts as $post ) {
			if ( is_object( $post ) && isset( $post->ID ) ) {
				$ids[] = (int) $post->ID;
			}
		}

		return $ids;
	}

	/**
	 * Whether a writer other than `write_list()` may write: the switch's token, or the site keeping the record.
	 *
	 * @param mixed $token The token given.
	 * @return bool
	 */
	private static function may_write( $token ): bool {
		return self::FOR_SWITCH === $token || self::on_site();
	}

	/**
	 * Whether the site keeps the record: `WPCPM_People::on_site()`, the setting `people_on_site`, which nothing
	 * registers or writes in release 1.
	 *
	 * @return bool
	 */
	private static function on_site(): bool {
		return WPCPM_People::on_site();
	}

	/**
	 * The refusal of a writer while the site does not keep the record.
	 *
	 * @return WP_Error
	 */
	private static function refused(): WP_Error {
		return new WP_Error( self::REFUSED, __( 'The site does not keep the students\' and mentors\' record yet, so the views were not written.', 'wpcredits-program-manager' ) );
	}

	/**
	 * One answer of an array field, as text.
	 *
	 * @param mixed  $values The field: an array, or `array()` for one never written.
	 * @param string $name   The answer's name.
	 * @return string '' when the field holds no such answer.
	 */
	private static function cell( $values, $name ): string {
		return is_array( $values ) && isset( $values[ $name ] ) ? self::text( $values[ $name ] ) : '';
	}

	/**
	 * A stored scalar as trimmed text; anything else as ''.
	 *
	 * @param mixed $value A value as post meta gives it back.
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
