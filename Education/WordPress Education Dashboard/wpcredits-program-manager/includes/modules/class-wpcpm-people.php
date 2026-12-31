<?php
/**
 * The one reader of students and mentors (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every answer about a student or a mentor, from one place: the copies the syncs keep today, or the site's
 * record (design 5).
 *
 * **Two sources.** `copies` answers from what the students sync and the mentors sync write on the accounts and
 * in the roster options, as every screen reads them today. `record` answers from the site's own record (the
 * enrollments, the mentor records and their views). `source()` says which one a call reads: given nothing, the
 * one `on_site()` names; given `record`, the record; given anything else, the copies. Only the report of
 * differences passes a source (it must read both while the setting is off); every other caller passes nothing.
 *
 * **Off, as it ships.** `on_site()` reads the setting `people_on_site`, which nothing registers or writes in
 * release 1, so every answer is the copies' answer, the same one the old getters gave.
 *
 * **The copies branch never calls a door.** The five old getters (`WPCPM_Students_Sync::get_program()`,
 * `::get_mentor()`, `::user_for_record()`, `::counts_by_status()` and `WPCPM_Mentors_Dashboard::get_mentees()`)
 * ask this class first when it is loaded. Their bodies moved, unchanged, into the copy readers
 * (`program_copy()`, `mentor_copy()`, `record_copy_user()`, `counts_copy()`, `mentees_copy()`), and this class
 * calls those, so no answer loops back through a door.
 *
 * **The record branch** (task A10) answers from the enrollments and the mentor records, through
 * `WPCPM_People_Views`' builders, never from a mentee list or a roster option, which hold the copies while the
 * setting is off; the report of differences reads it while the copies are in charge. The stored list view is read
 * for the counts, as 4.7 says; only `write_list()` writes it, and only from the record.
 *
 * **Two account keys are read** (through `account_keys_for()`, for `program_row()` and `mentor_card()`), so those two
 * answers are not the record's alone. The stamp `wpcpm_student_record_id` decides which enrollment an account
 * follows when it names one of them (plan section 11, item 87), and the stored `wpcpm_student_mentor` lends its
 * profile facts to a card when nothing is cached for that mentor (item 74). For a reader of the report of
 * differences: while the stamp agrees with the copies, a difference in which enrollment a student follows is not
 * seen, since both sides follow the stamped one; and a card's profile facts can agree because they were borrowed
 * from the copy. It keeps 4.7's types
 * (an account the record names that is gone is null) and today's rules where the views keep them: a mentor's list
 * is the mentors sync's two status lists, and an inactive mentor holds none (plan section 11, items 70 and 85).
 *
 * **Its queries.** A list (`mentees_of()`, `roster_rows()`, `mentors()`, the two counts) is built from the views'
 * one scan of each post type a request, never from a lookup per row (items 44 and 88); the counts read the stored
 * list view when there is one. Everything else looks up one person or one key: `WPCPM_Enrollments::by_person()`
 * once, `WPCPM_Mentor_Records::for_user()` once, or up to three `find_by_key()` lookups (bin/test-people-reader.php
 * pins each answer's count).
 *
 * **What it holds back** (release 1). An enrollment is answered with `WPCPM_Enrollments::get()`'s fields, less
 * four things (`held_back()` says why): the accessibility needs, the sealed certificate code, the reason at any
 * state but Dropped out, and the fill's stamp. A program row and a mentor's list carry no accessibility
 * disclosure: the views build them with ''.
 *
 * **Two answers of release 2.** `has_card()` says who has a Student Report Card, and `access_of()` is the one fenced
 * reader of an enrollment's accessibility needs, for the viewers who may read them.
 *
 * **One listener** (release 2). When an account is deleted while the site keeps the record, `on_account_deleted()`
 * hands it to the two stores' `release_account()`, so the enrollments it held are held by their addresses again and
 * its mentor record by nobody, before WordPress moves anything.
 *
 * Reads only, but for that listener: no email, no Airtable request.
 */
final class WPCPM_People {

	/**
	 * Tokens held until each account's deleted_user action.
	 *
	 * @var array
	 */
	private static $deletion_guards = array();

	/** The setting that puts the site's record in charge (release 2's; nothing writes it in release 1). */
	const SETTING = 'people_on_site';

	/** The copies the syncs keep, as every screen reads them today. */
	const SOURCE_COPIES = 'copies';

	/** The site's own record. */
	const SOURCE_RECORD = 'record';

	/** A mentor record's state while mentoring (`WPCPM_Mentor_Records::ACTIVE`). */
	private const MENTOR_ACTIVE = 'active';

	/** A mentor record's state once mentoring ended (`WPCPM_Mentor_Records::INACTIVE`). */
	private const MENTOR_INACTIVE = 'inactive';

	/** The account key a student's program row is in (`WPCPM_Students_Sync::META_PROGRAM`). */
	private const KEY_PROGRAM = 'wpcpm_student_program';

	/** The account key a student's mentor card is in (`WPCPM_Students_Sync::META_MENTOR`). */
	private const KEY_MENTOR = 'wpcpm_student_mentor';

	/**
	 * Whether the site's record is in charge of students and mentors.
	 *
	 * @phpstan-impure It reads the setting, which a request can change (the way back turns it off, and reads it back).
	 *
	 * @return bool
	 */
	public static function on_site(): bool {
		return ! empty( WPCPM_Settings::get_value( self::SETTING, false ) );
	}

	/**
	 * `on_site()` as the database has it now, past every copy this request holds: for a step that cannot be undone, in
	 * a run long enough for another request to have turned the setting off meanwhile. A read that fails answers false.
	 *
	 * The list of options loaded at the start is dropped whole when it names the settings, and WordPress builds it from
	 * the table again. It is never written back with the name taken out: another request may change another option
	 * between the read of the list and that write, and the write would put that option's older value back.
	 *
	 * @phpstan-impure It reads the setting afresh, so two asks of one request can answer differently.
	 *
	 * @return bool
	 */
	public static function on_site_fresh(): bool {
		wp_cache_delete( WPCPM_Settings::OPT_NAME, 'options' );

		$loaded = wp_cache_get( 'alloptions', 'options', true );

		if ( is_array( $loaded ) && array_key_exists( WPCPM_Settings::OPT_NAME, $loaded ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}

		return self::on_site();
	}

	/**
	 * The source a call reads.
	 *
	 * @param mixed $source '' (or nothing) to follow `on_site()`; `record` for the record; anything else is the copies.
	 * @return string `SOURCE_RECORD` or `SOURCE_COPIES`.
	 */
	public static function source( $source = '' ): string {
		if ( '' === $source ) {
			return self::on_site() ? self::SOURCE_RECORD : self::SOURCE_COPIES;
		}

		return self::SOURCE_RECORD === $source ? self::SOURCE_RECORD : self::SOURCE_COPIES;
	}

	/**
	 * A student's own program row, as the Student Report Card reads it. From the record: the row
	 * `WPCPM_People_Views::account_keys_for()` computes for the enrollment the account follows (the students sync's
	 * choice, plan section 11, items 71 and 87); `array()` for an account that holds no live enrollment.
	 *
	 * @param int    $user_id A student's account.
	 * @param string $source  A source, '' to follow the setting.
	 * @return array
	 */
	public static function program_row( $user_id, $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			return self::account_key( $user_id, self::KEY_PROGRAM );
		}

		return WPCPM_Students_Sync::program_copy( $user_id );
	}

	/**
	 * A student's enrollments. The copies hold one at most: the program row, its key the row's `record_id` and its
	 * state read from its status.
	 *
	 * From the record: every live enrollment the account is the author of (`WPCPM_Enrollments::by_person()`, one
	 * query), each as `held_back()` answers it; the current ones first (read from the state, never the flag alone,
	 * item 50; a second current one is listed, never hidden), then by start date, newest first, one with no start
	 * date last, one start date by the greater key, as the views' `newest()` orders them. An author that is no account any more is answered under the ID it
	 * carries, as `by_person()` finds it (item 38).
	 *
	 * @param int    $user_id A student's account.
	 * @param string $source  A source, '' to follow the setting.
	 * @return array[] From the copies, each `key`, `user_id`, `state` (a state of `WPCPM_Enrollment_States`) and
	 *                 `status` (the program row's status, trimmed, as its state is read); none for a row with no
	 *                 key, for Duplicated (`ARCHIVED`, which makes no enrollment), or for a status no state holds
	 *                 (a cohort's name). From the record, `get()`'s fields, as `held_back()` leaves them.
	 */
	public static function enrollments_of( $user_id, $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			return self::record_enrollments( $user_id );
		}

		$program = WPCPM_Students_Sync::program_copy( $user_id );
		$key     = isset( $program['record_id'] ) && is_scalar( $program['record_id'] ) ? trim( (string) $program['record_id'] ) : '';

		if ( '' === $key ) {
			return array();
		}

		$status = isset( $program['program'] ) && is_scalar( $program['program'] ) ? trim( (string) $program['program'] ) : '';
		$state  = WPCPM_Enrollment_States::from_airtable( $status, self::track_statuses() );

		if ( ! array_key_exists( $state, WPCPM_Enrollment_States::states() ) ) {
			return array();
		}

		return array(
			array(
				'key'     => $key,
				'user_id' => (int) $user_id,
				'state'   => $state,
				'status'  => $status,
			),
		);
	}

	/**
	 * One enrollment by its key. The copies hold no enrollment of their own.
	 *
	 * From the record: `WPCPM_Enrollments::get( find_by_key() )`, so an old Students or Students Reports ID answers
	 * the enrollment it came from; a string key is trimmed first, as the copies trim a record ID. Answered as
	 * `held_back()` leaves it; null for a key no live enrollment holds.
	 *
	 * @param string $key    An enrollment key.
	 * @param string $source A source, '' to follow the setting.
	 * @return array|null
	 */
	public static function enrollment( $key, $source = '' ): ?array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$record = self::record_enrollment( $key );

			return null === $record ? null : self::held_back( $record );
		}

		unset( $key );

		return null;
	}

	/**
	 * Many students' enrollments, from the record: `enrollment()` of each key, their posts and meta read together and
	 * not one by one. The list view says which post holds a key; what is answered is the post's own.
	 *
	 * @param string[] $keys Enrollment keys.
	 * @return array[] By key, in the order asked; a key no live enrollment holds is left out.
	 */
	public static function enrollments( array $keys ): array {
		$keys  = array_values( array_unique( array_map( 'strval', $keys ) ) );
		$posts = array_map( 'intval', array_column( array_intersect_key( WPCPM_People_Views::list_view()['enrollments'], array_flip( $keys ) ), 'post_id', 'key' ) );
		$out   = array();

		if ( array() !== $posts ) {
			_prime_post_caches( array_values( $posts ), false, true );
		}

		foreach ( $keys as $key ) {
			$record = isset( $posts[ $key ] ) ? WPCPM_Enrollments::get( $posts[ $key ] ) : null;

			// A key the list does not have, or has at a post that is not it any more, is looked for as `enrollment()` does.
			if ( null === $record || $record['removed'] || $key !== $record['key'] ) {
				$record = self::record_enrollment( $key );
			}

			if ( null !== $record ) {
				$out[ $key ] = self::held_back( $record );
			}
		}

		return $out;
	}

	/**
	 * The account behind a student's key.
	 *
	 * From the record: the author of the live enrollment the key finds (`find_by_key()`, by its key or an old
	 * Airtable ID), and nothing else: a mentor's key answers null, since this is the door of the
	 * report route, which draws a student's card. Null too for one held by address (author 0), for an author that is
	 * no account any more, and for a key no live enrollment holds. A string key is trimmed first, as the
	 * copies trim it.
	 *
	 * @param string $key    A Students record ID (an enrollment key on the record).
	 * @param string $source A source, '' to follow the setting.
	 * @return WP_User|null
	 */
	public static function user_for_key( $key, $source = '' ): ?WP_User {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$record = self::record_enrollment( $key );
			$user   = null !== $record && $record['user_id'] > 0 ? get_user_by( 'id', $record['user_id'] ) : false;

			return $user instanceof WP_User ? $user : null;
		}

		return WPCPM_Students_Sync::record_copy_user( $key );
	}

	/**
	 * The contact card of a student's mentor. From the record: the card `WPCPM_People_Views::account_keys_for()`
	 * computes for the enrollment the account follows, `array()` with no live mentor record.
	 *
	 * @param int    $user_id A student's account.
	 * @param string $source  A source, '' to follow the setting.
	 * @return array
	 */
	public static function mentor_card( $user_id, $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			return self::account_key( $user_id, self::KEY_MENTOR );
		}

		return WPCPM_Students_Sync::mentor_copy( $user_id );
	}

	/**
	 * The students assigned to a mentor.
	 *
	 * From the record: what the record's writer would leave on the account (plan section 11, item 85), so the list
	 * fails closed as today's revoke makes it: `WPCPM_People_Views::mentees_for()` of the key of the account's live
	 * mentor record when that record is active, and `array()` for an inactive record or an account with none. The
	 * views compute a list for any mentor key; this is where the rule is applied for a reader.
	 *
	 * @param int    $mentor_user_id A mentor's account.
	 * @param string $source         A source, '' to follow the setting.
	 * @return array[]
	 */
	public static function mentees_of( $mentor_user_id, $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$mentor = self::account_mentor( $mentor_user_id );

			return null !== $mentor && self::MENTOR_ACTIVE === $mentor['state'] ? WPCPM_People_Views::mentees_for( $mentor['key'] ) : array();
		}

		return WPCPM_Mentors_Dashboard::mentees_copy( $mentor_user_id );
	}

	/**
	 * One institution's roster rows. From the record: `WPCPM_People_Views::roster_rows_for()`.
	 *
	 * @param string $institution An Institutions record ID.
	 * @param string $source      A source, '' to follow the setting.
	 * @return array Rows keyed by Students record ID.
	 */
	public static function roster_rows( $institution, $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			return WPCPM_People_Views::roster_rows_for( $institution );
		}

		return WPCPM_Roster_Index::rows( $institution );
	}

	/**
	 * Whether an account has program details of its own.
	 *
	 * The copies: the Student role, or a student record ID on the account (`WPCPM_Students_Dashboard::is_student()`).
	 * From the record: an existing account that is the author of a live enrollment whose state is current or
	 * Graduated (graduates keep the Student Report Card), read from the state (item 50). Neither the role nor the
	 * stamp counts there, so the two answers differ for an account with the role or the stamp and no such enrollment
	 * (only closed ones but Graduated, or none), and for one the record holds a current or graduated enrollment for
	 * that has neither (a registered student, a graduate never stamped).
	 *
	 * @param int|WP_User|null $user An account; null for the current one, as the Students dashboard reads it.
	 * @param string           $source A source, '' to follow the setting.
	 * @return bool
	 */
	public static function is_student( $user, $source = '' ): bool {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$user = WPCPM_Roles::resolve_user( $user );

			if ( ! $user instanceof WP_User || ! $user->exists() ) {
				return false;
			}

			foreach ( WPCPM_Enrollments::by_person( $user->ID ) as $post_id ) {
				$record = WPCPM_Enrollments::get( $post_id );
				$state  = null === $record || $record['removed'] ? '' : (string) $record['state'];

				if ( WPCPM_Enrollment_States::is_current( $state ) || WPCPM_Enrollment_States::GRADUATED === $state ) {
					return true;
				}
			}

			return false;
		}

		return WPCPM_Students_Dashboard::is_student( $user );
	}

	/**
	 * Whether an account has a student list of its own.
	 *
	 * The copies: the Mentor role, or a mentor record ID on the account (`WPCPM_Mentors_Dashboard::is_mentor()`),
	 * which a revoke leaves in place. From the record: an existing account whose live mentor record is active, the
	 * same rule that gives it a list (`mentees_of()`); neither the role nor the stamp counts there.
	 *
	 * @param int|WP_User|null $user An account; null for the current one, as the Mentors dashboard reads it.
	 * @param string           $source A source, '' to follow the setting.
	 * @return bool
	 */
	public static function is_mentor( $user, $source = '' ): bool {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$user = WPCPM_Roles::resolve_user( $user );

			if ( ! $user instanceof WP_User || ! $user->exists() ) {
				return false;
			}

			$mentor = self::account_mentor( $user->ID );

			return null !== $mentor && self::MENTOR_ACTIVE === $mentor['state'];
		}

		return WPCPM_Mentors_Dashboard::is_mentor( $user );
	}

	/**
	 * One mentor by key, in the row shape of `WPCPM_Mentor_Records::all()`. From the record: the live mentor
	 * record of that key exactly (`WPCPM_Mentor_Records::find_by_key()`), as `all()` shapes a row.
	 *
	 * @param string $key    A mentor key.
	 * @param string $source A source, '' to follow the setting.
	 * @return array|null The row, or null when no mentor holds the key.
	 */
	public static function mentor( $key, $source = '' ): ?array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$mentor = self::record_mentor( $key );

			return null === $mentor ? null : self::mentor_row( $mentor );
		}

		if ( ! is_string( $key ) || '' === $key ) {
			return null;
		}

		foreach ( self::mentors( '', self::SOURCE_COPIES ) as $row ) {
			if ( $row['key'] === $key ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Every mentor, in the row shape of `WPCPM_Mentor_Records::all()`. The copies build each row from an account of
	 * `WPCPM_Mentors_Dashboard::all_mentors()` that carries a mentor record ID: `key` that ID, `post_id` 0,
	 * `user_id`, `name` (the display name), `email` (trimmed and lowercased, as a mentor record keeps it), `state`
	 * (`active` only when the sync's Active flag is 1, as the Mentors screen and the engagement report read it;
	 * `inactive` for 0 and for no flag), and `country` and `since` '' (the copies
	 * hold neither on the account).
	 *
	 * From the record: every live mentor record, in the shape and the order of `WPCPM_Mentor_Records::all()`, read
	 * from the views' one scan of the mentor records (`WPCPM_People_Views::build_list()`), never a read per record.
	 *
	 * @param string $state  `active` or `inactive` for those alone, '' for every one.
	 * @param string $source A source, '' to follow the setting.
	 * @return array[] From the copies in `all_mentors()`' order, by display name; from the record in post order.
	 */
	public static function mentors( $state = '', $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			if ( ! in_array( $state, array( '', self::MENTOR_ACTIVE, self::MENTOR_INACTIVE ), true ) ) {
				return array();
			}

			$rows = array();

			foreach ( WPCPM_People_Views::build_list()['mentors'] as $row ) {
				$row = self::mentor_row( $row );

				if ( '' === $state || $row['state'] === $state ) {
					$rows[] = $row;
				}
			}

			return $rows;
		}

		$rows = array();

		foreach ( WPCPM_Mentors_Dashboard::all_mentors() as $user ) {
			$key = trim( (string) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_RECORD_ID, true ) );

			if ( '' === $key ) {
				continue;
			}

			$row = array(
				'key'     => $key,
				'post_id' => 0,
				'user_id' => (int) $user->ID,
				'name'    => (string) $user->display_name,
				'email'   => strtolower( trim( (string) $user->user_email ) ),
				'state'   => 1 === (int) get_user_meta( $user->ID, WPCPM_Mentors_Sync::META_ACTIVE, true ) ? self::MENTOR_ACTIVE : self::MENTOR_INACTIVE,
				'country' => '',
				'since'   => '',
			);

			if ( '' === $state || $row['state'] === $state ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * How many students hold each state, the copies' statuses read as states. From the record: every live
	 * enrollment of the list view (`WPCPM_People_Views::list_view()`, built when none is stored) counted by its state;
	 * the record counts enrollments, held by an account or an address, where the copies count the accounts that hold
	 * a program row.
	 *
	 * @param string $source A source, '' to follow the setting.
	 * @return array<string,int> State => count, in `WPCPM_Enrollment_States::states()`' order; a status no state
	 *                           holds is counted by none.
	 */
	public static function counts_by_state( $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$counts = array_fill_keys( array_keys( WPCPM_Enrollment_States::states() ), 0 );

			foreach ( self::listed_enrollments() as $row ) {
				$state = isset( $row['state'] ) && is_string( $row['state'] ) ? $row['state'] : '';

				if ( array_key_exists( $state, $counts ) ) {
					++$counts[ $state ];
				}
			}

			return array_filter( $counts );
		}

		$tracks = self::track_statuses();
		$counts = array_fill_keys( array_keys( WPCPM_Enrollment_States::states() ), 0 );

		foreach ( WPCPM_Students_Sync::counts_copy() as $status => $count ) {
			$state = WPCPM_Enrollment_States::from_airtable( (string) $status, $tracks );

			if ( array_key_exists( $state, $counts ) ) {
				$counts[ $state ] += (int) $count;
			}
		}

		return array_filter( $counts );
	}

	/**
	 * How many students hold each status, as `WPCPM_Students_Sync::counts_by_status()` answers. From the record:
	 * every live enrollment of the list view counted under the words its state says in Airtable
	 * (`WPCPM_Enrollment_States::airtable_words()`, an enrolled one under its track's own status), in the order the
	 * words first appear; a state with no words (Waiting for a decision, or enrolled on a track the site no longer
	 * runs) is counted by none, as the copies count an empty status by none.
	 *
	 * @param string $source A source, '' to follow the setting.
	 * @return array<string,int> Status words => count.
	 */
	public static function counts_by_status( $source = '' ): array {
		if ( self::SOURCE_RECORD === self::source( $source ) ) {
			$statuses = array();
			$counts   = array();

			foreach ( WPCPM_Tracks::live() as $status => $track ) {
				$statuses[ (string) $track['key'] ] = (string) $status;
			}

			foreach ( self::listed_enrollments() as $row ) {
				$state = isset( $row['state'] ) && is_string( $row['state'] ) ? $row['state'] : '';
				$track = isset( $row['track'] ) && is_scalar( $row['track'] ) && isset( $statuses[ (string) $row['track'] ] ) ? $statuses[ (string) $row['track'] ] : '';
				$words = WPCPM_Enrollment_States::airtable_words( $state, $track );

				if ( '' !== $words ) {
					$counts[ $words ] = isset( $counts[ $words ] ) ? $counts[ $words ] + 1 : 1;
				}
			}

			return $counts;
		}

		return WPCPM_Students_Sync::counts_copy();
	}

	/**
	 * How many students each track has, from the record, by the track an enrollment names and never by the words of its
	 * state: a student waiting for graduation is on their track, and "Pending graduation" names none.
	 *
	 * - `now`: every live enrollment whose program is not over (`WPCPM_Enrollment_States::current_states()`), but for:
	 * - `waiting`: a student who waits for a decision. They are on no track yet: theirs is what they asked for, or what
	 *   their school chose, and an Administrator decides.
	 * - `past`: every closed one that entered the program, with an account or without: an Administrator, a mentor and a
	 *   school read its answers with the track's questions. Left out: Spam, and one declined while it waited for a decision
	 *   (`never_entered()`).
	 *
	 * The record's alone, with no `$source`: a copy's status does not say which track a finished student was on.
	 *
	 * @return array<string,array{now:int,past:int,waiting:int}> Track key => counts; a track no enrollment names is not in it.
	 */
	public static function counts_by_track(): array {
		return self::tally( self::listed_enrollments() );
	}

	/**
	 * How many students one track has, by the rule of `counts_by_track()`, read from the enrollments themselves and not
	 * from the list view, whose row of a student may be behind: what decides whether a track is taken off the live site.
	 *
	 * @param string $track A track's key.
	 * @return array{now:int,past:int,waiting:int}
	 */
	public static function count_on_track( $track ): array {
		$rows = array();

		foreach ( WPCPM_Enrollments::on_track( $track ) as $post_id ) {
			$rows[] = array(
				'post_id' => $post_id,
				'track'   => (string) $track,
				'state'   => get_post_meta( $post_id, WPCPM_Enrollments::META_STATE, true ),
			);
		}

		return self::tally( $rows )[ (string) $track ] ?? array(
			'now'     => 0,
			'past'    => 0,
			'waiting' => 0,
		);
	}

	/**
	 * Rows counted by their track, as `counts_by_track()` tells it.
	 *
	 * @param array[] $rows Each with its `track`, its `state` and its `post_id`.
	 * @return array<string,array{now:int,past:int,waiting:int}>
	 */
	private static function tally( array $rows ): array {
		$now    = WPCPM_Enrollment_States::current_states();
		$past   = array_diff( WPCPM_Enrollment_States::closed_states(), array( WPCPM_Enrollment_States::SPAM ) );
		$counts = array();
		$never  = self::never_entered( $rows );

		foreach ( $rows as $at => $row ) {
			$track = isset( $row['track'] ) && is_scalar( $row['track'] ) ? (string) $row['track'] : '';
			$state = isset( $row['state'] ) && is_string( $row['state'] ) ? $row['state'] : '';
			$group = in_array( $state, $now, true ) ? 'now' : ( in_array( $state, $past, true ) ? 'past' : '' );

			$group = WPCPM_Enrollment_States::REGISTERED === $state ? 'waiting' : $group;

			if ( '' === $track || '' === $group || isset( $never[ $at ] ) ) {
				continue;
			}

			if ( ! isset( $counts[ $track ] ) ) {
				$counts[ $track ] = array(
					'now'     => 0,
					'past'    => 0,
					'waiting' => 0,
				);
			}

			++$counts[ $track ][ $group ];
		}

		return $counts;
	}

	/**
	 * The rows that are of somebody declined while they waited for a decision: Not continuing, closed
	 * straight from the registration, as "My programs" leaves it out (`WPCPM_Student_Report_Form::tracks_of()`). The list
	 * does not hold what a row was closed from, so it is read from the enrollments, for these rows alone and all at once.
	 * The record of before the move cannot tell such a one from a student who began, and says it began.
	 *
	 * @param array[] $rows The rows.
	 * @return array<int|string,int> The row's key => its enrollment.
	 */
	private static function never_entered( array $rows ): array {
		$declined = array();

		foreach ( $rows as $at => $row ) {
			if ( WPCPM_Enrollment_States::NOT_MOVING_FORWARD === ( $row['state'] ?? '' ) && is_scalar( $row['post_id'] ?? null ) && (int) $row['post_id'] > 0 ) {
				$declined[ $at ] = (int) $row['post_id'];
			}
		}

		if ( array() !== $declined ) {
			_prime_post_caches( array_values( array_unique( $declined ) ), false, true );
		}

		return array_filter(
			$declined,
			static function ( $post_id ) {
				return WPCPM_Enrollment_States::REGISTERED === get_post_meta( $post_id, WPCPM_Enrollments::META_CLOSED_FROM, true );
			}
		);
	}

	/**
	 * Whether an account has a Student Report Card.
	 *
	 * The copies: `WPCPM_Students_Dashboard::is_student()`, the Student role or a student record ID on the account. From
	 * the record: an existing account that is the author of a live enrollment at any state but Waiting for a decision
	 * and Spam, read from the state, never the current flag: a past student keeps the card, read-only, and a registrant has none
	 * before being enrolled.
	 *
	 * @param int|WP_User|null $user   An account; null for the current one.
	 * @param string           $source A source, '' to follow the setting.
	 * @return bool
	 */
	public static function has_card( $user, $source = '' ): bool {
		if ( self::SOURCE_RECORD !== self::source( $source ) ) {
			return WPCPM_Students_Dashboard::is_student( $user );
		}

		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		foreach ( WPCPM_Enrollments::by_person( $user->ID ) as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );
			$state  = null === $record || $record['removed'] ? '' : (string) $record['state'];

			if ( '' !== $state && ! in_array( $state, array( WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::SPAM ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * An enrollment's accessibility needs, for the one viewer who may read them: the enrollment's
	 * own account, the account of its mentor's active record, or an account that may manage the program. Never a
	 * school's member: an account that acts for a school (it holds an institution's record ID) reads '' before any
	 * of the three is asked, whatever else it may do. The fenced reader: the reader's other answers keep the needs
	 * back (`held_back()`).
	 *
	 * From the copies it answers '': the copies hold no accessibility needs of an enrollment.
	 *
	 * @param string           $key    An enrollment key, or an old Airtable ID it came from.
	 * @param int|WP_User|null $viewer The account that reads; null for the current one.
	 * @return string The needs as written, or ''.
	 */
	public static function access_of( $key, $viewer = null ): string {
		if ( self::SOURCE_RECORD !== self::source() ) {
			return '';
		}

		$record = self::record_enrollment( $key );
		$access = null !== $record && is_string( $record['access'] ) ? $record['access'] : '';

		if ( '' === $access ) {
			return '';
		}

		if ( null === $viewer ) {
			$viewer = wp_get_current_user();
		} elseif ( ! $viewer instanceof WP_User ) {
			$viewer = is_numeric( $viewer ) && (int) $viewer > 0 ? get_user_by( 'id', (int) $viewer ) : null;
		}

		if ( ! $viewer instanceof WP_User || ! $viewer->exists() ) {
			return '';
		}

		// A school's member reads no student's needs, whatever capability the account holds.
		if ( class_exists( 'WPCPM_Institution_Members' ) && '' !== trim( (string) get_user_meta( $viewer->ID, WPCPM_Institution_Members::META_RECORD_ID, true ) ) ) {
			return '';
		}

		if ( $record['user_id'] > 0 && $record['user_id'] === (int) $viewer->ID ) {
			return $access;
		}

		$mentor = is_string( $record['mentor'] ) && '' !== $record['mentor'] ? self::record_mentor( $record['mentor'] ) : null;

		if ( null !== $mentor && self::MENTOR_ACTIVE === $mentor['state'] && (int) $mentor['user_id'] > 0 && (int) $mentor['user_id'] === (int) $viewer->ID ) {
			return $access;
		}

		return user_can( $viewer, WPCPM_Roles::CAP_MANAGE ) ? $access : '';
	}

	/**
	 * Whether the students' and mentors' record may move to the site now (design 8.3): the guard's twelve
	 * conditions, read from the site and judged in their order, the first that refuses answered. Only the switch's
	 * command asks it.
	 *
	 * @param array $options `yes` (bool): the Airtable steps of the day are confirmed; `compared` (array): the
	 *                       answer of the switch's comparing fill.
	 * @return true|WP_Error
	 */
	public static function may_turn_on( array $options = array() ) {
		return WPCPM_People_Guard::judge( WPCPM_People_Guard::facts( $options ) );
	}

	/**
	 * Hook the listener of an account's deletion (release 2), at priority 5, before any other listener of
	 * `delete_user`.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'delete_user', array( __CLASS__, 'on_account_deleted' ), 5, 3 );
		add_action( 'deleted_user', array( __CLASS__, 'after_account_deleted' ), 5, 1 );
		add_action( 'shutdown', array( __CLASS__, 'release_deletion_guards' ), 5 );
	}

	/**
	 * `delete_user`: an account about to be deleted is taken off the students' and mentors' record first. WordPress
	 * fires it while the account and its posts are untouched, then moves the posts to the account "Attribute all
	 * content to" names, or leaves them with an author that no longer exists; taken off before that, every enrollment
	 * the account held is held by its address again and its mentor record by nobody, so none follows another account and
	 * each can be given an account again. Nothing is deleted.
	 *
	 * In either mode a freeze stops deletion of an account holding any enrollment or mentor post; an account holding
	 * none can still be deleted. Otherwise, inside the views' batch, release all authored enrollments and mentor
	 * records, including removed and half-written posts, under their locks before WordPress can move them. The actor is the
	 * account signed in, on the `manager` ground when it holds the program's capability and `system` otherwise.
	 * Either refused stops the deletion before WordPress moves anything, with a sentence and 409: in a bulk deletion the
	 * accounts before this one are deleted, and this one and those after it stay as they were.
	 *
	 * @throws Throwable Any release failure, after letting go of the deletion guard.
	 * @param mixed $user_id  The account being deleted.
	 * @param mixed $reassign The account WordPress gives its posts to, or null: not read, since nothing it would move is
	 *                        the account's by then.
	 * @param mixed $user     The account, as WordPress passes it: not read.
	 * @return void
	 */
	public static function on_account_deleted( $user_id, $reassign = null, $user = null ): void {
		unset( $reassign, $user );

		$user_id = is_numeric( $user_id ) ? (int) $user_id : 0;

		if ( $user_id <= 0 ) {
			return;
		}

		$name  = WPCPM_Enrollments::account_guard_name( $user_id );
		$token = WPCPM_Lock::take( $name, WPCPM_Enrollments::LOCK_TTL );

		if ( '' === $token ) {
			wp_die( wp_kses_post( __( 'The account was not deleted: the site could not take it off the students\' and mentors\' record just now. Try again in a minute.', 'wpcredits-program-manager' ) ), '', array( 'response' => 409 ) );
		}

		try {
			self::$deletion_guards[ $user_id ] = $token;

			if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
				$held = get_posts(
					array(
						'cache_results'    => false,
						'post_type'        => array( WPCPM_Enrollments::POST_TYPE, WPCPM_Mentor_Records::POST_TYPE ),
						'post_status'      => array_values( get_post_stati() ),
						'author'           => $user_id,
						'fields'           => 'ids',
						'numberposts'      => 1,
						'suppress_filters' => true,
					)
				);

				if ( array() !== $held ) {
					self::after_account_deleted( $user_id );
					wp_die( wp_kses_post( __( 'The account was not deleted: it holds an enrollment or a mentor record, and the students\' and mentors\' record is frozen for the move. Try again once the freeze is lifted.', 'wpcredits-program-manager' ) ), '', array( 'response' => 409 ) );
				}

				return;
			}

			$actor  = get_current_user_id();
			$ground = $actor > 0 && user_can( $actor, WPCPM_Roles::CAP_MANAGE ) ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_SYSTEM;
			$work   = static function () use ( $user_id, $actor, $ground ) {
				$mentors = array();
				$posts   = get_posts(
					array(
						'cache_results'    => false,
						'post_type'        => WPCPM_Mentor_Records::POST_TYPE,
						'post_status'      => WPCPM_Mentor_Records::ALL_STATUSES,
						'author'           => $user_id,
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
					)
				);

				foreach ( $posts as $post_id ) {
					$record = WPCPM_Mentor_Records::get( $post_id );

					if ( null !== $record ) {
						$mentors[ $record['key'] ][] = $post_id;
					} else {
						$post              = get_post( $post_id );
						$key               = $post && WPCPM_People_Keys::is_mentor_key( $post->post_title ) ? $post->post_title : (string) $post_id;
						$mentors[ $key ][] = $post_id;
					}
				}

				return WPCPM_Enrollments::release_account( $user_id, $actor, $ground, $mentors );
			};

			$answer = class_exists( 'WPCPM_People_Views' ) ? WPCPM_People_Views::batch( $work ) : $work();

			// After the batch, so the views of what was released are rebuilt first: wp_die() ends the request.
			if ( is_wp_error( $answer ) ) {
				self::after_account_deleted( $user_id );
				wp_die( wp_kses_post( __( 'The account was not deleted: the site could not take it off the students\' and mentors\' record just now. Try again in a minute.', 'wpcredits-program-manager' ) ), '', array( 'response' => 409 ) );
			}
		} catch ( Throwable $error ) {
			self::after_account_deleted( $user_id );
			throw $error;
		}
	}

	/**
	 * Let go only this account's deletion guard after core deletes it, or before a deliberate stop.
	 *
	 * @param int $user_id The account.
	 * @return void
	 */
	public static function after_account_deleted( $user_id ): void {
		if ( isset( self::$deletion_guards[ $user_id ] ) ) {
			WPCPM_Lock::release( WPCPM_Enrollments::account_guard_name( $user_id ), self::$deletion_guards[ $user_id ] );
			unset( self::$deletion_guards[ $user_id ] );
		}
	}

	/**
	 * Release guards left by deletions that stopped before deleted_user could run.
	 *
	 * @return void
	 */
	public static function release_deletion_guards(): void {
		foreach ( array_keys( self::$deletion_guards ) as $user_id ) {
			self::after_account_deleted( $user_id );
		}
	}

	/**
	 * One account key as the views compute it from the record for one account.
	 *
	 * @param mixed  $user_id An account's ID.
	 * @param string $key     `KEY_PROGRAM` or `KEY_MENTOR`.
	 * @return array The value, `array()` when the record gives the account none.
	 */
	private static function account_key( $user_id, $key ): array {
		$keys = WPCPM_People_Views::account_keys_for( $user_id );

		return isset( $keys[ $key ] ) && is_array( $keys[ $key ] ) ? $keys[ $key ] : array();
	}

	/**
	 * A person's live enrollments from the record, the current ones first, then newest first.
	 *
	 * @param mixed $user_id An account's ID.
	 * @return array[]
	 */
	private static function record_enrollments( $user_id ): array {
		$records = array();

		foreach ( WPCPM_Enrollments::by_person( $user_id ) as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && ! $record['removed'] ) {
				$records[] = $record;
			}
		}

		usort(
			$records,
			static function ( $a, $b ) {
				$a_current = WPCPM_Enrollment_States::is_current( (string) $a['state'] );
				$b_current = WPCPM_Enrollment_States::is_current( (string) $b['state'] );

				if ( $a_current !== $b_current ) {
					return $a_current ? -1 : 1;
				}

				$a_start = is_string( $a['start'] ) ? $a['start'] : '';
				$b_start = is_string( $b['start'] ) ? $b['start'] : '';

				// No start date is the oldest, as the views' `newest()` reads it.
				if ( ( '' === $a_start ) !== ( '' === $b_start ) ) {
					return '' === $a_start ? 1 : -1;
				}

				$by_date = strcmp( $b_start, $a_start );

				// One start date: the greater key first, as the views' `newest()` breaks the tie, so the first of a
				// person's closed enrollments listed here is the one `program_row()` follows among them.
				return 0 !== $by_date ? $by_date : strcmp( (string) $b['key'], (string) $a['key'] );
			}
		);

		return array_map( array( __CLASS__, 'held_back' ), $records );
	}

	/**
	 * The live enrollment of a key, by its key or an old Airtable ID, a string trimmed first.
	 *
	 * @param mixed $key A key.
	 * @return array|null As `WPCPM_Enrollments::get()` answers it.
	 */
	private static function record_enrollment( $key ): ?array {
		$post_id = is_string( $key ) ? WPCPM_Enrollments::find_by_key( trim( $key ) ) : 0;
		$record  = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		return null === $record || $record['removed'] ? null : $record;
	}

	/**
	 * The live mentor record of a key, compared exactly.
	 *
	 * @param mixed $key A mentor key.
	 * @return array|null As `WPCPM_Mentor_Records::get()` answers it.
	 */
	private static function record_mentor( $key ): ?array {
		$post_id = WPCPM_Mentor_Records::find_by_key( $key );
		$mentor  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

		return null === $mentor || $mentor['removed'] ? null : $mentor;
	}

	/**
	 * The live mentor record an account holds.
	 *
	 * @param mixed $user_id An account's ID.
	 * @return array|null As `WPCPM_Mentor_Records::get()` answers it.
	 */
	private static function account_mentor( $user_id ): ?array {
		$post_id = WPCPM_Mentor_Records::for_user( $user_id );
		$mentor  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

		return null === $mentor || $mentor['removed'] ? null : $mentor;
	}

	/**
	 * A mentor in the row shape of `WPCPM_Mentor_Records::all()`.
	 *
	 * @param array $mentor A mentor record, or a row of the list view.
	 * @return array `key`, `post_id`, `user_id`, `name`, `email`, `state`, `country`, `since`.
	 */
	private static function mentor_row( array $mentor ): array {
		$text = static function ( $field ) use ( $mentor ) {
			return isset( $mentor[ $field ] ) && is_scalar( $mentor[ $field ] ) ? (string) $mentor[ $field ] : '';
		};

		return array(
			'key'     => $text( 'key' ),
			'post_id' => (int) $mentor['post_id'],
			'user_id' => (int) $mentor['user_id'],
			'name'    => $text( 'name' ),
			'email'   => $text( 'email' ),
			'state'   => $text( 'state' ),
			'country' => $text( 'country' ),
			'since'   => $text( 'since' ),
		);
	}

	/**
	 * The list view's enrollment rows, read once per call.
	 *
	 * @return array[]
	 */
	private static function listed_enrollments(): array {
		$list = WPCPM_People_Views::list_view();

		return isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? array_filter( $list['enrollments'], 'is_array' ) : array();
	}

	/**
	 * An enrollment as a record answer gives it in release 1: `get()`'s fields, keys and order, less four things.
	 *
	 * - `access` is always '': the accessibility needs are held until release 2's exporter and eraser.
	 * - `graduation` loses its `code`: a certificate code never leaves its seal.
	 * - `reason` is '' at every state but Dropped out (item 50): a reason is kept through a Reopen, and shown only
	 *   where it explains the state.
	 * - `source` is `array()`: the fill's stamp (its hash and time) is the fill's own, and its hash could confirm a
	 *   guess at what was filled.
	 *
	 * Every other field is answered as stored, personal ones among them (the answers, free text included, the
	 * registration, the feedback, the tutor's address, the files): release 2's enrollment card needs them, and the
	 * screen that shows a field is the one that fences it. In release 1 only the report of differences calls this.
	 *
	 * @param array $record As `WPCPM_Enrollments::get()` answers it.
	 * @return array
	 */
	private static function held_back( array $record ): array {
		$record['access'] = '';

		if ( is_array( $record['graduation'] ) ) {
			unset( $record['graduation']['code'] );
		}

		if ( WPCPM_Enrollment_States::DROPPED_OUT !== $record['state'] ) {
			$record['reason'] = '';
		}

		$record['source'] = array();

		return $record;
	}

	/**
	 * The track statuses the site runs, as strings (plan section 11, item 9).
	 *
	 * @return string[]
	 */
	private static function track_statuses(): array {
		return array_map( 'strval', array_keys( WPCPM_Tracks::live() ) );
	}
}
