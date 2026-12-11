<?php
/**
 * The views of the site's record of students and mentors (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
 * **A school's roster rows** are computed from the record in `WPCPM_Roster_Index::KEYS`' shape, keyed by the
 * enrollment's Students row ID as the index keys rows today; an enrollment made from a report row alone has no
 * Students row and so no roster row. The status is the stored raw status while it still maps to the stored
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
 * gone (the list is what lets an account read a student's report). Nothing here prints anything: the rows are data.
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

	/** The version the mentors sync stores its sponsorship index under. */
	private const SPONSORSHIP_VERSION = 1;

	/** Where a mentor's WordPress.org profile is, as the syncs write it. */
	private const PROFILE_BASE = 'https://profiles.wordpress.org/';

	/** The students sync's time of a student's last write (`WPCPM_Students_Sync::META_UPDATED`). */
	private const META_STUDENT_UPDATED = 'wpcpm_student_updated';

	/**
	 * The scans of this request, by post type: `changed` (the posts cache's last-changed value they were read under)
	 * and `records`. See `scan()`.
	 *
	 * @var array
	 */
	private static $scans = array();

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
			$enrollments[ $record['key'] ] = array(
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

		$mentors = array();

		foreach ( self::mentor_records() as $record ) {
			$mentors[ $record['key'] ] = array(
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

		return array(
			'built'       => time(),
			'enrollments' => $enrollments,
			'mentors'     => $mentors,
		);
	}

	/**
	 * The stored list view, or one built now when none is stored. Writes nothing.
	 *
	 * @return array In `build_list()`'s shape.
	 */
	public static function list_view(): array {
		$stored = get_option( self::OPT_LIST );

		if ( is_array( $stored ) && isset( $stored['enrollments'], $stored['mentors'] ) && is_array( $stored['enrollments'] ) && is_array( $stored['mentors'] ) ) {
			return $stored;
		}

		return self::build_list();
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
	 * @return array Rows in `WPCPM_Roster_Index::KEYS`' shape, keyed by Students record ID; `array()` for a value that
	 *               is no record ID.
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
	 * @return array `by_institution` (Institutions record ID => rows keyed by Students record ID), `unlinked` (the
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

		$tracks  = self::track_statuses();
		$tracked = WPCPM_Mentors_Sync::tracked_statuses();
		$rows    = array();

		foreach ( self::enrollment_records() as $record ) {
			if ( self::text( $record['mentor'] ) !== $mentor_key ) {
				continue;
			}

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
		$records = array();

		foreach ( WPCPM_Enrollments::by_person( $user_id ) as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && ! $record['removed'] ) {
				$records[ $post_id ] = $record;
			}
		}

		if ( array() !== $records ) {
			$tracks  = self::track_statuses();
			$tracked = WPCPM_Mentors_Sync::tracked_statuses();
			$stamped = get_user_meta( (int) $user_id, self::META_STUDENT_RECORD_ID, true );
			$chosen  = self::followed( $records, self::current_in( $records ), is_scalar( $stamped ) ? trim( (string) $stamped ) : '', $tracks, $tracked );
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
			$keys[ self::META_STUDENT_ACTIVE ]      = in_array( $status, $tracked['active'], true ) ? 1 : 0;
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
	 * Every roster row, in post order.
	 *
	 * @return array Rows keyed by Students record ID.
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
	 * @param array    $record An enrollment, as `WPCPM_Enrollments::get()` answers it.
	 * @param array    $names  Mentor key => the live mentor record's name.
	 * @param string[] $tracks The live tracks' statuses, as `WPCPM_Tracks::live()` keys them.
	 * @return array|null Null for an enrollment with no Students row, and for one no school is ever shown.
	 */
	private static function roster_row( array $record, array $names, array $tracks ): ?array {
		$airtable = is_array( $record['airtable'] ) ? $record['airtable'] : array();
		$students = isset( $airtable['students'] ) ? self::text( $airtable['students'] ) : '';
		$reports  = isset( $airtable['reports'] ) ? self::text( $airtable['reports'] ) : '';

		if ( '' === $students ) {
			return null;
		}

		$status = self::status_of( $record, $tracks );

		if ( in_array( $status, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
			return null;
		}

		$email  = self::text( $record['email'] );
		$mentor = self::text( $record['mentor'] );

		return array(
			'record_id'      => $students,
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

		if ( ! in_array( $status, $tracked['all'], true ) || in_array( $status, WPCPM_Roster_Index::NEVER_SHOWN, true ) ) {
			return null;
		}

		return array(
			'record_id'      => $record['key'],
			'name'           => self::text( $record['name'] ),
			'email'          => self::text( $record['email'] ),
			'status'         => $status,
			'is_past'        => in_array( $status, $tracked['past'], true ),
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
			'is_past'            => in_array( $status, $tracked['past'], true ),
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

		$cached = get_transient( WPCPM_WPorg_Profile::CACHE_PREFIX . md5( $username ) );

		return is_array( $cached ) && array() !== $cached ? $cached : null;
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
	 * @param array    $record An enrollment.
	 * @param string[] $tracks The live tracks' statuses.
	 * @return string
	 */
	private static function status_of( array $record, array $tracks ): string {
		$state  = self::text( $record['state'] );
		$stored = self::text( $record['status'] );

		return WPCPM_Enrollment_States::from_airtable( $stored, $tracks ) === $state ? $stored : WPCPM_Enrollment_States::airtable_words( $state, $stored );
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
			$status = self::status_of( $record, $tracks );

			if ( in_array( $status, $tracked['active'], true ) ) {
				$active[ $post_id ] = $record;
			}

			if ( in_array( $status, $tracked['all'], true ) ) {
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
		if ( array() === $card || '' === $card['username'] || ! class_exists( 'WPCPM_WPorg_Profile' ) || false !== get_transient( WPCPM_WPorg_Profile::CACHE_PREFIX . md5( $card['username'] ) ) ) {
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
