<?php
/**
 * The hours mentors say they gave: the months, a mentor's answers, and the sums by contribution area.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a mentor answers once a month, "About how many hours did you give in December?", and what is counted from it.
 *
 * **Where it is kept.** With the mentor's record (`WPCPM_Mentor_Records::META_GIVEN`), one entry a month: the hours, the
 * contribution areas by name and when it was saved. It is written by `WPCPM_Mentor_Records::patch()` alone, under the
 * record's lock and with its history row, so it is in the privacy export, in the erasure and in the uninstall with the
 * record. A month with no entry was not answered; a kept 0 is an answer.
 *
 * **Months are the site's.** A month begins and ends at midnight in the site's time zone, and a call belongs to the month
 * it starts in. A mentor is asked about the month just ended, and can correct the last twelve that ended.
 *
 * **The months asked about** are kept (`OPT_ASKED`): from the month just ended when the setting is switched on to the one
 * just ended when it is switched off. About any other month nobody was asked, which is not the same as not answered. A
 * setting switched off again within a day was tried: of the months it added only those that somebody answered stay. Who
 * was asked about a month is kept with it once the question is about the next one, or is switched off, so that "38 of 114
 * mentors" stays so when mentors leave. A mentor whose record is removed or erased since is in no number: neither asked nor answered.
 *
 * **Sums.** The hours of an answer that names two or three areas are shared equally between them; an answer with no area
 * is counted apart. The areas and that part add up to the total to the tenth of an hour.
 *
 * The class draws nothing (`WPCPM_Mentor_Hours_Card`, `WPCPM_Mentor_Activity_View`) and emails nobody.
 */
final class WPCPM_Mentor_Hours {

	/** The setting: whether mentors are asked. Off when the plugin is installed. */
	const SETTING = 'mentor_hours_ask';

	/**
	 * The option that keeps the months asked about: `on`, a list with the first and the last month that each switch-on
	 * added, '' while it goes on; `who`, for each month whose question is over the post IDs of the records of the mentors
	 * who were asked; and `since`, when the setting was last switched on, 0 while it is off.
	 */
	const OPT_ASKED = 'wpcpm_mentor_hours_asked';

	/** How many ended months a mentor can correct. */
	const CORRECTED = 12;

	/** The most hours one month's answer can say. */
	const MOST = 200;

	/** The most contribution areas one answer can name. */
	const AREAS = 3;

	/** The parts an hour is counted in, so that half an hour shared by two or three areas stays a whole number. */
	private const PARTS = 12;

	/** What `OPT_ASKED` holds on a site that never asked. */
	private const NOTHING_ASKED = array(
		'on'    => array(),
		'who'   => array(),
		'since' => 0,
	);

	/** How many times a save reads the record again when another save came first. */
	private const TRIES = 3;

	/**
	 * The clock, for a suite that holds the time still (PHP cannot stand in for `time()`): a callable answering a Unix
	 * time, or null for `time()`.
	 *
	 * @var callable|null
	 */
	public static $clock = null;

	/**
	 * Follow the setting wherever it is saved, and the turn of the month in the hourly run the calls have.
	 */
	public static function init(): void {
		add_action( 'update_option_' . WPCPM_Settings::OPT_NAME, array( __CLASS__, 'follow' ), 10, 0 );
		add_action( WPCPM_Mentor_Calls::CRON_REMINDERS, array( __CLASS__, 'follow' ), 20, 0 );
	}

	/**
	 * Now, as a Unix time.
	 */
	public static function now(): int {
		return is_callable( self::$clock ) ? (int) call_user_func( self::$clock ) : time();
	}

	/**
	 * Whether mentors are asked: the setting is on and the site keeps the mentors' records.
	 */
	public static function asks(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && ! empty( WPCPM_Settings::get_value( self::SETTING ) );
	}

	/**
	 * Keep which months are asked about, when the question was switched on or off since it was last kept, and who was
	 * asked about each month whose question is over: every one but the month just ended, and that one too when the
	 * question is switched off.
	 */
	public static function follow(): void {
		$log   = self::log();
		$ended = self::ended( self::now() );
		$over  = array_diff( self::in_log( $log, $ended ), self::asks() ? array( $ended[0] ) : array(), array_keys( $log['who'] ) );

		if ( array() !== $over ) {
			$mentors = self::mentors();

			foreach ( $over as $month ) {
				$log['who'][ $month ] = self::askable( $mentors, $month );
			}
		}

		if ( self::kept() !== $log ) {
			update_option( self::OPT_ASKED, $log, false );
		}
	}

	/**
	 * What `OPT_ASKED` holds. A part of it that is not what this class keeps there reads as nothing asked.
	 *
	 * @return array{on: array[], who: array<string, int[]>, since: int}
	 */
	private static function kept(): array {
		$held = get_option( self::OPT_ASKED );
		$kept = self::NOTHING_ASKED;

		foreach ( $kept as $part => $none ) {
			if ( is_array( $held ) && isset( $held[ $part ] ) && gettype( $held[ $part ] ) === gettype( $none ) ) {
				$kept[ $part ] = $held[ $part ];
			}
		}

		return $kept;
	}

	/**
	 * The months asked about as the site stands now: those kept, and the question begun or ended as the setting says. On,
	 * it adds the month just ended, unless an earlier switch-on did, and every one after; that month is then asked of the
	 * mentors of today again.
	 *
	 * @return array{on: array[], who: array<string, int[]>, since: int}
	 */
	private static function log(): array {
		$log  = self::kept();
		$now  = self::now();
		$last = self::ended( $now, 1 )[0];
		$span = end( $log['on'] );
		$goes = false !== $span && '' === $span[1];

		if ( self::asks() && ! $goes ) {
			$log['on'][]  = array( array() === self::in_log( $log, array( $last ) ) ? $last : self::month_of( $now ), '' );
			$log['since'] = $now;
			unset( $log['who'][ $last ] );
		} elseif ( $goes && ! self::asks() ) {
			$added = $span[0] <= $last ? array( $span[0], $last ) : array();

			if ( $now - $log['since'] <= DAY_IN_SECONDS ) {
				// A day adds two months at the most, so these are all of them, and those that stay have no gap.
				$stay       = self::answered_of( $added );
				$log['who'] = array_diff_key( $log['who'], array_flip( array_diff( $added, $stay ) ) );
				$added      = $stay;
			}

			array_pop( $log['on'] );
			$log['since'] = 0;

			if ( array() !== $added ) {
				$log['on'][] = array( min( $added ), max( $added ) );
			}
		}

		return $log;
	}

	/**
	 * Those of some months that a mentor answered.
	 *
	 * @param string[] $months Months.
	 * @return string[]
	 */
	private static function answered_of( array $months ): array {
		$given = array_replace( array(), ...array_column( self::mentors(), 'given' ) );

		return array_values( array_intersect( $months, array_keys( $given ) ) );
	}

	/**
	 * Those of some ended months that mentors were asked about, and which mentors: as kept for a month whose question is
	 * over, else as the records stand now. Only those given, and none whose record is erased: their answers are gone, so
	 * nobody can say that they gave none.
	 *
	 * @param array[]  $mentors As `mentors()`, which has no removed record, or one record.
	 * @param string[] $months  Months that ended.
	 * @return array<string, array<int, true>> Month => the records' post IDs, each a key.
	 */
	public static function asked( array $mentors, array $months ): array {
		$log   = self::log();
		$asked = array();
		$there = array();

		foreach ( $mentors as $mentor ) {
			if ( ! WPCPM_Mentor_Records::is_erased( $mentor ) ) {
				$there[ $mentor['post_id'] ] = true;
			}
		}

		foreach ( self::in_log( $log, $months ) as $month ) {
			$asked[ $month ] = array_intersect_key( $there, array_flip( $log['who'][ $month ] ?? self::askable( $mentors, $month ) ) );
		}

		return $asked;
	}

	/**
	 * Those of some months that a log says mentors were asked about.
	 *
	 * @param array    $log    As `log()`.
	 * @param string[] $months Months that ended.
	 * @return string[] In the order given.
	 */
	private static function in_log( array $log, array $months ): array {
		return array_values(
			array_filter(
				$months,
				static function ( $month ) use ( $log ) {
					foreach ( $log['on'] as $span ) {
						if ( $span[0] <= $month && ( '' === $span[1] || $month <= $span[1] ) ) {
							return true;
						}
					}

					return false;
				}
			)
		);
	}

	/**
	 * The mentors a month's question is for, as the records stand now: those the site asks who had started by its end, and
	 * whoever answered it.
	 *
	 * @param array[] $mentors As `mentors()`, or one record.
	 * @param string  $month   A month.
	 * @return int[] The records' post IDs.
	 */
	private static function askable( array $mentors, string $month ): array {
		$ids = array();

		foreach ( $mentors as $mentor ) {
			if ( isset( $mentor['given'][ $month ] ) || ( self::takes_answers( $mentor ) && self::was_there( $mentor, $month ) ) ) {
				$ids[] = (int) $mentor['post_id'];
			}
		}

		return $ids;
	}

	/**
	 * The first month mentors were ever asked about, or '' when there is none.
	 */
	public static function first_asked(): string {
		return (string) ( self::log()['on'][0][0] ?? '' );
	}

	/*
	 * Months and periods
	 * --------------------------------------------------------------------
	 */

	/**
	 * The month a moment is in, in the site's time zone, as "2026-12".
	 *
	 * @param int $time A Unix time.
	 */
	public static function month_of( int $time ): string {
		return (string) wp_date( 'Y-m', $time );
	}

	/**
	 * Whether a value is a month, as "2026-12".
	 *
	 * @param mixed $value Anything.
	 */
	public static function is_month( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/D', $value );
	}

	/**
	 * The months that have ended, the one just ended first.
	 *
	 * @param int $now   A Unix time.
	 * @param int $count How many.
	 * @return string[]
	 */
	public static function ended( int $now, int $count = self::CORRECTED ): array {
		$month  = self::month_of( $now );
		$months = array();

		for ( $i = 0; $i < $count; ++$i ) {
			$month    = self::before( $month );
			$months[] = $month;
		}

		return $months;
	}

	/**
	 * The month before a month.
	 *
	 * @param string $month A month.
	 */
	private static function before( string $month ): string {
		$year   = (int) substr( $month, 0, 4 );
		$number = (int) substr( $month, 5, 2 );

		return 1 === $number ? sprintf( '%04d-12', $year - 1 ) : sprintf( '%04d-%02d', $year, $number - 1 );
	}

	/**
	 * A month in words: "December 2026", or as another format of `wp_date()` writes it.
	 *
	 * @param string $month  A month.
	 * @param string $format The format.
	 */
	public static function month_words( string $month, string $format = 'F Y' ): string {
		$middle = gmmktime( 12, 0, 0, (int) substr( $month, 5, 2 ), 15, (int) substr( $month, 0, 4 ) );

		return (string) wp_date( $format, $middle, new DateTimeZone( 'UTC' ) );
	}

	/**
	 * The periods the hours can be read for, each kind the newest first: twelve months, four quarters and four semesters.
	 * A quarter or a semester is there once one of its months has ended.
	 *
	 * @param int $now A Unix time.
	 * @return array{months: string[], quarters: string[], semesters: string[]} Keys as "2026-12", "2026-Q4", "2026-H2".
	 */
	public static function periods( int $now ): array {
		$quarters  = array();
		$semesters = array();

		foreach ( self::ended( $now, 24 ) as $month ) {
			$number      = (int) substr( $month, 5, 2 );
			$quarters[]  = substr( $month, 0, 4 ) . '-Q' . (int) ceil( $number / 3 );
			$semesters[] = WPCPM_Cohort::key( $month . '-01' );
		}

		return array(
			'months'    => self::ended( $now ),
			'quarters'  => array_slice( array_values( array_unique( $quarters ) ), 0, 4 ),
			'semesters' => array_slice( array_values( array_unique( $semesters ) ), 0, 4 ),
		);
	}

	/**
	 * The months of a period that have ended.
	 *
	 * @param mixed $period A period's key.
	 * @param int   $now    A Unix time.
	 * @return string[] In their order; none for what is no period.
	 */
	public static function months_in( $period, int $now ): array {
		$months = array();

		if ( self::is_month( $period ) ) {
			$months = array( $period );
		} elseif ( is_string( $period ) && 1 === preg_match( '/^(\d{4})-([QH])([1-4])$/D', $period, $m ) && ( 'Q' === $m[2] || $m[3] < 3 ) ) {
			$size = 'Q' === $m[2] ? 3 : 6;

			for ( $number = $size * ( (int) $m[3] - 1 ) + 1; $number <= $size * (int) $m[3]; ++$number ) {
				$months[] = sprintf( '%s-%02d', $m[1], $number );
			}
		}

		$current = self::month_of( $now );

		return array_values(
			array_filter(
				$months,
				static function ( $month ) use ( $current ) {
					return $month < $current;
				}
			)
		);
	}

	/**
	 * A period in words: "December 2026", "October to December 2026", "July to December 2026".
	 *
	 * @param string $period A period's key.
	 */
	public static function period_words( string $period ): string {
		if ( self::is_month( $period ) ) {
			return self::month_words( $period );
		}

		$year = substr( $period, 0, 4 );

		switch ( substr( $period, 5 ) ) {
			case 'Q1':
				/* translators: %s: the four-digit year. */
				return sprintf( __( 'January to March %s', 'wpcredits-program-manager' ), $year );
			case 'Q2':
				/* translators: %s: the four-digit year. */
				return sprintf( __( 'April to June %s', 'wpcredits-program-manager' ), $year );
			case 'Q3':
				/* translators: %s: the four-digit year. */
				return sprintf( __( 'July to September %s', 'wpcredits-program-manager' ), $year );
			case 'Q4':
				/* translators: %s: the four-digit year. */
				return sprintf( __( 'October to December %s', 'wpcredits-program-manager' ), $year );
		}

		return WPCPM_Cohort::label( $period );
	}

	/**
	 * A period in words that also say when some of its months are not over: "January to March 2027, so far".
	 *
	 * @param string $period A period's key.
	 * @param int    $now    A Unix time.
	 */
	public static function period_label( string $period, int $now ): string {
		$whole = self::is_month( $period ) ? 1 : ( 'Q' === substr( $period, 5, 1 ) ? 3 : 6 );
		$words = self::period_words( $period );

		/* translators: %s: a period of months, such as "January to March 2027". */
		return count( self::months_in( $period, $now ) ) < $whole ? sprintf( __( '%s, so far', 'wpcredits-program-manager' ), $words ) : $words;
	}

	/*
	 * A mentor's answers
	 * --------------------------------------------------------------------
	 */

	/**
	 * The mentor record an account holds, active and read as it is now. An erased record is active still and takes no
	 * change, so its mentor has none here: they are not asked, and see no card.
	 *
	 * @param int $user_id An account.
	 * @return array|null
	 */
	public static function record_of( int $user_id ): ?array {
		$post_id = WPCPM_Mentor_Records::for_user( $user_id );
		$record  = $post_id > 0 ? WPCPM_Mentor_Records::get( $post_id ) : null;

		return null !== $record && ! $record['removed'] && self::takes_answers( $record ) ? $record : null;
	}

	/**
	 * The answers a record holds, the newest month first; what cannot be read as one is left out.
	 *
	 * @param mixed $value The record's `given`.
	 * @return array<string, array{hours: float, areas: string[], at: int}>
	 */
	public static function given( $value ): array {
		$given = array();

		foreach ( is_array( $value ) ? $value : array() as $month => $answer ) {
			if ( ! self::is_month( $month ) || ! is_array( $answer ) || ! is_numeric( $answer['hours'] ?? null ) ) {
				continue;
			}

			$given[ $month ] = array(
				'hours' => (float) max( 0, min( self::MOST, round( 2 * (float) $answer['hours'] ) / 2 ) ),
				'areas' => array_slice( self::names( $answer['areas'] ?? array() ), 0, self::AREAS ),
				'at'    => is_numeric( $answer['at'] ?? null ) ? (int) $answer['at'] : 0,
			);
		}

		krsort( $given, SORT_STRING );

		return $given;
	}

	/**
	 * A field that holds several names, as a list: a list as it is, a text split at its commas; each name once, whatever
	 * its letter case.
	 *
	 * @param mixed $value The field.
	 * @return string[]
	 */
	public static function names( $value ): array {
		$names = array();

		foreach ( is_string( $value ) ? explode( ',', $value ) : ( is_array( $value ) ? $value : array() ) as $name ) {
			$name = is_scalar( $name ) ? trim( (string) $name ) : '';

			if ( '' !== $name && ! isset( $names[ strtolower( $name ) ] ) ) {
				$names[ strtolower( $name ) ] = $name;
			}
		}

		return array_values( $names );
	}

	/**
	 * Whether a mentor is asked about a month: one who started after it is not. A record with no start is asked.
	 *
	 * @param array  $record A mentor record, or a row of one: its `since`.
	 * @param string $month  A month.
	 */
	public static function was_there( array $record, string $month ): bool {
		$since = is_numeric( $record['since'] ?? null ) ? (int) $record['since'] : 0;

		return $since <= 0 || self::month_of( $since ) <= $month;
	}

	/**
	 * Whether a mentor is one the site asks at all: active, with an account, and not erased.
	 *
	 * @param array $record A mentor record, or a row of one.
	 */
	private static function takes_answers( array $record ): bool {
		return WPCPM_Mentor_Records::ACTIVE === $record['state'] && $record['user_id'] > 0 && ! WPCPM_Mentor_Records::is_erased( $record );
	}

	/**
	 * The months a mentor can answer or correct now: those of the last twelve that ended which they were asked about, or
	 * answered.
	 *
	 * @param array $record The mentor's record.
	 * @param int   $now    A Unix time.
	 * @return string[] The newest first.
	 */
	public static function open_months( array $record, int $now ): array {
		$ended = self::ended( $now );
		$given = self::given( $record['given'] );
		$asked = self::asked( array( $record ), $ended );

		return array_values(
			array_filter(
				$ended,
				static function ( $month ) use ( $record, $given, $asked ) {
					return isset( $given[ $month ] ) || isset( $asked[ $month ][ $record['post_id'] ] );
				}
			)
		);
	}

	/**
	 * The contribution areas a mentor chooses from: their own on the record, or the site's list when it holds none.
	 *
	 * @param array $record The mentor's record.
	 * @return string[]
	 */
	public static function areas_of( array $record ): array {
		$own = self::names( $record['expertise'] ?? array() );

		return array() !== $own ? $own : WPCPM_Mentor_Application_Form::teams();
	}

	/**
	 * Hours as somebody typed them, or null for what is no number of hours: from 0 to 200, in half hours. A comma is read
	 * as the decimal point.
	 *
	 * @param string $typed What was typed.
	 */
	public static function read( string $typed ): ?float {
		$typed = str_replace( ',', '.', trim( $typed ) );

		if ( 1 !== preg_match( '/^\d{1,3}(\.\d{1,2})?$/D', $typed ) ) {
			return null;
		}

		$hours = (float) $typed;

		return $hours <= self::MOST && 0.0 === fmod( 2 * $hours, 1 ) ? $hours : null;
	}

	/**
	 * Hours in words: "3.5 hours", "1 hour".
	 *
	 * @param float $hours The hours.
	 */
	public static function words( float $hours ): string {
		return sprintf(
			/* translators: %s: a number of hours, such as "3.5". */
			_n( '%s hour', '%s hours', self::is_whole( $hours ) ? (int) $hours : 2, 'wpcredits-program-manager' ),
			self::number( $hours )
		);
	}

	/**
	 * Hours as the site's language writes a number: no decimals for a whole one, else one.
	 *
	 * @param float $hours The hours.
	 */
	public static function number( float $hours ): string {
		return number_format_i18n( $hours, self::is_whole( $hours ) ? 0 : 1 );
	}

	/**
	 * Whether hours are a whole number.
	 *
	 * @param float $hours The hours.
	 */
	private static function is_whole( float $hours ): bool {
		return 0.0 === fmod( $hours, 1 );
	}

	/**
	 * The hours of a mentor's past calls and group sessions that started in a month, to the nearest half hour, and half an
	 * hour at the least when there was one. A canceled call is in the trash and is not counted.
	 *
	 * @param int    $user_id The mentor's account.
	 * @param string $month   A month.
	 * @param int    $now     A Unix time.
	 */
	public static function called( int $user_id, string $month, int $now ): float {
		$seconds = 0;
		$seen    = array();

		foreach ( WPCPM_Mentor_Calls::for_mentor( $user_id, false ) as $call ) {
			$start = (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_START, true );
			$end   = (int) get_post_meta( $call->ID, WPCPM_Mentor_Calls::META_END, true );

			if ( 'private' !== $call->post_status || isset( $seen[ $call->ID ] ) || $start <= 0 || $end <= $start || $end > $now || self::month_of( $start ) !== $month ) {
				continue;
			}

			$seen[ $call->ID ] = true;
			$seconds          += $end - $start;
		}

		return $seconds > 0 ? (float) min( self::MOST, max( 0.5, round( $seconds / 1800 ) / 2 ) ) : 0.0;
	}

	/**
	 * Keep a mentor's answer for a month.
	 *
	 * The month's entry is put into the answers the record holds now, so a save in another tab, for this month or another,
	 * is never undone: when the record moved in between, it is read again. The same answer again writes nothing.
	 *
	 * @param int      $post_id The mentor record's post.
	 * @param int      $actor   The mentor's account.
	 * @param string   $month   The month.
	 * @param float    $hours   The hours.
	 * @param string[] $areas   The contribution areas by name.
	 * @return array|WP_Error As `WPCPM_Mentor_Records::patch()`: `array()` when nothing changed.
	 */
	public static function keep( int $post_id, int $actor, string $month, float $hours, array $areas ) {
		$done = array();

		for ( $try = 0; $try < self::TRIES; ++$try ) {
			$record = WPCPM_Mentor_Records::get( $post_id );
			$held   = null === $record ? '' : $record['given'];
			$given  = self::given( $held );

			if ( isset( $given[ $month ] ) && $given[ $month ]['hours'] === $hours && $given[ $month ]['areas'] === $areas ) {
				return array();
			}

			$given[ $month ] = array(
				'hours' => $hours,
				'areas' => $areas,
				'at'    => self::now(),
			);
			krsort( $given, SORT_STRING );

			$done = WPCPM_Mentor_Records::patch( $post_id, array( 'given' => $given ), $actor, WPCPM_Institution_Audit::GROUND_MENTOR, array( 'given' => $held ) );

			if ( ! is_wp_error( $done ) || 'wpcpm_mrec_changed' !== $done->get_error_code() ) {
				break;
			}
		}

		return $done;
	}

	/*
	 * Sums
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every mentor record with its answers, read in one go: `WPCPM_Mentor_Records::all()` reads the records with all they
	 * hold, so the answers of each ask the database nothing more.
	 *
	 * @return array[] As `all()`, each with `given`.
	 */
	public static function mentors(): array {
		$mentors = array();

		foreach ( WPCPM_Mentor_Records::all() as $row ) {
			$row['given'] = self::given( get_post_meta( $row['post_id'], WPCPM_Mentor_Records::META_GIVEN, true ) );
			$mentors[]    = $row;
		}

		return $mentors;
	}

	/**
	 * How many months a mentor was asked about.
	 *
	 * @param array                          $mentor A row of `mentors()`.
	 * @param array<string, array<int,true>> $asked  As `asked()`.
	 */
	public static function months_asked( array $mentor, array $asked ): int {
		return count( array_column( $asked, $mentor['post_id'] ) );
	}

	/**
	 * What one mentor gave over some months.
	 *
	 * @param array    $given  Their answers, as `given()`.
	 * @param string[] $months The months.
	 * @return array{answered: int, hours: float, areas: string[]} `answered`: how many of the months.
	 */
	public static function of( array $given, array $months ): array {
		$said  = array_intersect_key( $given, array_flip( $months ) );
		$areas = array();

		foreach ( $said as $answer ) {
			$areas = array_merge( $areas, $answer['areas'] );
		}

		return array(
			'answered' => count( $said ),
			'hours'    => (float) array_sum( array_column( $said, 'hours' ) ),
			'areas'    => self::names( $areas ),
		);
	}

	/**
	 * The hours of a period by contribution area.
	 *
	 * @param array[]  $mentors As `mentors()`: each `post_id`, `state`, `user_id`, `since` and `given`.
	 * @param string[] $months  The period's months that have ended.
	 * @return array{total: float, answered: int, asked: int, months: string[], areas: array[], none: array}
	 *               `answered`: the mentors with an answer in it. `months`: those of its months mentors were asked about.
	 *               `asked`: how many were asked about any of these (`asked()`), with whoever answered. `areas`: each `name`, `hours`, `mentors` (who gave hours to it),
	 *               `small`, true under `WPCPM_Mentor_Impact::SMALL_AREA` mentors, and `held`, true when it is small in the
	 *               period or in one of its months, whose hours the period less its other months would give away; the most
	 *               hours first, then by name. `none`: the same without a name, for the hours of the answers that name no
	 *               area.
	 */
	public static function sums( array $mentors, array $months ): array {
		$parts    = array();
		$people   = array();
		$names    = array();
		$total    = 0;
		$answered = 0;
		$about    = self::asked( $mentors, $months );
		$asked    = array_replace( array(), ...array_values( $about ) );

		foreach ( $mentors as $index => $mentor ) {
			$said = array_intersect_key( $mentor['given'], array_flip( $months ) );

			if ( array() !== $said ) {
				++$answered;
				$asked[ $mentor['post_id'] ] = true;
			}

			foreach ( $said as $month => $answer ) {
				$hours = (int) round( $answer['hours'] * self::PARTS );
				$areas = array() === $answer['areas'] ? array( '' ) : $answer['areas'];

				if ( 0 === $hours ) {
					continue;
				}

				$total += $hours;

				foreach ( $areas as $area ) {
					$key                                = strtolower( $area );
					$names[ $key ]                      = $names[ $key ] ?? $area;
					$parts[ $key ]                      = ( $parts[ $key ] ?? 0 ) + intdiv( $hours, count( $areas ) );
					$people[ $key ][ $month ][ $index ] = true;
				}
			}
		}

		$areas = array();

		foreach ( self::tenths( $parts, $total ) + array( '' => 0 ) as $key => $tenth ) {
			$by_month      = $people[ $key ] ?? array( array() );
			$mentors_of    = count( array_replace( ...array_values( $by_month ) ) );
			$areas[ $key ] = array(
				'name'    => (string) ( $names[ $key ] ?? '' ),
				'hours'   => $tenth / 10,
				'mentors' => $mentors_of,
				'small'   => $mentors_of < WPCPM_Mentor_Impact::SMALL_AREA,
				'held'    => min( array_map( 'count', $by_month ) ) < WPCPM_Mentor_Impact::SMALL_AREA,
			);
		}

		$none = $areas[''];
		unset( $areas[''] );

		usort(
			$areas,
			static function ( $a, $b ) {
				return array( $b['hours'], strtolower( $a['name'] ) ) <=> array( $a['hours'], strtolower( $b['name'] ) );
			}
		);

		return array(
			'total'    => $total / self::PARTS,
			'answered' => $answered,
			'asked'    => count( $asked ),
			'months'   => array_keys( $about ),
			'areas'    => $areas,
			'none'     => $none,
		);
	}

	/**
	 * Parts of an hour as tenths of an hour that still add up to the total: each rounded down, and the tenths left over
	 * given to those that lost the most.
	 *
	 * @param array<string, int> $parts Key => twelfths of an hour.
	 * @param int                $total Their sum. In half hours, so it is a whole number of tenths.
	 * @return array<string, int> Key => tenths of an hour.
	 */
	private static function tenths( array $parts, int $total ): array {
		$tenths = array();
		$lost   = array();

		foreach ( $parts as $key => $part ) {
			$tenths[ $key ] = intdiv( $part * 10, self::PARTS );
			$lost[ $key ]   = ( $part * 10 ) % self::PARTS;
		}

		$over = intdiv( $total * 10, self::PARTS ) - array_sum( $tenths );

		ksort( $lost, SORT_STRING );
		uasort(
			$lost,
			static function ( $a, $b ) {
				return $b <=> $a;
			}
		);

		foreach ( array_slice( array_keys( $lost ), 0, max( 0, $over ) ) as $key ) {
			++$tenths[ $key ];
		}

		return $tenths;
	}
}
