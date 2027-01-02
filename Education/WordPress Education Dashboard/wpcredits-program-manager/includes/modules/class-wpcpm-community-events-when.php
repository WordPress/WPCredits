<?php
/**
 * When a community event is, in the words of the Events page: the time left, the line under it, and a ticket's stub.
 *
 * Hours are on the student's clock. Whole days, as a WordCamp has them, are those of its place, and no clock moves them.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Words an event's time. An event here is anything with `start` and `end`, Unix times, and `days`, the first and the last
 * day of one without hours, as `WPCPM_Community_Events` keeps them.
 */
final class WPCPM_Community_Events_When {

	/** How many days ahead are counted; from there on the day is named. */
	const COUNTED = 14;

	/** From how many days ahead a date has its year. */
	const WITH_YEAR = 330;

	/** The longest event, in days, whose weekdays say enough, and that is today's on each of its days. */
	const WEEK = 7;

	/**
	 * How long until an event, as the end of its heading: "Today.", "In 4 days.", "October 6.", "April 9 to 11.".
	 *
	 * @param array        $event The event.
	 * @param DateTimeZone $zone  The student's clock.
	 * @param int          $now   Unix time.
	 * @return string
	 */
	public static function left( array $event, DateTimeZone $zone, int $now ): string {
		list( $from, $to ) = self::days( $event, $zone );
		$ahead             = self::ahead( $event, $zone, $now );

		if ( 0 === $ahead ) {
			return __( 'Today.', 'wpcredits-program-manager' );
		} elseif ( $from !== $to ) {
			$when = self::span( $from, $to, $now );
		} elseif ( 1 === $ahead ) {
			return __( 'Tomorrow.', 'wpcredits-program-manager' );
		} elseif ( $ahead <= self::COUNTED ) {
			/* translators: %s: a number of days, 2 to 14. */
			return sprintf( _n( 'In %s day.', 'In %s days.', $ahead, 'wpcredits-program-manager' ), number_format_i18n( $ahead ) );
		} else {
			$when = self::date( $from, $now, false );
		}

		/* translators: %s: a day, or the days of an event of several, as "October 6" and "April 9 to 11". The end of a heading. */
		return sprintf( __( '%s.', 'wpcredits-program-manager' ), $when );
	}

	/**
	 * How many days of the calendar an event is ahead: 0 today and while it is on, 1 tomorrow. One of weeks that has begun is
	 * as far ahead as its last day.
	 *
	 * @param array        $event The event.
	 * @param DateTimeZone $zone  The student's clock.
	 * @param int          $now   Unix time.
	 * @return int
	 */
	public static function ahead( array $event, DateTimeZone $zone, int $now ): int {
		if ( $event['start'] <= $now && ! self::by_last_day( $event, $now ) ) {
			return 0;
		}

		return max( 0, intdiv( self::moment( self::day( $event, $zone, $now ) ) - self::moment( (string) wp_date( 'Y-m-d', $now, $zone ) ), DAY_IN_SECONDS ) );
	}

	/**
	 * When an event is, with the weekday of every date: "Thursday, September 24, 8:00 pm to 10:00 pm". One of a few whole
	 * days is told by its weekdays, since its heading has the dates; while it is on the heading says that, and this its last
	 * day.
	 *
	 * @param array        $event The event.
	 * @param DateTimeZone $zone  The student's clock.
	 * @param int          $now   Unix time.
	 * @return string
	 */
	public static function line( array $event, DateTimeZone $zone, int $now ): string {
		list( $from, $to ) = self::days( $event, $zone );

		if ( array() !== $event['days'] ) {
			if ( $from === $to ) {
				return self::date( $from, $now, true );
			}

			if ( 0 === self::ahead( $event, $zone, $now ) ) {
				return self::until( self::day( $event, $zone, $now ), $to, $now, true );
			}

			return self::count( $from, $to ) <= self::WEEK
				? self::to( self::shown( 'l', $from ), self::shown( 'l', $to ) )
				: self::to( self::date( $from, $now, true ), self::date( $to, $now, true ) );
		}

		$begins = self::hour( $event['start'], $zone, $now );

		if ( $event['end'] <= $event['start'] ) {
			return $begins;
		}

		return self::to(
			$begins,
			wp_date( 'Y-m-d', $event['end'], $zone ) === $from ? (string) wp_date( (string) get_option( 'time_format' ), $event['end'], $zone ) : self::hour( $event['end'], $zone, $now )
		);
	}

	/**
	 * A ticket's words for the time: the hour an event begins or how many days it takes; of one that is on, or takes weeks,
	 * until when.
	 *
	 * @param array        $event The event.
	 * @param DateTimeZone $zone  The student's clock.
	 * @param int          $now   Unix time.
	 * @return string
	 */
	public static function short( array $event, DateTimeZone $zone, int $now ): string {
		list( $from, $to ) = self::days( $event, $zone );
		$day               = self::day( $event, $zone, $now );
		$count             = self::count( $from, $to );

		if ( array() === $event['days'] && ( 1 === $count || $event['start'] > $now ) ) {
			if ( $day === $from ) {
				return (string) wp_date( (string) get_option( 'time_format' ), $event['start'], $zone );
			}

			/* translators: %s: a time, as "1:00 am": when an evening ends that began the day before. */
			return sprintf( _x( 'Until %s', 'a time', 'wpcredits-program-manager' ), (string) wp_date( (string) get_option( 'time_format' ), $event['end'], $zone ) );
		}

		if ( $count > self::WEEK || ( $count > 1 && 0 === self::ahead( $event, $zone, $now ) ) ) {
			return self::until( $day, $to, $now, false );
		}

		$words = array(
			1 => __( 'One day', 'wpcredits-program-manager' ),
			2 => __( 'Two days', 'wpcredits-program-manager' ),
			3 => __( 'Three days', 'wpcredits-program-manager' ),
		);

		/* translators: %s: how many days an event takes, 4 to 7. */
		return $words[ $count ] ?? sprintf( _n( '%s day', '%s days', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );
	}

	/**
	 * The day on a ticket's stub, as `day()` has it.
	 *
	 * @param array        $event The event.
	 * @param DateTimeZone $zone  The student's clock.
	 * @param int          $now   Unix time.
	 * @return array{at: string, weekday: string, day: string, month: string} The day as `Y-m-d`, and its three words.
	 */
	public static function stub( array $event, DateTimeZone $zone, int $now ): array {
		$day = self::day( $event, $zone, $now );

		return array(
			'at'      => $day,
			'weekday' => self::shown( 'D', $day ),
			'day'     => self::shown( 'j', $day ),
			'month'   => self::shown( 'M', $day ),
		);
	}

	/**
	 * Whether an event counts from its last day: one of more than a week, from its second day on. A Campus Connect of a whole
	 * semester would otherwise stand before everything else on every day of it.
	 *
	 * @param array $event The event.
	 * @param int   $now   Unix time.
	 * @return bool
	 */
	public static function by_last_day( array $event, int $now ): bool {
		$days = array() === $event['days'] ? ( $event['end'] - $event['start'] ) / DAY_IN_SECONDS : self::count( $event['days'][0], $event['days'][1] );

		return $days > self::WEEK && $now - $event['start'] >= DAY_IN_SECONDS;
	}

	/**
	 * The day an event stands under: its first, and while it is on today. One that is on here before its first day where it
	 * is, or after its last, has the nearest of its own days.
	 *
	 * @param array        $event The event.
	 * @param DateTimeZone $zone  The student's clock.
	 * @param int          $now   Unix time.
	 * @return string `Y-m-d`.
	 */
	private static function day( array $event, DateTimeZone $zone, int $now ): string {
		list( $from, $to ) = self::days( $event, $zone );
		$today             = (string) wp_date( 'Y-m-d', $now, $zone );

		if ( self::by_last_day( $event, $now ) ) {
			return $to;
		}

		if ( $today <= $from ) {
			return $from;
		}

		// An evening that goes on past midnight is one day, and that is the one before.
		return array() === $event['days'] || $today < $to ? $today : $to;
	}

	/**
	 * Until when an event of several days is on.
	 *
	 * @param string $day     The day it stands under, `Y-m-d`.
	 * @param string $to      Its last day, `Y-m-d`.
	 * @param int    $now     Unix time.
	 * @param bool   $weekday Whether its weekday is said.
	 * @return string
	 */
	private static function until( string $day, string $to, int $now, bool $weekday ): string {
		if ( $day === $to ) {
			return __( 'Last day', 'wpcredits-program-manager' );
		}

		/* translators: %s: a day, as "December 20": the last day of an event of several. */
		return sprintf( __( 'Until %s', 'wpcredits-program-manager' ), self::date( $to, $now, $weekday ) );
	}

	/**
	 * An event's first and last day. An evening that ends after midnight is one day; an event of half a day or more that
	 * reaches into another has both.
	 *
	 * @param array        $event The event.
	 * @param DateTimeZone $zone  The student's clock.
	 * @return array{0: string, 1: string} Each `Y-m-d`.
	 */
	private static function days( array $event, DateTimeZone $zone ): array {
		if ( array() !== $event['days'] ) {
			return $event['days'];
		}

		$from = (string) wp_date( 'Y-m-d', $event['start'], $zone );

		return array( $from, $event['end'] - $event['start'] >= DAY_IN_SECONDS / 2 ? (string) wp_date( 'Y-m-d', $event['end'], $zone ) : $from );
	}

	/**
	 * How many days two days hold, both counted.
	 *
	 * @param string $from `Y-m-d`.
	 * @param string $to   `Y-m-d`.
	 * @return int
	 */
	private static function count( string $from, string $to ): int {
		return 1 + intdiv( self::moment( $to ) - self::moment( $from ), DAY_IN_SECONDS );
	}

	/**
	 * Two days as one stretch: "April 9 to 11", "September 30 to October 1".
	 *
	 * @param string $from `Y-m-d`.
	 * @param string $to   `Y-m-d`.
	 * @param int    $now  Unix time.
	 * @return string
	 */
	private static function span( string $from, string $to, int $now ): string {
		if ( substr( $from, 0, 7 ) !== substr( $to, 0, 7 ) ) {
			return self::to( self::date( $from, $now, false ), self::date( $to, $now, false ) );
		}

		/* translators: The first day of several in one month, in a stretch such as "April 9 to 11". A date format, see https://www.php.net/manual/datetime.format.php. A language that says "9 to 11 April" has the month in the last day. */
		$first = _x( 'F j', 'first day of several in one month', 'wpcredits-program-manager' );
		$last  = self::has_year( $to, $now )
			/* translators: The last day of several in one month, with its year, in a stretch such as "April 9 to 11, 2028". A date format. */
			? _x( 'j, Y', 'last day of several in one month, with the year', 'wpcredits-program-manager' )
			/* translators: The last day of several in one month, in a stretch such as "April 9 to 11". A date format. */
			: _x( 'j', 'last day of several in one month', 'wpcredits-program-manager' );

		return self::to( self::shown( $first, $from ), self::shown( $last, $to ) );
	}

	/**
	 * A day, with its year when it is about a year ahead.
	 *
	 * @param string $day     `Y-m-d`.
	 * @param int    $now     Unix time.
	 * @param bool   $weekday Whether its weekday is said.
	 * @return string
	 */
	public static function date( string $day, int $now, bool $weekday ): string {
		if ( self::has_year( $day, $now ) ) {
			$format = $weekday
				/* translators: A date with its weekday and its year. A date format, see https://www.php.net/manual/datetime.format.php. */
				? _x( 'l, F j, Y', 'weekday, month, day and year', 'wpcredits-program-manager' )
				/* translators: A date with its year. A date format. */
				: _x( 'F j, Y', 'month, day and year', 'wpcredits-program-manager' );
		} else {
			$format = $weekday
				/* translators: A date with its weekday. A date format, see https://www.php.net/manual/datetime.format.php. */
				? _x( 'l, F j', 'weekday, month and day', 'wpcredits-program-manager' )
				/* translators: A date. A date format. */
				: _x( 'F j', 'month and day', 'wpcredits-program-manager' );
		}

		return self::shown( $format, $day );
	}

	/**
	 * Whether a day is so far ahead that its year is said.
	 *
	 * @param string $day `Y-m-d`.
	 * @param int    $now Unix time.
	 * @return bool
	 */
	private static function has_year( string $day, int $now ): bool {
		return self::moment( $day ) - $now > self::WITH_YEAR * DAY_IN_SECONDS;
	}

	/**
	 * A moment: its day, then its hour.
	 *
	 * @param int          $at   Unix time.
	 * @param DateTimeZone $zone The student's clock.
	 * @param int          $now  Unix time.
	 * @return string
	 */
	private static function hour( int $at, DateTimeZone $zone, int $now ): string {
		return sprintf(
			/* translators: 1: a day, as "Thursday, September 24", 2: a time. */
			__( '%1$s, %2$s', 'wpcredits-program-manager' ),
			self::date( (string) wp_date( 'Y-m-d', $at, $zone ), $now, true ),
			(string) wp_date( (string) get_option( 'time_format' ), $at, $zone )
		);
	}

	/**
	 * From one to the other.
	 *
	 * @param string $from A day or a time.
	 * @param string $to   A day or a time.
	 * @return string
	 */
	private static function to( string $from, string $to ): string {
		/* translators: 1: when an event begins, 2: when it ends: times, or days for an event of several days. */
		return sprintf( __( '%1$s to %2$s', 'wpcredits-program-manager' ), $from, $to );
	}

	/**
	 * A day in a date format, in the reader's language.
	 *
	 * @param string $format A date format.
	 * @param string $day    `Y-m-d`.
	 * @return string
	 */
	private static function shown( string $format, string $day ): string {
		return (string) wp_date( $format, self::moment( $day ), new DateTimeZone( 'UTC' ) );
	}

	/**
	 * A day as a moment in UTC, where every day has 24 hours.
	 *
	 * @param string $day `Y-m-d`.
	 * @return int Unix time.
	 */
	private static function moment( string $day ): int {
		return ( new DateTimeImmutable( $day . ' 00:00:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}
}
