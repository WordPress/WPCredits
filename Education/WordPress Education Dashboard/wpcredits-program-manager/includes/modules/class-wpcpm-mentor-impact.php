<?php
/**
 * The mentor impact figures, counted from the record.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The mentor impact figures, counted from the mentor records and the enrollments of the site's own record: the
 * totals of the public Mentor impact page, the totals the Administrator Dashboard adds to them, and a row per
 * mentor. The rules are section 6 of the design "Mentor impact" (`docs/specs/`), and the reference count beside it
 * is the same rules as code.
 *
 * **Who is counted.** A mentor is a record that is not removed, active or not. A *public* mentor is an active one
 * the public mentor list shows (`WPCPM_People_Views::directory()`): countries, languages, contribution areas and the
 * growth chart count public mentors only, so the page's count is the count of the Mentors page. A student is a
 * person, counted once whatever the number of their enrollments, from an enrollment that is not removed, not spam
 * and not at a test school, from Enrolled on and from its start day; a graduate whatever the day. That is the stats
 * reader's rule (`WPCPM_Program_Stats`, design section 14). The start day is asked of that class
 * (`starts_later()`); the rest is repeated here because that class keeps it private, and
 * `bin/test-mentor-impact.php` and `bin/test-program-figures-feed.php` hold the two together.
 *
 * **What leaves this class.** The public parts (`mentors`, `mentoring`, `growth`, `teams`) and `totals` hold counts,
 * months and the names of contribution areas: no person's name, address, username, key or account, and no country or
 * language by name. A contribution area is public only when `SMALL_AREA` or more public mentors name it. `rows` and
 * `areas` are for people who manage the program.
 *
 * `build()` is pure: it reads what it is handed and nothing else. No write, no email, no request.
 *
 * **The three answers.** Each says `array( 'source' => 'copies' )` while the site runs on Airtable's copies, and
 * reads nothing; and `array( 'source' => 'unavailable' )` when the read, the count or the keeping failed, with
 * nothing kept, so that the next request reads again. `trace()` then leaves one line in the error log, at most one
 * an hour, counted in one `WPCPM_Ceiling` row.
 *
 * - The filter `wpcpm_mentor_impact` (`answer()`) is how the theme asks: `source` `record`, `built` and the public
 *   parts, put together key by key, so that a part `build()` gains later is not made public here.
 * - `totals()` is the Administrator Dashboard's card: `source`, `built`, `mentoring` and `totals`.
 * - `report()` is the Mentor impact view: those, with `rows` and `areas`.
 *
 * The answer and the totals come from one transient, kept an hour, which holds the public parts and the totals and
 * never a row: a row names a person. The report counts afresh each time, and neither reads nor writes the
 * transient. The transient and the ceiling's row are all this class writes. Within one request the kept figures are
 * read or counted at most once, whatever the outcome.
 *
 * The transient's name carries no version: on the day its shape changes a kept value of the old shape is counted
 * again (`is_whole()`), and a renamed transient needs its old name removed on uninstall.
 */
final class WPCPM_Mentor_Impact {

	/** A contribution area fewer public mentors than this name is left off the public page. */
	const SMALL_AREA = 5;

	/** A mentor with more students in the program than this has a long list. */
	const MANY = 5;

	/** A date before this year is a typing slip, and one would stretch the growth chart back to it. */
	const FIRST_YEAR = 2000;

	/**
	 * A moment after this year is no moment either: its month has five digits for the year, and months are compared
	 * as text, so one would sort before this month and stretch the chart ten thousand months.
	 */
	const LAST_YEAR = 9999;

	/** The states of a student in the program now. */
	private const RUNNING = array( 'enrolled', 'paused', 'pending' );

	/** The states of a student who joined the program, whatever came after. */
	private const JOINED = array( 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'failed' );

	/** The states of a student who left without graduating. */
	private const LEFT = array( 'dropped_out', 'failed' );

	/** The filter the public figures are asked through: any value in, the answer out. */
	const FILTER = 'wpcpm_mentor_impact';

	/** The transient the public figures and the totals are kept in. */
	const TRANSIENT = 'wpcpm_mentor_impact';

	/** How long they are kept. */
	const TTL = HOUR_IN_SECONDS;

	/** The parts the public answer holds. */
	private const ANSWERED = array( 'mentors', 'mentoring', 'growth', 'teams' );

	/** The parts that are kept: the public ones and the totals, and never `rows` or `areas`. */
	private const KEPT = array( 'mentors', 'mentoring', 'growth', 'teams', 'totals' );

	/**
	 * What each kept part holds by name, as `build()` makes it; `teams` is a list and has no names. A kept value
	 * that lacks one of these was kept by another version, or by something else under the transient's name
	 * (`is_whole()`).
	 */
	private const FIGURES = array(
		'mentors'   => array( 'active', 'countries', 'languages' ),
		'mentoring' => array( 'mentored', 'now', 'graduates' ),
		'growth'    => array( 'months', 'joined', 'cumulative' ),
		'totals'    => array( 'active', 'active_not_listed', 'inactive', 'with_students', 'without_students', 'over_five', 'largest', 'median', 'with_a_graduate', 'no_active_mentor', 'naming_none', 'naming_inactive', 'naming_no_record', 'not_started', 'of_no_record', 'graduates_of_no_record' ),
	);

	/**
	 * What this request has read or counted on the record: the theme asks once a section, and the dashboard's card
	 * asks too.
	 *
	 * @var array|null
	 */
	private static $answered = null;

	/**
	 * Answer the filter.
	 */
	public static function init(): void {
		add_filter( self::FILTER, array( __CLASS__, 'answer' ) );
	}

	/**
	 * The public figures, or the word that the site does not keep the record, or that it could not be read.
	 *
	 * @param mixed $value What the filter was given; not read, since the answer is always the plugin's.
	 * @return array `array( 'source' => 'copies' )` while the site runs on Airtable's copies;
	 *               `array( 'source' => 'unavailable' )` when the read of the record failed; else `source`
	 *               (`record`), `built`, `mentors`, `mentoring`, `growth` and `teams`, counted at most an hour ago.
	 */
	public static function answer( $value ): array {
		unset( $value );

		return self::part_of( self::kept(), self::ANSWERED );
	}

	/**
	 * The totals for people who manage the program, from the same count the public figures come from.
	 *
	 * @return array `copies` or `unavailable` as `answer()` says them; else `source` (`record`), `built`,
	 *               `mentoring` and `totals`.
	 */
	public static function totals(): array {
		return self::part_of( self::kept(), array( 'mentoring', 'totals' ) );
	}

	/**
	 * The totals with a row per mentor and every contribution area, counted now. It names people, so it is kept
	 * nowhere: no transient is read or written, and the caller draws it for people who manage the program only.
	 *
	 * @return array `copies` or `unavailable` as `answer()` says them; else `source` (`record`), `built`,
	 *               `mentoring`, `totals`, `rows` and `areas`.
	 */
	public static function report(): array {
		if ( ! WPCPM_People::on_site() ) {
			return array( 'source' => 'copies' );
		}

		try {
			return self::part_of( array( 'source' => 'record' ) + self::counted(), array( 'mentoring', 'totals', 'rows', 'areas' ) );
		} catch ( \Throwable $e ) {
			self::trace( $e );

			return array( 'source' => 'unavailable' );
		}
	}

	/**
	 * Forget what this request has read or counted, so that a suite's next call stands for another request.
	 */
	public static function forget(): void {
		self::$answered = null;
	}

	/**
	 * These parts of the figures, with where they came from and when they were counted; an answer that holds no
	 * figures (`copies`, `unavailable`) as it is.
	 *
	 * @param array    $figures `source`, `built` and the parts.
	 * @param string[] $parts   The parts to hand over.
	 */
	private static function part_of( array $figures, array $parts ): array {
		if ( 'record' !== $figures['source'] ) {
			return array( 'source' => $figures['source'] );
		}

		$out = array(
			'source' => 'record',
			'built'  => $figures['built'],
		);
		foreach ( $parts as $part ) {
			$out[ $part ] = $figures[ $part ];
		}

		return $out;
	}

	/**
	 * What is kept, read or counted once a request: `source`, `built` and the kept parts, or the word that there are
	 * none.
	 */
	private static function kept(): array {
		// Before anything remembered or stored: figures of the record are not answered once it is not in charge.
		if ( ! WPCPM_People::on_site() ) {
			return array( 'source' => 'copies' );
		}

		if ( null === self::$answered ) {
			self::$answered = self::kept_or_counted();
		}

		return self::$answered;
	}

	/**
	 * The kept figures: the ones in the transient, or ones counted now and kept; `unavailable`, and nothing kept,
	 * when the count failed. It runs while a public page is drawn, so nothing it meets leaves it.
	 */
	private static function kept_or_counted(): array {
		try {
			$kept = get_transient( self::TRANSIENT );
			if ( self::is_whole( $kept ) ) {
				return self::part_of( $kept, self::KEPT );
			}

			$keep = self::part_of( array( 'source' => 'record' ) + self::counted(), self::KEPT );
			set_transient( self::TRANSIENT, $keep, self::TTL );

			return $keep;
		} catch ( \Throwable $e ) {
			self::trace( $e );

			return array( 'source' => 'unavailable' );
		}
	}

	/**
	 * Whether a kept value is one this version kept: the record's, with a time, every kept part and in each part
	 * every figure it is read for (`FIGURES`; a figure may be null, as the median is with nobody to count). Anything
	 * else, an earlier version's value included, is counted again.
	 *
	 * @param mixed $kept What the transient held.
	 */
	private static function is_whole( $kept ): bool {
		if ( ! is_array( $kept ) || 'record' !== ( $kept['source'] ?? '' ) || ! is_int( $kept['built'] ?? null ) ) {
			return false;
		}

		foreach ( self::KEPT as $part ) {
			if ( ! is_array( $kept[ $part ] ?? null ) ) {
				return false;
			}

			foreach ( self::FIGURES[ $part ] ?? array() as $figure ) {
				if ( ! array_key_exists( $figure, $kept[ $part ] ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * The figures of the site's record as it stands.
	 *
	 * @throws \RuntimeException When records are found and not one of them can be read.
	 */
	private static function counted(): array {
		list( $mentors, $enrollments, $context ) = self::read();

		return self::build( $mentors, $enrollments, $context );
	}

	/**
	 * Leave one line in PHP's error log saying that the figures could not be counted: without it a page that draws
	 * none has nothing to say why. It names the throwable's class, the base name of the file it was thrown in and the
	 * line, and never its message: a message can hold a token, an address or a record. The class and the file's name
	 * are cleaned and cut, so nothing they hold can add a line to the log, and an anonymous class is named for what
	 * it extends. At most one line an hour, by one `WPCPM_Ceiling` row; a line that cannot be written is no reason to
	 * fail the page.
	 *
	 * @param \Throwable $thrown What stopped the count.
	 */
	private static function trace( \Throwable $thrown ): void {
		try {
			$class = get_class( $thrown );
			$at    = strpos( $class, '@anonymous' );
			$class = false === $at ? $class : substr( $class, 0, $at + strlen( '@anonymous' ) );
			$class = substr( (string) preg_replace( '/[^A-Za-z0-9_.@\\\\-]/', '', $class ), 0, 100 );
			$file  = substr( (string) preg_replace( '/[^A-Za-z0-9_.-]/', '', basename( $thrown->getFile() ) ), 0, 100 );

			if ( ! WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'mentor-impact-trace', 'count' ), 1, HOUR_IN_SECONDS ) ) {
				return;
			}

			// This line is the log's, not the page's: it is for the person who reads the site's error log.
			error_log( sprintf( 'WPCredits Program Manager: the mentor impact figures could not be counted (%1$s, %2$s:%3$d).', $class, $file, (int) $thrown->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Saying why the figures were not answered is this line's whole job.
		} catch ( \Throwable $e ) {
			unset( $e ); // The count has failed already; the line is not a reason to fail the page.
		}
	}

	/**
	 * What `build()` takes, read from the site: the live mentor records and the live enrollments, each found in one
	 * query and read with their meta primed, the test schools, and the public mentor list.
	 *
	 * A visitor's request walks the whole record, so of each record only what `build()` reads is held. Of the person
	 * an enrollment belongs to that is a number (`numbered()`): the account and the address stay in this method.
	 *
	 * @return array The mentor records, the enrollments, then the context.
	 * @throws \RuntimeException When records of a kind are found and not one of them can be read.
	 */
	private static function read(): array {
		$mentors = array();
		foreach ( self::records( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::READ_STATUSES, array( 'WPCPM_Mentor_Records', 'get' ) ) as $record ) {
			$mentors[] = array_intersect_key( $record, array_flip( array( 'key', 'state', 'name', 'expertise', 'since', 'post_id', 'user_id' ) ) );
		}

		$enrollments = array();
		$people      = array();
		$held        = array();
		foreach ( self::records( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::READ_STATUSES, array( 'WPCPM_Enrollments', 'get' ) ) as $record ) {
			$enrollments[] = array_intersect_key( $record, array_flip( array( 'state', 'institution', 'mentor', 'start' ) ) );

			// Whose enrollment it is: the account, and the address for one that has none.
			$school   = is_string( $record['institution'] ?? null ) ? trim( $record['institution'] ) : '';
			$people[] = array( self::whole( $record['user_id'] ?? 0 ), self::fold( $record['email'] ?? '' ), 'spam' === ( $record['state'] ?? '' ), $school );
			if ( is_string( $record['institution'] ?? null ) ) {
				$held[ $school ] = true;
			}
		}

		// A test school is one whether or not the index still holds it, as the stats reader finds them.
		$every = WPCPM_Institutions_Index::rows() + $held;
		$tests = array_fill_keys( array_keys( array_diff_key( $every, WPCPM_Test_Institutions::real_keys( $every ) ) ), true );

		$enrollments = self::numbered( $enrollments, $people, $tests );

		$listed = WPCPM_People_Views::directory();

		// Which institution a school is part of, for the schools that are part of one: a mentor's schools are
		// counted by institution.
		$institutions = array();
		foreach ( WPCPM_Institution_Groups::map() as $record => $entry ) {
			if ( $entry['part'] ) {
				$institutions[ (string) $record ] = (string) $entry['key'];
			}
		}

		return array(
			$mentors,
			$enrollments,
			array(
				'now'          => time(),
				'test_schools' => $tests,
				'institutions' => $institutions,
				'aliases'      => self::language_aliases(),
				'public'       => is_array( $listed ) && is_array( $listed['rows'] ?? null ) ? $listed['rows'] : array(),
			),
		);
	}

	/**
	 * Two spellings of one language: a spelling in lower case => the one it is counted under, in lower case too. Whoever
	 * looks a mentor's language up reads it here too, so the two never differ.
	 *
	 * @return array<string, string>
	 */
	public static function language_aliases(): array {
		return self::usable_aliases( apply_filters( 'wpcpm_mentor_impact_language_aliases', array( 'bangla' => 'bengali' ) ) );
	}

	/**
	 * Spellings as they can be used: in any case, whatever a filter gave; an empty one, or one that is no text, left out.
	 *
	 * @param mixed $given A spelling => the one it is counted under.
	 * @return array<string, string>
	 */
	private static function usable_aliases( $given ): array {
		$aliases = array();

		foreach ( is_array( $given ) ? $given : array() as $from => $to ) {
			if ( is_string( $to ) && '' !== self::fold( $to ) && '' !== self::fold( (string) $from ) ) {
				$aliases[ self::fold( (string) $from ) ] = self::fold( $to );
			}
		}

		return $aliases;
	}

	/**
	 * The enrollments, each with a number for the person it belongs to, so that who it is goes no further than the
	 * read. People are told apart as the stats reader tells them apart: by the account; for an enrollment with no
	 * account, by the one account that holds its address among the enrollments that count; otherwise by the address.
	 * An enrollment that names neither, as after an erasure, gets no number and stays a person of its own.
	 *
	 * @param array[] $enrollments What `build()` reads of each enrollment.
	 * @param array[] $people      For each, under the same index: the account (0 for none), the address in lower
	 *                             case, whether it is spam, and its school.
	 * @param array   $tests       The test schools, record ID => true.
	 * @return array[] The enrollments, with `person` where there is somebody to number.
	 */
	private static function numbered( array $enrollments, array $people, array $tests ): array {
		// The account that has an address, among the enrollments that count. Two accounts with one address leave open
		// whose an enrollment without an account is, so it then stays apart, whichever is read first.
		$accounts = array();
		foreach ( $people as list( $account, $email, $is_spam, $school ) ) {
			if ( $account > 0 && '' !== $email && ! $is_spam && ! isset( $tests[ $school ] ) ) {
				$accounts[ $email ] = ( $accounts[ $email ] ?? $account ) === $account ? $account : 0;
			}
		}

		$numbers = array();
		foreach ( $people as $index => list( $account, $email ) ) {
			$account = $account > 0 ? $account : ( $accounts[ $email ] ?? 0 );
			$who     = $account > 0 ? 'account ' . $account : $email;
			if ( '' !== $who ) {
				$numbers[ $who ]                 = $numbers[ $who ] ?? count( $numbers );
				$enrollments[ $index ]['person'] = $numbers[ $who ];
			}
		}

		return $enrollments;
	}

	/**
	 * The live records of one kind that are not removed, found in one query and read with their meta primed.
	 *
	 * @param string   $post_type The kind's post type.
	 * @param string[] $statuses  The statuses of a live record.
	 * @param callable $get       The kind's reader: a post ID in, the record or null out.
	 * @return array[]
	 * @throws \RuntimeException When the query fails, or when posts are found and not one of them can be read.
	 */
	private static function records( string $post_type, array $statuses, callable $get ): array {
		$ids = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => $post_type,
					'post_status'      => $statuses,
					'fields'           => 'ids',
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
					// Asked of the database each time: WordPress would keep a failed query's empty answer and give it
					// again, and the error read below would be another query's.
					'cache_results'    => false,
				)
			)
		);

		// A query that failed answers no post, as a kind with no record does.
		if ( array() === $ids && WPCPM_Program_Stats::query_failed() ) {
			throw new \RuntimeException( 'the records could not be asked for' );
		}

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		$records = array();
		$read    = 0;
		foreach ( $ids as $id ) {
			$record = call_user_func( $get, $id );
			if ( ! is_array( $record ) ) {
				continue;
			}
			++$read;
			if ( empty( $record['removed'] ) ) {
				$records[] = $record;
			}
		}

		// Posts found and none read is a read of their meta that failed, not a program with nobody in it.
		if ( 0 === $read && array() !== $ids ) {
			throw new \RuntimeException( sprintf( '%d records were found and none could be read', count( $ids ) ) );
		}

		return $records;
	}

	/**
	 * Count the figures.
	 *
	 * @param array $mentors     Mentor records in the shape `WPCPM_Mentor_Records::get()` gives.
	 * @param array $enrollments Enrollments in the shape `WPCPM_Enrollments::get()` gives. Each may carry `person`, a
	 *                           whole number that is the same on every enrollment of one person; without it, or with
	 *                           one that is no whole number, an enrollment is a person of its own.
	 * @param array $context     `now` (Unix time); `test_schools` (record ID => true); `institutions` (a school's
	 *                           record ID => the key of the institution it is part of, for the schools that are part
	 *                           of one); `aliases` (a language => the
	 *                           language it is counted as, in any case); `public` (mentor key => the row
	 *                           `WPCPM_People_Views::directory()` gives, with `country` and `languages`). Every key
	 *                           is optional: a missing one, or one of the wrong type, is read as empty (0 for
	 *                           `now`). A record that is no array, a mentor record with no key and an alias that is
	 *                           not text are passed over; a second record with a key already met is too.
	 * @return array `built` (`$context['now']`), the public parts `mentors`, `mentoring`, `growth` and `teams`, then
	 *               `totals`, `rows` and `areas`; the caller says where they came from.
	 */
	public static function build( array $mentors, array $enrollments, array $context ): array {
		$context = self::usable( $context );

		// The clock is UTC, as the stats reader's is.
		$this_month = gmdate( 'Y-m', $context['now'] );

		// A row's five columns are sets until the rows are counted: students by person, schools by institution.
		$rows      = array();
		$listed    = 0;
		$countries = array();
		$languages = array();
		$named     = array();
		$spelled   = array();
		$by_month  = array();

		foreach ( $mentors as $record ) {
			$key = is_array( $record ) ? self::text( $record['key'] ?? '' ) : '';
			if ( '' === $key || ! empty( $record['removed'] ) || isset( $rows[ $key ] ) ) {
				continue;
			}

			$is_active    = WPCPM_Mentor_Records::ACTIVE === ( $record['state'] ?? '' );
			$since        = self::time_of( $record['since'] ?? 0 );
			$rows[ $key ] = array(
				'key'       => $key,
				'post_id'   => self::whole( $record['post_id'] ?? 0 ),
				'user_id'   => self::whole( $record['user_id'] ?? 0 ),
				'name'      => self::text( $record['name'] ?? '' ),
				'state'     => $is_active ? WPCPM_Mentor_Records::ACTIVE : WPCPM_Mentor_Records::INACTIVE,
				'since'     => $since,
				'now'       => array(),
				'to_date'   => array(),
				'graduated' => array(),
				'left'      => array(),
				'schools'   => array(),
			);

			if ( ! $is_active || ! isset( $context['public'][ $key ] ) ) {
				continue;
			}

			++$listed;
			$shown = $context['public'][ $key ];

			foreach ( explode( ',', self::text( $shown['country'] ?? '' ) ) as $country ) {
				$country = self::fold( $country );
				if ( '' !== $country ) {
					$countries[ $country ] = true;
				}
			}

			foreach ( self::items( $shown['languages'] ?? array() ) as $language ) {
				$language = self::fold( $language );
				if ( '' !== $language ) {
					$languages[ $context['aliases'][ $language ] ?? $language ] = true;
				}
			}

			// An area counts once a mentor, whatever its case, and is spelled as it was first met.
			$own = array();
			foreach ( self::items( $record['expertise'] ?? array() ) as $area ) {
				$folded = self::fold( $area );
				if ( '' === $folded || isset( $own[ $folded ] ) ) {
					continue;
				}
				$own[ $folded ]     = true;
				$named[ $folded ]   = ( $named[ $folded ] ?? 0 ) + 1;
				$spelled[ $folded ] = $spelled[ $folded ] ?? trim( $area );
			}

			// Growth: by the month of joining. A mentor with no date, or a month that has not come, is in no month.
			$month = $since > 0 ? gmdate( 'Y-m', $since ) : '';
			if ( '' !== $month && $month <= $this_month ) {
				$by_month[ $month ] = ( $by_month[ $month ] ?? 0 ) + 1;
			}
		}

		// A student is a person, so each figure is a set of people: one with two enrollments is in it once.
		$in_program             = array();
		$mentored               = array();
		$now                    = array();
		$graduates              = array();
		$to_date                = array();
		$with_inactive          = array();
		$with_no_record         = array();
		$of_no_record           = array();
		$graduates_of_no_record = array();

		foreach ( $enrollments as $index => $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}

			// Who counts is the stats reader's rule, read as that class reads it.
			$state  = isset( $record['state'] ) && is_string( $record['state'] ) ? trim( $record['state'] ) : '';
			$school = isset( $record['institution'] ) && is_string( $record['institution'] ) ? trim( $record['institution'] ) : '';
			if ( ! empty( $record['removed'] ) || 'spam' === $state || isset( $context['test_schools'][ $school ] ) ) {
				continue;
			}

			$person      = isset( $record['person'] ) && is_int( $record['person'] ) ? 'p' . $record['person'] : 'r' . $index;
			$is_joined   = in_array( $state, self::JOINED, true );
			$is_graduate = 'graduated' === $state;

			// From the start day, and a graduate whatever the day. What is no date is no day to wait for.
			$counts       = $is_joined && ( $is_graduate || ! WPCPM_Program_Stats::starts_later( $record['start'] ?? '', $context['now'] ) );
			$is_under_way = $counts && in_array( $state, self::RUNNING, true );
			$mentor       = self::text( $record['mentor'] ?? '' );

			if ( $is_under_way ) {
				$in_program[ $person ] = true;
			}

			if ( '' === $mentor || ! $is_joined ) {
				continue;
			}

			// Mentored to date, and graduates who had a mentor, count whoever the mentor was. To date counts a student
			// whatever the start, so one still to start is in it and in no other figure.
			$to_date[ $person ] = true;
			if ( $counts ) {
				$mentored[ $person ] = true;
			}
			if ( $is_graduate ) {
				$graduates[ $person ] = true;
			}

			if ( ! isset( $rows[ $mentor ] ) ) {
				$of_no_record[ $person ] = true;
				if ( $is_under_way ) {
					$with_no_record[ $person ] = true;
				}
				if ( $is_graduate ) {
					$graduates_of_no_record[ $person ] = true;
				}
				continue;
			}

			if ( $is_under_way ) {
				// With a mentor now: only when the mentor named is an active record.
				if ( WPCPM_Mentor_Records::ACTIVE === $rows[ $mentor ]['state'] ) {
					$now[ $person ] = true;
				} else {
					$with_inactive[ $person ] = true;
				}
				$rows[ $mentor ]['now'][ $person ] = true;
			}

			$rows[ $mentor ]['to_date'][ $person ] = true;
			if ( $is_graduate ) {
				$rows[ $mentor ]['graduated'][ $person ] = true;
			}
			if ( in_array( $state, self::LEFT, true ) ) {
				$rows[ $mentor ]['left'][ $person ] = true;
			}
			if ( '' !== $school ) {
				// A department is its institution: two departments of one are one school.
				$rows[ $mentor ]['schools'][ $context['institutions'][ $school ] ?? $school ] = true;
			}
		}

		// A student in the program with no active mentor is of one kind, by the enrollments under way: one that names
		// an inactive mentor first, then one that names a mentor with no record, and the rest name none.
		$no_active_mentor = count( $in_program ) - count( $now );
		$naming_inactive  = count( array_diff_key( $with_inactive, $now ) );
		$naming_no_record = count( array_diff_key( $with_no_record, $now, $with_inactive ) );

		$active          = 0;
		$inactive        = 0;
		$with_students   = 0;
		$over_five       = 0;
		$largest         = 0;
		$with_a_graduate = 0;
		$lists           = array();

		foreach ( $rows as $key => $row ) {
			foreach ( array( 'now', 'to_date', 'graduated', 'left', 'schools' ) as $column ) {
				$row[ $column ] = count( $row[ $column ] );
			}
			$rows[ $key ]     = $row;
			$with_a_graduate += (int) ( $row['graduated'] > 0 );

			if ( WPCPM_Mentor_Records::ACTIVE !== $row['state'] ) {
				++$inactive;
				continue;
			}

			++$active;
			$largest    = max( $largest, $row['now'] );
			$over_five += (int) ( $row['now'] > self::MANY );
			if ( $row['now'] > 0 ) {
				++$with_students;
				$lists[] = $row['now'];
			}
		}

		$areas = self::areas( $named, $spelled );
		$teams = array();
		foreach ( $areas as $area ) {
			if ( $area['public'] ) {
				$teams[] = array(
					'name'    => $area['name'],
					'mentors' => $area['mentors'],
				);
			}
		}

		return array(
			'built'     => $context['now'],
			'mentors'   => array(
				'active'    => $listed,
				'countries' => count( $countries ),
				'languages' => count( $languages ),
			),
			'mentoring' => array(
				'mentored'  => count( $mentored ),
				'now'       => count( $now ),
				'graduates' => count( $graduates ),
			),
			'growth'    => self::growth( $by_month, $this_month ),
			'teams'     => $teams,
			'totals'    => array(
				'active'                 => $active,
				'active_not_listed'      => $active - $listed,
				'inactive'               => $inactive,
				'with_students'          => $with_students,
				'without_students'       => $active - $with_students,
				'over_five'              => $over_five,
				'largest'                => $largest,
				'median'                 => self::median( $lists ),
				'with_a_graduate'        => $with_a_graduate,
				'no_active_mentor'       => $no_active_mentor,
				'naming_none'            => $no_active_mentor - $naming_inactive - $naming_no_record,
				'naming_inactive'        => $naming_inactive,
				'naming_no_record'       => $naming_no_record,
				'not_started'            => count( $to_date ) - count( $mentored ),
				'of_no_record'           => count( $of_no_record ),
				'graduates_of_no_record' => count( $graduates_of_no_record ),
			),
			'rows'      => self::sorted( $rows ),
			'areas'     => $areas,
		);
	}

	/**
	 * The context with every key present and of the type `build()` reads.
	 *
	 * @param array $context What `build()` was handed.
	 */
	private static function usable( array $context ): array {
		$aliases = self::usable_aliases( $context['aliases'] ?? null );

		$public = array();
		foreach ( is_array( $context['public'] ?? null ) ? $context['public'] : array() as $key => $row ) {
			$public[ trim( (string) $key ) ] = is_array( $row ) ? $row : array();
		}

		$institutions = array();
		foreach ( is_array( $context['institutions'] ?? null ) ? $context['institutions'] : array() as $record => $key ) {
			if ( is_string( $key ) && '' !== trim( $key ) ) {
				$institutions[ trim( (string) $record ) ] = trim( $key );
			}
		}

		return array(
			'now'          => is_int( $context['now'] ?? null ) ? $context['now'] : 0,
			'test_schools' => is_array( $context['test_schools'] ?? null ) ? $context['test_schools'] : array(),
			'institutions' => $institutions,
			'aliases'      => $aliases,
			'public'       => $public,
		);
	}

	/**
	 * A value of a record as trimmed text, or '' for what cannot be read as text.
	 *
	 * @param mixed $value The value.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * A value as names are compared: as text, trimmed, in lower case.
	 *
	 * @param mixed $value A name.
	 */
	private static function fold( $value ): string {
		return strtolower( self::text( $value ) );
	}

	/**
	 * A record's ID as a whole number, or 0 for what is not one.
	 *
	 * @param mixed $value The ID.
	 */
	private static function whole( $value ): int {
		return is_numeric( $value ) ? (int) $value : 0;
	}

	/**
	 * A field that holds several values, as a list: an array as it is, a text split at its commas.
	 *
	 * @param mixed $value The field.
	 * @return array The values that can be read as text, not trimmed.
	 */
	private static function items( $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		return is_array( $value ) ? array_values( array_filter( $value, 'is_scalar' ) ) : array();
	}

	/**
	 * When a mentor joined, as a Unix time, or 0 for what is no moment from `FIRST_YEAR` to the end of `LAST_YEAR`. A
	 * record holds it as a Unix time, which comes back from the database as digits; a date is read too.
	 *
	 * @param mixed $value The record's `since`.
	 */
	private static function time_of( $value ): int {
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			$time = (int) $value;
			return $time >= gmmktime( 0, 0, 0, 1, 1, self::FIRST_YEAR ) && $time <= gmmktime( 23, 59, 59, 12, 31, self::LAST_YEAR ) ? $time : 0;
		}

		$value = is_string( $value ) ? trim( $value ) : '';
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $value, $m ) || (int) $m[1] < self::FIRST_YEAR || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return 0;
		}
		return (int) gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * The middle of the lists' lengths, to one decimal, or null with no list: the mean of the two middle ones when
	 * their number is even.
	 *
	 * @param int[] $lists How many students in the program each mentor who has any has.
	 */
	private static function median( array $lists ): ?float {
		$count = count( $lists );
		if ( 0 === $count ) {
			return null;
		}

		sort( $lists );
		return round( ( $lists[ (int) floor( ( $count - 1 ) / 2 ) ] + $lists[ (int) ceil( ( $count - 1 ) / 2 ) ] ) / 2, 1 );
	}

	/**
	 * Every month from the first a public mentor joined in to this one, none skipped.
	 *
	 * @param array  $by_month   Month => public mentors who joined in it.
	 * @param string $this_month `YYYY-MM`.
	 * @return array `months`, `joined` and `cumulative`, lists of one length.
	 */
	private static function growth( array $by_month, string $this_month ): array {
		$growth = array(
			'months'     => array(),
			'joined'     => array(),
			'cumulative' => array(),
		);
		if ( ! $by_month ) {
			return $growth;
		}

		$sum   = 0;
		$month = min( array_keys( $by_month ) );
		while ( $month <= $this_month ) {
			$joined                 = $by_month[ $month ] ?? 0;
			$sum                   += $joined;
			$growth['months'][]     = $month;
			$growth['joined'][]     = $joined;
			$growth['cumulative'][] = $sum;

			$year  = (int) substr( $month, 0, 4 );
			$next  = (int) substr( $month, 5, 2 ) + 1;
			$month = $next > 12 ? sprintf( '%04d-01', $year + 1 ) : sprintf( '%04d-%02d', $year, $next );
		}

		return $growth;
	}

	/**
	 * Every contribution area a public mentor names: the most named first, then A to Z.
	 *
	 * @param array $named   Folded name => public mentors who name it.
	 * @param array $spelled Folded name => the name as it was first met.
	 * @return array[] Each `name`, `mentors` and `public`, true from `SMALL_AREA` mentors on.
	 */
	private static function areas( array $named, array $spelled ): array {
		$areas = array();
		foreach ( $named as $folded => $mentors ) {
			$areas[] = array(
				'name'    => $spelled[ $folded ],
				'mentors' => $mentors,
				'public'  => $mentors >= self::SMALL_AREA,
			);
		}

		usort(
			$areas,
			static function ( $a, $b ) {
				return $b['mentors'] <=> $a['mentors'] ? $b['mentors'] <=> $a['mentors'] : strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $areas;
	}

	/**
	 * The rows as a list: the most students in the program first, then by name without regard to case or accents,
	 * then by key.
	 *
	 * @param array $rows Mentor key => row.
	 * @return array[]
	 */
	private static function sorted( array $rows ): array {
		$names = array();
		foreach ( $rows as $key => $row ) {
			$names[ $key ] = function_exists( 'remove_accents' ) ? (string) remove_accents( $row['name'] ) : $row['name'];
		}

		$rows = array_values( $rows );
		usort(
			$rows,
			static function ( $a, $b ) use ( $names ) {
				if ( $a['now'] !== $b['now'] ) {
					return $b['now'] <=> $a['now'];
				}
				$by_name = strcasecmp( $names[ $a['key'] ], $names[ $b['key'] ] );
				return 0 !== $by_name ? $by_name : strcmp( $a['key'], $b['key'] );
			}
		);

		return $rows;
	}
}
