<?php
/**
 * Which of the kept community events one student sees, and where: near the school, in its country, among the WordCamps, or
 * online; and which WordPress groups.
 *
 * It reads what `WPCPM_Community_Events` and `WPCPM_Community_Groups` keep and asks nothing outside the site. Where the
 * school is comes from its record; where a city is, from the places the public stats page has
 * (`WPCPM_Program_Stats::coords()`).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorts the events into the sections.
 */
final class WPCPM_Community_Events_List {

	/** How far from the school's city "near" goes, in kilometers. */
	const NEAR_KM = 100;

	/** How many WordPress groups a student is shown at most. */
	const GROUPS = 6;

	/** The Earth's radius, in kilometers. */
	const EARTH_KM = 6371;

	/**
	 * The list of cities with their places: a file, and hundreds of events can ask for it in one page.
	 *
	 * @var array<string, array>|null
	 */
	private static $cities = null;

	/**
	 * Where a student's school is.
	 *
	 * @param int $student_id The student's account.
	 * @return array{code: string, country: string, city: string, lat: float|null, lng: float|null} The country's code and
	 *               name, '' when it is not known; the city; and its place, null when the list of cities does not have it.
	 */
	public static function where_of( int $student_id ): array {
		$school = WPCPM_Student_Flags::school_of( $student_id );
		$row    = '' === $school ? null : WPCPM_Institutions_Index::row( $school );
		$row    = is_array( $row ) ? $row : array();
		$named  = trim( (string) ( $row['country_name'] ?? '' ) );
		$code   = WPCPM_Community_Events::code_of( $named );
		$city   = trim( (string) ( $row['city'] ?? '' ) );

		return array(
			'code'    => $code,
			'country' => WPCPM_Community_Events::name_of( $code ),
			'city'    => $city,
		) + self::place_of( $city, $named );
	}

	/**
	 * Where a city is, when the list of cities has it.
	 *
	 * @param string $city    The city.
	 * @param string $country Its country.
	 * @return array{lat: float|null, lng: float|null}
	 */
	public static function place_of( string $city, string $country ): array {
		self::$cities = self::$cities ?? WPCPM_Program_Stats::coords();

		$place = self::$cities[ WPCPM_Program_Stats::city_key( $city, $country ) ] ?? null;
		$known = is_array( $place ) && is_numeric( $place['lat'] ?? null ) && is_numeric( $place['lng'] ?? null );

		return array(
			'lat' => $known ? (float) $place['lat'] : null,
			'lng' => $known ? (float) $place['lng'] : null,
		);
	}

	/**
	 * The events in their sections, the soonest first. An online event is for everybody, whatever country its group is in.
	 * One that is neither near nor in the school's country is left out, unless it is a WordCamp: those of the whole world
	 * have a section, and one that is near or in the country is there as well.
	 *
	 * @param array        $lists `WPCPM_Community_Events::lists()`.
	 * @param array[]|null $camps `WPCPM_Community_Events::camps()`.
	 * @param array        $where `where_of()`.
	 * @param int          $now   Unix time.
	 * @return array{near: array[], country: array[], camps: array[], online: array[]} Each event as kept.
	 */
	public static function sections( array $lists, ?array $camps, array $where, int $now ): array {
		$sections = array(
			'near'    => array(),
			'country' => array(),
			'camps'   => array(),
			'online'  => array(),
		);

		foreach ( self::in_order( self::once( $lists, $camps ?? array(), $now ), $now ) as $event ) {
			if ( $event['online'] ) {
				$sections['online'][] = $event;
			} elseif ( self::apart( $event, $where ) <= self::NEAR_KM ) {
				$sections['near'][] = $event;
			} elseif ( '' !== $where['code'] && $event['country'] === $where['code'] ) {
				$sections['country'][] = $event;
			}

			if ( '' !== WPCPM_Community_Events::camp_of( $event ) ) {
				$sections['camps'][] = $event;
			}
		}

		return $sections;
	}

	/**
	 * Events with the soonest first, so those that are on now before what begins later today. One of weeks that has begun
	 * counts from its last day.
	 *
	 * @param array[] $events Each with `title`, `url`, `start`, `end` and `days`.
	 * @param int     $now    Unix time.
	 * @return array[]
	 */
	public static function in_order( array $events, int $now ): array {
		$counts = static function ( array $event ) use ( $now ): array {
			return array( $event[ WPCPM_Community_Events_When::by_last_day( $event, $now ) ? 'end' : 'start' ], $event['title'], $event['url'] );
		};

		usort(
			$events,
			static function ( array $a, array $b ) use ( $counts ): int {
				return $counts( $a ) <=> $counts( $b );
			}
		);

		return $events;
	}

	/**
	 * The events of every list that are still ahead, each once. The same event can be on two lists or on two services, as
	 * while groups move from Meetup.com: one name on one day. Of two such the one with the better link stays (`rank()`),
	 * with the other one's place when it has none. Two far apart only share a name, and so do two in two countries when one
	 * has no place on the map.
	 *
	 * @param array   $lists `WPCPM_Community_Events::lists()`.
	 * @param array[] $camps The WordCamps.
	 * @param int     $now   Unix time.
	 * @return array[]
	 */
	private static function once( array $lists, array $camps, int $now ): array {
		$events = array();
		$twins  = array();
		$all    = array_column( $lists, 'events' );
		$all[]  = $camps;

		foreach ( array_merge( ...$all ) as $event ) {
			if ( WPCPM_Community_Events::is_over( $event, $now ) ) {
				continue;
			}

			$comma = strrpos( $event['place'], ',' );

			// The list of WordCamps names a city and no place on the map.
			if ( null === $event['lat'] && false !== $comma ) {
				$event = self::place_of( substr( $event['place'], 0, $comma ), WPCPM_Community_Events::name_of( $event['country'] ) ) + $event;
			}

			// An address with whole days is one event; one with hours can be a series.
			$events += array( rtrim( $event['url'], '/' ) . '|' . ( array() === $event['days'] ? $event['start'] : '' ) => $event );
		}

		uasort(
			$events,
			static function ( array $a, array $b ): int {
				return self::rank( $a ) <=> self::rank( $b );
			}
		);

		foreach ( $events as $key => $event ) {
			$name = mb_strtolower( (string) preg_replace( '/\s+/u', '', $event['title'] ), 'UTF-8' ) . '|' . $event['day'];

			foreach ( $twins[ $name ] ?? array() as $better ) {
				$apart = self::apart( $event, $events[ $better ] );
				$same  = INF === $apart ? $event['country'] === $events[ $better ]['country'] : $apart <= self::NEAR_KM;

				if ( $same && self::rank( $events[ $better ] ) < self::rank( $event ) ) {
					if ( null === $events[ $better ]['lat'] ) {
						$events[ $better ]['lat'] = $event['lat'];
						$events[ $better ]['lng'] = $event['lng'];
					}

					unset( $events[ $key ] );
					continue 2;
				}
			}

			$twins[ $name ][] = $key;
		}

		return array_values( $events );
	}

	/**
	 * Which of two entries of one event stays, the lower one: a WordCamp's own site, with a place on the map before one
	 * without; then the group's page on WordPress.org, for it needs no second account; Meetup.com last.
	 *
	 * @param array $event An event, as kept.
	 * @return int
	 */
	private static function rank( array $event ): int {
		if ( WPCPM_Community_Events::ON_PAGE === $event['service'] ) {
			return null === $event['lat'] ? 1 : 0;
		}

		return WPCPM_Community_Events::ON_MEETUP === $event['service'] ? 3 : 2;
	}

	/**
	 * The WordPress groups a student is shown: those near the school, the nearest first; when none is, those of its country,
	 * the one that met last first. Only groups that still meet.
	 *
	 * @param array[]|null $groups `WPCPM_Community_Groups::groups()`.
	 * @param array        $where  `where_of()`.
	 * @param int          $now    Unix time.
	 * @return array{near: bool, groups: array[]} Whether they are near, and at most six, each as kept.
	 */
	public static function groups( ?array $groups, array $where, int $now ): array {
		$near    = array();
		$country = array();
		$city    = WPCPM_Community_Events::folded( $where['city'] );

		foreach ( $groups ?? array() as $group ) {
			if ( ! WPCPM_Community_Groups::is_active( $group, $now ) ) {
				continue;
			}

			$home  = '' !== $where['code'] && $group['country'] === $where['code'];
			$apart = self::apart( $group, $where );

			// One whose place nobody knows is near only in the school's own city.
			if ( null === $group['lat'] && null !== $where['lat'] && $home && '' !== $city && WPCPM_Community_Events::folded( $group['city'] ) === $city ) {
				$apart = 0.0;
			}

			if ( $apart <= self::NEAR_KM ) {
				$near[] = array( (int) round( $apart ), $group );
			} elseif ( $home ) {
				$country[] = array( 0, $group );
			}
		}

		$found = array() === $near ? $country : $near;

		usort(
			$found,
			static function ( array $a, array $b ): int {
				return array( $a[0], $b[1]['last'], $a[1]['name'] ) <=> array( $b[0], $a[1]['last'], $b[1]['name'] );
			}
		);

		return array(
			'near'   => array() !== $near,
			'groups' => array_column( array_slice( $found, 0, self::GROUPS ), 1 ),
		);
	}

	/**
	 * How far two places are from each other, over the globe.
	 *
	 * @param array $a Anything with `lat` and `lng`.
	 * @param array $b The same.
	 * @return float Kilometers; INF when one of them has no place.
	 */
	public static function apart( array $a, array $b ): float {
		if ( null === $a['lat'] || null === $a['lng'] || null === $b['lat'] || null === $b['lng'] ) {
			return INF;
		}

		$up     = deg2rad( $b['lat'] - $a['lat'] );
		$across = deg2rad( $b['lng'] - $a['lng'] );
		$part   = sin( $up / 2 ) ** 2 + cos( deg2rad( $a['lat'] ) ) * cos( deg2rad( $b['lat'] ) ) * sin( $across / 2 ) ** 2;

		return 2 * self::EARTH_KM * asin( min( 1.0, sqrt( $part ) ) );
	}
}
