<?php
/**
 * The figures of the program's public stats page, counted from the record.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The stats page's figures, counted from the enrollments of the site's own record: the scale cards, the growth
 * chart, the partner map, the field of study donut, what students produce and the outcomes. The rules are section 6
 * of the design "The stats page on the site's own record" (`docs/specs/`), and the reference count beside it is the
 * same rules as code, but for the rating: the reference count takes any number, and this class one from 1 to 5,
 * since the card reads "of 5".
 *
 * **Who is counted:** an enrollment that is not removed, not spam and not at a test school. The class holds this rule
 * itself, since the program figures feed's `counted()` is private.
 *
 * **Students are people.** A person with two enrollments, a second track or a second try, is one student in every
 * figure that says students or graduates. A student has joined once the start date has come, and is in the program
 * when one that has joined is still running; those who start later are in neither. The joined card, the ring of the
 * fields of study and the chart are the same people, except that a student with no start date is in no month.
 *
 * **The answer** holds counts and public names only: no person's name, address, username or key, no free text and no
 * link a student typed. A field of study is named only when `SMALL_GROUP` or more students are in its group.
 *
 * The map's coordinates come from a list shipped with the plugin (`includes/data/city-coords.json`, one entry per
 * city, filterable through `wpcpm_program_stats_city_coords`). A city the list does not know is left off the map and
 * named in the answer; nothing is looked up from an outside service. Two school records that are one school are
 * joined by name through the filter `wpcpm_program_stats_school_aliases`.
 *
 * `build()` is pure: it reads what it is handed and nothing else. No write, no email, no request. `coords()` reads
 * the shipped list, for the caller to hand over. `partner_schools()` reads the schools the map draws, for the partner
 * places feed (`WPCPM_Partner_Places_Feed`), which lists them one by one.
 *
 * **The filter** `wpcpm_program_stats` (`answer()`) is how another part of the site asks, and it gives one of three
 * answers. While the site runs on Airtable's copies, `array( 'source' => 'copies' )`, and nothing is read. On the
 * record, `source` `record` and the figures: the live enrollments and the schools are read, and what `build()` counts
 * is kept in one transient for an hour. When the read, the count or the keeping fails, `array( 'source' =>
 * 'unavailable' )`, and nothing is kept, so that the next request reads again; `trace()` then leaves one line in the
 * error log, at most one an hour, counted in one `WPCPM_Ceiling` row. The transient and that row are all this class
 * writes. Within one request the count is made at most once, whatever its outcome.
 *
 * The transient's name carries the version of the answer's shape. The first one, `wpcpm_program_stats`, ends by
 * itself an hour after it was kept.
 */
final class WPCPM_Program_Stats {

	/** The filter the figures are asked through: any value in, the answer out. */
	const FILTER = 'wpcpm_program_stats';

	/** The transient the figures are kept in. */
	const TRANSIENT = 'wpcpm_program_stats_2';

	/** How long they are kept. */
	const TTL = HOUR_IN_SECONDS;

	/** A field of study with fewer students than this is counted as Unspecified. */
	const SMALL_GROUP = 5;

	/** A date before this year is a typing slip, and one would stretch the growth chart back to it. */
	const FIRST_YEAR = 2000;

	/** The states of a student in the program. */
	private const RUNNING = array( 'enrolled', 'paused', 'pending' );

	/** The states of an enrollment that joined. */
	private const JOINED = array( 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'failed' );

	/** The group of the students with no field of study, or with one too small to show. */
	private const UNSPECIFIED = 'Unspecified';

	/** A group of the fields of study before anybody is counted in it. A graduate on a new track is in both parts. */
	private const NO_STUDENTS = array(
		'students'   => 0,
		'in_program' => 0,
		'graduated'  => 0,
	);

	/** The field of study's question on the registration. */
	private const FIELD_OF_STUDY = 'Your field of study';

	/**
	 * The report answers read. The team and the website are among `WPCPM_People_Fill::COLUMNS`, as is the feedback
	 * question below; the first contribution is a question of the report form, not held there but in the track seeds
	 * (`includes/tracks/seeds/`).
	 */
	private const COLUMN_TEAM  = 'Main Contribution Team';
	private const COLUMN_FIRST = 'Post Reflection: Your First Contribution';
	private const COLUMN_SITE  = 'Personal Website URL';

	/** Hosts whose pages are a profile or a shared document, not a website a student made. */
	private const NOT_A_SITE = array( 'profiles.wordpress.org', 'linkedin.com', 'github.com', 'facebook.com', 'instagram.com', 'x.com', 'twitter.com', 'docs.google.com', 'drive.google.com' );

	/** Feedback form 3's question on how much the contributions mattered. */
	private const QUESTION_IMPACT = 'F3 - How impactful do you feel your contributions were?';

	/**
	 * What this request has answered on the record: the theme asks once a section.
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
	 * The figures, or the word that the site does not keep the record, or that it could not be read.
	 *
	 * @param mixed $value What the filter was given; not read, since the answer is always the plugin's.
	 * @return array `array( 'source' => 'copies' )` while the site runs on Airtable's copies;
	 *               `array( 'source' => 'unavailable' )` when the read of the record failed; else `source`
	 *               (`record`), then what `build()` gives, counted at most an hour ago.
	 */
	public static function answer( $value ): array {
		unset( $value );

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
	 * The record's answer: the one kept, or one counted now and kept; `unavailable`, and nothing kept, when the
	 * count failed. It runs while a public page is drawn, so nothing it meets leaves it.
	 */
	private static function kept_or_counted(): array {
		try {
			$kept = get_transient( self::TRANSIENT );
			if ( is_array( $kept ) && 'record' === ( $kept['source'] ?? '' ) ) {
				return $kept;
			}

			list( $records, $context ) = self::read();

			$answer = array( 'source' => 'record' ) + self::build( $records, $context );
			set_transient( self::TRANSIENT, $answer, self::TTL );

			return $answer;
		} catch ( \Throwable $e ) {
			self::trace( $e );

			return array( 'source' => 'unavailable' );
		}
	}

	/**
	 * Leave one line in PHP's error log saying that the figures could not be counted: without it a page that draws
	 * none has nothing to say why. It names the throwable's class, the base name of the file it was thrown in and the
	 * line, and never its message: a message can hold a token, an address or a record. The class and the file's name
	 * are cleaned and cut, so nothing they hold can add a line to the log, and an anonymous class is named for what
	 * it extends, its own name holding a path.
	 *
	 * At most one line an hour, counted under its own `WPCPM_Ceiling` key, since a fault that stays is met on every
	 * request. Nothing that goes wrong here leaves it: a count that cannot be claimed writes no line.
	 *
	 * @param \Throwable $thrown What the count met.
	 */
	private static function trace( \Throwable $thrown ): void {
		try {
			$class = get_class( $thrown );
			$at    = strpos( $class, '@anonymous' );
			$class = false === $at ? $class : substr( $class, 0, $at + strlen( '@anonymous' ) );
			$class = substr( (string) preg_replace( '/[^A-Za-z0-9_.@\\\\-]/', '', $class ), 0, 100 );
			$file  = substr( (string) preg_replace( '/[^A-Za-z0-9_.-]/', '', basename( $thrown->getFile() ) ), 0, 100 );

			if ( ! WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'program-stats-trace', 'count' ), 1, HOUR_IN_SECONDS ) ) {
				return;
			}

			// This line is the log's, not the page's: it is for the person who reads the site's error log.
			error_log( sprintf( 'WPCredits Program Manager: the program figures could not be counted (%1$s, %2$s:%3$d).', $class, $file, (int) $thrown->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Saying why the figures were not answered is this line's whole job.
		} catch ( \Throwable $e ) {
			unset( $e ); // The count has failed already; the line is not a reason to fail the page.
		}
	}

	/**
	 * Count the figures.
	 *
	 * @param array $records Enrollments in the shape `WPCPM_Enrollments::get()` gives. `person`, when there is one, is
	 *                       the same number on every enrollment of one person; without it an enrollment is a person
	 *                       of its own. In the order they were made: of two that say the same day, the later counts.
	 * @param array $context `now` (Unix time); `schools` (record ID => row with `name`, `stage`, `country_name`,
	 *                       `city` and `part_of`, what the school is part of); `test_schools` (record ID => true); `published` (what
	 *                       `WPCPM_Outcome_Figures::published()` gave, or an empty array); `coords` (city key =>
	 *                       `city`, `lat`, `lng`); `aliases` (school name => school name, in any case). Every key is
	 *                       optional: a missing one, or one of the wrong type, is read as empty (0 for `now`, and no
	 *                       map without `coords`). A record that is no array, a school row that is no array or whose
	 *                       stage is not text, and an alias that is not text are passed over.
	 * @return array The figures, `built` being `$context['now']`; the caller says where they came from.
	 */
	public static function build( array $records, array $context ): array {
		$context = self::usable( $context );

		// The clock is UTC, as the tracker's is.
		$this_month   = gmdate( 'Y-m', $context['now'] );
		$this_quarter = self::quarter_of( $this_month );

		$students        = array();
		$contributors    = array();
		$sites           = array();
		$teams           = array();
		$impact          = array();
		$school_quarters = array();

		foreach ( $records as $index => $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}

			$state  = isset( $record['state'] ) && is_string( $record['state'] ) ? trim( $record['state'] ) : '';
			$school = isset( $record['institution'] ) && is_string( $record['institution'] ) ? trim( $record['institution'] ) : '';
			if ( ! empty( $record['removed'] ) || 'spam' === $state || isset( $context['test_schools'][ $school ] ) ) {
				continue;
			}

			$is_running  = in_array( $state, self::RUNNING, true );
			$is_graduate = 'graduated' === $state;
			$answers     = self::part( $record['answers'] ?? null );
			$start_month = self::month_of( $record['start'] ?? '' );
			$person      = isset( $record['person'] ) && is_int( $record['person'] ) ? 'p' . $record['person'] : 'r' . $index;

			// Joined: the state says so and the start date has come. With no date to go by, the state alone says it,
			// and a graduate has joined whatever the date says.
			$start     = '' === $start_month ? '' : substr( trim( $record['start'] ), 0, 10 );
			$has_begun = ! self::starts_later( $start, $context['now'] );
			$is_joined = in_array( $state, self::JOINED, true );

			if ( $is_joined && ( $has_begun || $is_graduate ) ) {
				if ( ! isset( $students[ $person ] ) ) {
					$students[ $person ] = array(
						'joined'      => '',
						'running'     => false,
						'graduate'    => false,
						'graduated'   => '',
						'field'       => '',
						'field_start' => '',
					);
				}
				$student = $students[ $person ];

				// The month a person first joined. A start that has not come is no month yet.
				if ( '' !== $start && $has_begun && ( '' === $student['joined'] || $start_month < $student['joined'] ) ) {
					$student['joined'] = $start_month;
				}
				$student['running'] = $student['running'] || $is_running;

				if ( $is_graduate ) {
					// The month of the graduation date, or of the end date when there is none; the first one of a person.
					$month = self::month_of( self::part( $record['graduation'] ?? null )['date'] ?? '' );
					if ( '' === $month ) {
						$month = self::month_of( $record['end'] ?? '' );
					}
					$student['graduate'] = true;
					if ( '' !== $month && $month <= $this_month && ( '' === $student['graduated'] || $month < $student['graduated'] ) ) {
						$student['graduated'] = $month;
					}
				}

				// The latest field of study the person gave; of two from one day, the enrollment made later.
				$field = self::text( self::part( $record['registration'] ?? null )[ self::FIELD_OF_STUDY ] ?? '' );
				if ( '' !== $field && ( '' === $student['field'] || $start >= $student['field_start'] ) ) {
					$student['field']       = $field;
					$student['field_start'] = $start;
				}
				$students[ $person ] = $student;
			}

			// Teams: students in the program and graduates. The record holds the teams as one comma-joined string.
			if ( ( $is_running && $has_begun ) || $is_graduate ) {
				$names = $answers[ self::COLUMN_TEAM ] ?? '';
				$names = is_array( $names ) ? $names : explode( ',', self::text( $names ) );
				foreach ( $names as $name ) {
					$name = self::text( $name );
					if ( '' !== $name ) {
						$teams[ $name ] = true;
					}
				}
			}

			// What students produce: any state. A site is counted by its address, so one two people share is one.
			if ( self::in_words( $answers[ self::COLUMN_FIRST ] ?? '' ) ) {
				$contributors[ $person ] = true;
			}
			$site = isset( $record['site'] ) && is_string( $record['site'] ) ? $record['site'] : self::site_of( $answers[ self::COLUMN_SITE ] ?? '' );
			if ( '' !== $site ) {
				$sites[ $site ] = true;
			}

			// Impact: every counted enrollment that answered with a rating, a number from 1 to 5.
			$rating = self::rating( $record );
			if ( is_numeric( $rating ) && $rating >= 1 && $rating <= 5 ) {
				$impact[] = (float) $rating;
			}

			// Repeat schools: the quarters in which a school's joined students started.
			if ( $is_joined && $has_begun && '' !== $school && '' !== $start_month ) {
				$school_quarters[ self::school_name( $school, $context ) ][ self::quarter_of( $start_month ) ] = true;
			}
		}

		$in_program      = 0;
		$graduates       = 0;
		$joined_by_month = array();
		$grad_by_month   = array();
		$fields          = array();
		foreach ( $students as $student ) {
			if ( '' !== $student['joined'] ) {
				$joined_by_month[ $student['joined'] ] = ( $joined_by_month[ $student['joined'] ] ?? 0 ) + 1;
			}
			if ( '' !== $student['graduated'] ) {
				$grad_by_month[ $student['graduated'] ] = ( $grad_by_month[ $student['graduated'] ] ?? 0 ) + 1;
			}

			$field = '' === $student['field'] ? self::UNSPECIFIED : $student['field'];
			if ( ! isset( $fields[ $field ] ) ) {
				$fields[ $field ] = self::NO_STUDENTS;
			}
			++$fields[ $field ]['students'];
			if ( $student['running'] ) {
				++$in_program;
				++$fields[ $field ]['in_program'];
			}
			if ( $student['graduate'] ) {
				++$graduates;
				++$fields[ $field ]['graduated'];
			}
		}

		$growth = self::growth( $joined_by_month, $grad_by_month, $this_month );

		$eligible = 0;
		$repeat   = 0;
		foreach ( $school_quarters as $quarters ) {
			if ( min( array_keys( $quarters ) ) < $this_quarter ) {
				++$eligible;
				if ( count( $quarters ) >= 2 ) {
					++$repeat;
				}
			}
		}

		return array(
			'built'          => $context['now'],
			'scale'          => array(
				'in_program' => $in_program,
				'joined'     => count( $students ),
				'countries'  => self::countries( $context ),
			),
			'growth'         => $growth,
			'map'            => self::map( $context ),
			'field_of_study' => self::field_of_study( $fields ),
			'produce'        => array(
				'first_contributions' => count( $contributors ),
				'sites'               => count( $sites ),
				'teams'               => count( $teams ),
			),
			'outcomes'       => array(
				'graduates'     => $graduates,
				'graduated_pct' => self::share( $context, 'graduation' ),
				'impact'        => $impact ? round( array_sum( $impact ) / count( $impact ), 1 ) : null,
				'recommend_pct' => self::share( $context, 'recommend' ),
				'keep_pct'      => self::share( $context, 'keep' ),
				'repeat_pct'    => $eligible ? (int) round( 100 * $repeat / $eligible ) : null,
				'repeat_total'  => $eligible,
			),
		);
	}

	/**
	 * The key a city is found under: lower case, no accents, nothing after a comma ("Chicago, IL"), then the
	 * country. "KOLHAPUR" and "Kolhapur" are one city.
	 *
	 * @param mixed $city    City as the record spells it.
	 * @param mixed $country Country name.
	 * @return string '' when either part is missing.
	 */
	public static function city_key( $city, $country ): string {
		$city    = is_string( $city ) ? trim( strtok( $city . ',', ',' ) ) : '';
		$country = is_string( $country ) ? trim( $country ) : '';
		if ( '' === $city || '' === $country ) {
			return '';
		}
		$fold = static function ( $text ) {
			if ( function_exists( 'remove_accents' ) ) {
				$text = remove_accents( $text );
			}
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		};
		return $fold( $city ) . '|' . $fold( $country );
	}

	/**
	 * The shipped coordinates, by `city_key()`. Overridable via the `wpcpm_program_stats_city_coords` filter.
	 *
	 * @return array City key => `city`, `lat`, `lng`.
	 */
	public static function coords(): array {
		$coords = array();
		$file   = WPCPM_PLUGIN_DIR . 'includes/data/city-coords.json';
		if ( is_readable( $file ) ) {
			$decoded = json_decode( file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $decoded ) ) {
				$coords = $decoded;
			}
		}
		$coords = apply_filters( 'wpcpm_program_stats_city_coords', $coords );
		return is_array( $coords ) ? $coords : array();
	}

	/**
	 * The schools the partner map draws, read from the site: the index's rows that are confirmed and not tests. The
	 * partner places feed lists these, so the map and the feed follow the one rule, which stays in this class.
	 *
	 * @return array Record ID => row, as `WPCPM_Institutions_Index::rows()` holds it.
	 */
	public static function partner_schools(): array {
		$schools = WPCPM_Institutions_Index::rows();

		return self::confirmed_schools(
			self::usable(
				array(
					'schools'      => $schools,
					'test_schools' => self::test_schools( $schools ),
				)
			)
		);
	}

	/**
	 * Which of some schools are tests, by the rule every count of the site follows (`WPCPM_Test_Institutions`).
	 *
	 * @param array $by_record Anything keyed by a school's record ID.
	 * @return array Record ID => true.
	 */
	private static function test_schools( array $by_record ): array {
		return array_fill_keys( array_keys( array_diff_key( $by_record, WPCPM_Test_Institutions::real_keys( $by_record ) ) ), true );
	}

	/**
	 * Whether the query that has just answered no post failed, so that a failed query is not read as no record.
	 *
	 * The database tells in three ways. It left an error: its text goes no further, since it can hold the query. It
	 * is not ready, and answered nothing at all. Or its connection is lost and cannot be made again, which leaves no
	 * error once a page is being drawn: the connection is asked after, without leave to stop the page.
	 *
	 * Called only when no post came back, so a site with records pays nothing for it.
	 *
	 * @return bool
	 */
	public static function query_failed(): bool {
		global $wpdb;

		if ( ! is_object( $wpdb ) ) {
			return false;
		}

		if ( '' !== (string) ( $wpdb->last_error ?? '' ) || ( isset( $wpdb->ready ) && ! $wpdb->ready ) ) {
			return true;
		}

		return method_exists( $wpdb, 'check_connection' ) && ! $wpdb->check_connection( false );
	}

	/**
	 * What `build()` takes, read from the site: the live enrollments, found in one query and read with their meta
	 * primed, and what is known of their schools.
	 *
	 * A visitor's request walks the whole record, so of each enrollment only what `build()` reads is held.
	 *
	 * @return array The records, then the context.
	 * @throws \RuntimeException When the query fails, or when enrollments are found and not one of them can be read.
	 */
	private static function read(): array {
		$ids = array_map(
			'intval',
			(array) get_posts(
				array(
					'post_type'        => WPCPM_Enrollments::POST_TYPE,
					'post_status'      => WPCPM_Enrollments::READ_STATUSES,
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

		// A query that failed answers no post, as a program with nobody in it does.
		if ( array() === $ids && self::query_failed() ) {
			throw new \RuntimeException( 'the enrollments could not be asked for' );
		}

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		$records  = array();
		$people   = array();
		$accounts = array();
		$held     = array();
		$read     = 0;
		foreach ( $ids as $id ) {
			$record = WPCPM_Enrollments::get( $id );
			if ( null === $record ) {
				continue;
			}
			++$read;
			if ( $record['removed'] ) {
				continue;
			}
			$records[] = self::needed( $record );

			// Whose enrollment it is: the account, and the address for one that has none.
			$account  = isset( $record['user_id'] ) && is_numeric( $record['user_id'] ) ? (int) $record['user_id'] : 0;
			$email    = strtolower( self::text( $record['email'] ?? '' ) );
			$school   = is_string( $record['institution'] ) ? trim( $record['institution'] ) : '';
			$people[] = array( $account, $email, 'spam' === $record['state'], $school );
			if ( is_string( $record['institution'] ) ) {
				$held[ $school ] = true;
			}
		}

		// Posts found and none read is a read of their meta that failed, not a program with nobody in it.
		if ( 0 === $read && array() !== $ids ) {
			throw new \RuntimeException( sprintf( '%d enrollments were found and none could be read', count( $ids ) ) );
		}

		// A test school is one whether or not an enrollment holds it: the countries and the map count schools.
		$schools = WPCPM_Institutions_Index::rows();
		$tests   = self::test_schools( $schools + $held );

		// The account that has an address, among the enrollments that count. Two accounts with one address leave open
		// whose an enrollment without an account is, so it then stays apart, whichever is read first.
		foreach ( $people as list( $account, $email, $is_spam, $school ) ) {
			if ( $account > 0 && '' !== $email && ! $is_spam && ! isset( $tests[ $school ] ) ) {
				$accounts[ $email ] = ( $accounts[ $email ] ?? $account ) === $account ? $account : 0;
			}
		}

		// One number a person, so that who it is goes no further than this method. An enrollment that names neither an
		// account nor an address, as after an erasure, stays a person of its own.
		$numbers = array();
		foreach ( $people as $index => list( $account, $email ) ) {
			$account = $account > 0 ? $account : ( $accounts[ $email ] ?? 0 );
			$who     = $account > 0 ? 'account ' . $account : $email;
			if ( '' !== $who ) {
				$numbers[ $who ]             = $numbers[ $who ] ?? count( $numbers );
				$records[ $index ]['person'] = $numbers[ $who ];
			}
		}

		return array(
			$records,
			array(
				'now'          => time(),
				'schools'      => $schools,
				'test_schools' => $tests,
				'published'    => method_exists( 'WPCPM_Outcome_Figures', 'published' ) ? WPCPM_Outcome_Figures::published() : array(),
				'coords'       => self::coords(),
				// Two school records that are one school, by their names.
				'aliases'      => apply_filters( 'wpcpm_program_stats_school_aliases', array( 'cnm ingenuity' => 'central new mexico community college' ) ),
			),
		);
	}

	/**
	 * What `build()` reads of a record, and no more.
	 *
	 * @param array $record An enrollment, as `WPCPM_Enrollments::get()` answers it, not removed.
	 */
	private static function needed( array $record ): array {
		$answers = self::part( $record['answers'] ?? null );
		$kept    = array( self::COLUMN_TEAM => $answers[ self::COLUMN_TEAM ] ?? '' );

		// Of what a student wrote, only that it is told in words; of the site, a mark that tells two addresses apart.
		$kept[ self::COLUMN_FIRST ] = self::in_words( $answers[ self::COLUMN_FIRST ] ?? '' ) ? 'yes' : '';
		$site                       = self::site_of( $answers[ self::COLUMN_SITE ] ?? '' );

		return array(
			'removed'      => false,
			'state'        => $record['state'] ?? '',
			'institution'  => $record['institution'] ?? '',
			'start'        => $record['start'] ?? '',
			'end'          => $record['end'] ?? '',
			'answers'      => $kept,
			'site'         => '' === $site ? '' : md5( $site ),
			'registration' => array( self::FIELD_OF_STUDY => self::known_field( $record ) ),
			'graduation'   => array( 'date' => self::part( $record['graduation'] ?? null )['date'] ?? '' ),
			'feedback'     => array( 'f3' => array( 'answers' => array( self::QUESTION_IMPACT => self::rating( $record ) ) ) ),
		);
	}

	/**
	 * A record's field of study, when it is one the registration form offers: the ring prints it on a public page, so
	 * nothing else that a record may hold there is passed on.
	 *
	 * @param array $record An enrollment.
	 */
	private static function known_field( array $record ): string {
		$field = self::text( self::part( $record['registration'] ?? null )[ self::FIELD_OF_STUDY ] ?? '' );
		return in_array( $field, WPCPM_Institution_Student_Form::choices( 'field_of_study' ), true ) ? $field : '';
	}

	/**
	 * A record's answer to the question on impact, as it is stored.
	 *
	 * @param array $record An enrollment.
	 * @return mixed Null when there is none.
	 */
	private static function rating( array $record ) {
		$form = self::part( self::part( $record['feedback'] ?? null )['f3'] ?? null );
		return self::part( $form['answers'] ?? null )[ self::QUESTION_IMPACT ] ?? null;
	}

	/**
	 * The context `build()` works from: each key there, and of its type.
	 *
	 * @param array $context As it was handed to `build()`.
	 */
	private static function usable( array $context ): array {
		$aliases = array();
		foreach ( self::part( $context['aliases'] ?? null ) as $name => $other ) {
			if ( is_string( $other ) ) {
				$aliases[ self::fold( (string) $name ) ] = self::fold( $other );
			}
		}

		$schools = array_filter(
			self::part( $context['schools'] ?? null ),
			static function ( $row ) {
				return is_array( $row ) && is_scalar( $row['stage'] ?? '' );
			}
		);

		return array(
			'now'          => is_int( $context['now'] ?? null ) ? $context['now'] : 0,
			'schools'      => $schools,
			// The institution each school is part of, worked out from the rows handed over and nothing else.
			'groups'       => WPCPM_Institution_Groups::of_rows( $schools ),
			'test_schools' => self::part( $context['test_schools'] ?? null ),
			'published'    => self::part( $context['published'] ?? null ),
			// No list at all is no map; an empty one is a map that knows no city.
			'coords'       => is_array( $context['coords'] ?? null ) ? $context['coords'] : null,
			'aliases'      => $aliases,
		);
	}

	/**
	 * A school's name as names are compared: trimmed, in lower case.
	 *
	 * @param string $name A name.
	 */
	private static function fold( string $name ): string {
		return strtolower( trim( $name ) );
	}

	/**
	 * Whether a start date is still to come, by the UTC day. What is not a date is no day to wait for. The public feed
	 * asks this too, so the two count the same students as in the program.
	 *
	 * @param mixed $start A start date as the record holds it.
	 * @param int   $now   A Unix time.
	 */
	public static function starts_later( $start, $now ): bool {
		return '' !== self::month_of( $start ) && substr( trim( $start ), 0, 10 ) > gmdate( 'Y-m-d', $now );
	}

	/**
	 * The month of a date, `YYYY-MM`, or '' for what is not a date, a year before `FIRST_YEAR` included.
	 *
	 * @param mixed $date A date as the record holds it, `YYYY-MM-DD` first.
	 */
	private static function month_of( $date ): string {
		$date = is_string( $date ) ? trim( $date ) : '';
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $date, $m ) || (int) $m[1] < self::FIRST_YEAR || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $m[1] . '-' . $m[2];
	}

	/**
	 * A part of a record that holds named values, or an empty one. Meta comes back as it was stored, so where an
	 * array is expected there can be anything, an object included, and indexing one is a fatal error.
	 *
	 * @param mixed $value The part.
	 */
	private static function part( $value ): array {
		return is_array( $value ) ? $value : array();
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
	 * The calendar quarter of a month, as a number that grows by one each quarter.
	 *
	 * @param string $month `YYYY-MM`.
	 */
	private static function quarter_of( string $month ): int {
		return ( (int) substr( $month, 0, 4 ) ) * 4 + (int) floor( ( (int) substr( $month, 5, 2 ) - 1 ) / 3 );
	}

	/**
	 * An answer as one text, or '' for what cannot be read as text.
	 *
	 * @param mixed $value The answer: text, or a list of choices.
	 */
	private static function answer_text( $value ): string {
		return is_array( $value ) ? trim( implode( ' ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) ) : self::text( $value );
	}

	/**
	 * Whether an answer says something: a letter of any script. A number or a stroke alone fills a field and tells
	 * nothing.
	 *
	 * @param mixed $value The answer.
	 */
	private static function in_words( $value ): bool {
		return 1 === preg_match( '/\p{L}/u', self::answer_text( $value ) );
	}

	/**
	 * The website an answer names, spelled one way: host and path, without the scheme, "www.", an admin address's
	 * own part or a closing slash. '' when there is no address in it, or when it is one of `NOT_A_SITE`.
	 *
	 * @param mixed $value The answer.
	 */
	private static function site_of( $value ): string {
		// A pasted address can carry characters nobody sees, such as a soft hyphen before the dot.
		$text = trim( (string) preg_replace( '/\p{Cf}+/u', '', self::answer_text( $value ) ) );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$host = '((?:[\p{L}\p{N}_-]+\.)+\p{L}[\p{L}\p{N}-]+)(?::\d+)?(/[^\s?#\])]*)?';
		// An address with its scheme is found anywhere in the answer; one without it only when it is the whole answer,
		// since two sentences with no space between them look like a host too.
		if ( 1 !== preg_match( '~https?://' . $host . '~u', $text, $found ) && 1 !== preg_match( '~^' . $host . '(?:[?#]\S*)?$~u', $text, $found ) ) {
			return '';
		}

		$host = preg_replace( '/^www\./', '', $found[1] );
		foreach ( self::NOT_A_SITE as $other ) {
			if ( $host === $other || substr( $host, -strlen( $other ) - 1 ) === '.' . $other ) {
				return '';
			}
		}
		return $host . rtrim( preg_replace( '~/wp-(?:admin|login\.php)(?:/.*)?$~', '', $found[2] ?? '' ), '/' );
	}

	/**
	 * The name a school is known by among the repeat schools: the name of its institution (its own, for a school
	 * that stands alone) in lower case, through the aliases, or the institution's key when nothing names it. So the
	 * departments of one institution are one school, and the aliases still join names that differ in spelling.
	 *
	 * @param string $key     The school's record ID.
	 * @param array  $context As `build()` takes it.
	 */
	private static function school_name( string $key, array $context ): string {
		$group = $context['groups'][ $key ] ?? null;
		$whole = is_array( $group ) && $group['part'] ? (string) $group['key'] : $key;

		// A kept name is the institution's name; an institution with a record is named by that record.
		$name = $whole !== $key && ! isset( $context['schools'][ $whole ] ) ? $group['name'] : ( $context['schools'][ $whole ]['name'] ?? '' );
		$name = is_scalar( $name ) ? self::fold( (string) $name ) : '';
		if ( '' === $name ) {
			return 'key:' . $whole;
		}
		return $context['aliases'][ $name ] ?? $name;
	}

	/**
	 * The growth chart's lists: every month from the first one anything happened in to this one.
	 *
	 * @param array  $joined     Month => students who joined in it.
	 * @param array  $graduated  Month => students who graduated in it.
	 * @param string $this_month `YYYY-MM`.
	 */
	private static function growth( array $joined, array $graduated, string $this_month ): array {
		$growth = array(
			'months'     => array(),
			'joined'     => array(),
			'graduated'  => array(),
			'cumulative' => array(),
		);
		$seen   = array_keys( $joined + $graduated );
		if ( array() === $seen ) {
			return $growth;
		}

		$sum   = 0;
		$month = min( $seen );
		while ( $month <= $this_month ) {
			$sum                   += $joined[ $month ] ?? 0;
			$growth['months'][]     = $month;
			$growth['joined'][]     = $joined[ $month ] ?? 0;
			$growth['graduated'][]  = $graduated[ $month ] ?? 0;
			$growth['cumulative'][] = $sum;

			$year   = (int) substr( $month, 0, 4 );
			$number = (int) substr( $month, 5, 2 );
			$month  = 12 === $number ? sprintf( '%04d-01', $year + 1 ) : sprintf( '%04d-%02d', $year, $number + 1 );
		}
		return $growth;
	}

	/**
	 * The school rows that are confirmed and not tests.
	 *
	 * @param array $context As `build()` takes it.
	 * @return array Record ID => row.
	 */
	private static function confirmed_schools( array $context ): array {
		$schools = array();
		foreach ( $context['schools'] as $key => $row ) {
			if ( ! isset( $context['test_schools'][ $key ] ) && WPCPM_Institution_Agreement::STAGE_CONFIRMED === trim( (string) ( $row['stage'] ?? '' ) ) ) {
				$schools[ $key ] = $row;
			}
		}
		return $schools;
	}

	/**
	 * How many countries the confirmed schools that are not tests are in.
	 *
	 * @param array $context As `build()` takes it.
	 */
	private static function countries( array $context ): int {
		$countries = array();
		foreach ( self::confirmed_schools( $context ) as $row ) {
			$country = $row['country_name'] ?? '';
			$country = is_scalar( $country ) ? trim( (string) $country ) : '';
			if ( '' !== $country ) {
				$countries[ $country ] = true;
			}
		}
		return count( $countries );
	}

	/**
	 * The partner map: a marker for each city with a confirmed school that is not a test, each school under the name
	 * of the institution it is part of.
	 *
	 * @param array $context As `build()` takes it. Without `coords` there is no map.
	 * @return array `markers` (city, country, lat, lng, institutions; in the order first met) and `skipped`
	 *               ("City, Country" for each place with no coordinates, or "(no city), Country" for a school
	 *               that names none).
	 */
	private static function map( array $context ): array {
		$markers = array();
		$skipped = array();
		$coords  = $context['coords'] ?? null;
		$schools = is_array( $coords ) ? self::confirmed_schools( $context ) : array();

		foreach ( $schools as $id => $row ) {
			$name    = isset( $row['name'] ) && is_string( $row['name'] ) ? trim( $row['name'] ) : '';
			$city    = isset( $row['city'] ) && is_string( $row['city'] ) ? trim( $row['city'] ) : '';
			$country = isset( $row['country_name'] ) && is_string( $row['country_name'] ) ? trim( $row['country_name'] ) : '';

			// A department is listed by its institution's name, so an institution is named once a city.
			$group = $context['groups'][ $id ] ?? null;
			if ( is_array( $group ) && $group['part'] && '' !== $group['name'] ) {
				$name = $group['name'];
			}

			if ( '' === $name ) {
				continue;
			}

			$key   = self::city_key( $city, $country );
			$place = ( '' !== $key && isset( $coords[ $key ] ) && is_array( $coords[ $key ] ) ) ? $coords[ $key ] : null;
			if ( ! $place || ! isset( $place['lat'], $place['lng'] ) || ! is_numeric( $place['lat'] ) || ! is_numeric( $place['lng'] ) ) {
				$skipped[ ( '' !== $city ? $city : '(no city)' ) . ', ' . ( '' !== $country ? $country : '(no country)' ) ] = true;
				continue;
			}

			// Two spellings of one city share one marker: the marker is the place, not the key.
			$spot = $place['lat'] . ',' . $place['lng'];
			if ( ! isset( $markers[ $spot ] ) ) {
				$markers[ $spot ] = array(
					'city'         => isset( $place['city'] ) && is_string( $place['city'] ) ? $place['city'] : $city,
					'country'      => $country,
					'lat'          => (float) $place['lat'],
					'lng'          => (float) $place['lng'],
					'institutions' => array(),
				);
			}
			if ( ! in_array( $name, $markers[ $spot ]['institutions'], true ) ) {
				$markers[ $spot ]['institutions'][] = $name;
			}
		}

		return array(
			'markers' => array_values( $markers ),
			'skipped' => array_keys( $skipped ),
		);
	}

	/**
	 * The field of study groups as the answer lists them: a group under `SMALL_GROUP` added to Unspecified, the
	 * largest first, then by name.
	 *
	 * @param array $fields Field => counts, in the shape of `NO_STUDENTS`.
	 */
	private static function field_of_study( array $fields ): array {
		foreach ( $fields as $field => $counts ) {
			if ( self::UNSPECIFIED === $field || $counts['students'] >= self::SMALL_GROUP ) {
				continue;
			}
			if ( ! isset( $fields[ self::UNSPECIFIED ] ) ) {
				$fields[ self::UNSPECIFIED ] = self::NO_STUDENTS;
			}
			foreach ( $counts as $part => $count ) {
				$fields[ self::UNSPECIFIED ][ $part ] += $count;
			}
			unset( $fields[ $field ] );
		}

		$groups = array();
		foreach ( $fields as $field => $counts ) {
			$groups[] = array( 'name' => (string) $field ) + $counts;
		}
		usort(
			$groups,
			static function ( $a, $b ) {
				$by_size = $b['students'] <=> $a['students'];
				return 0 !== $by_size ? $by_size : strcmp( $a['name'], $b['name'] );
			}
		);
		return $groups;
	}

	/**
	 * One share of the published outcome figures, or null when it is not published.
	 *
	 * @param array  $context As `build()` takes it.
	 * @param string $key     The figure: `graduation`, `recommend` or `keep`.
	 */
	private static function share( array $context, string $key ): ?int {
		$figures = self::part( $context['published']['figures'] ?? null );
		$share   = self::part( $figures[ $key ] ?? null )['share'] ?? null;
		return is_int( $share ) ? $share : null;
	}
}
