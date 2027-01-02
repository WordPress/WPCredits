<?php
/**
 * The WordPress groups that still meet, read from one public file: the one behind the events dashboard of the WordPress
 * Community Team, which is made anew every night from Meetup.com and events.wordpress.org.
 *
 * **It is read by the events' booked task** (`WPCPM_Community_Events::HOOK`), after the events and apart from them: in an
 * option of its own, so that a failure here leaves them as they are, and the other way round. Once a day is enough, and a
 * try that failed is made again at the task's next turn.
 *
 * **The file also names the people who lead a group.** A group is taken apart field by field (`group()`), and only what the
 * page shows, or needs to choose by, is kept. Nothing else of it may reach the database or a log.
 *
 * **What comes back is a stranger's**, as with the events, and is checked the same way. A single group that is wrong is left
 * out. A file with many wrong ones, with far fewer groups than the last one, or that puts them in other places, has changed,
 * and one that is more than seven days old is no longer made: then the last good list stays, for seven days from its reading.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, checks and keeps the groups.
 */
final class WPCPM_Community_Groups {

	/** The groups, in an option that is not loaded with every page. */
	const OPTION = 'wpcpm_community_groups';

	/** The version of what the option holds. Anything else in it is no list. */
	const SHAPE = 1;

	/** The file, and how long after midnight in UTC a new one is there: it is made at about 03:15. */
	const SOURCE = 'https://wordpress.github.io/wp-events-dashboard/dashboard-report.json';
	const READY  = 4 * HOUR_IN_SECONDS;

	/** A group is active when it met in the last so many days. */
	const ACTIVE = 90;

	/** The services a group's page may be on. */
	const SERVICES = array( WPCPM_Community_Events::ON_WORDPRESS, WPCPM_Community_Events::ON_MEETUP );

	/** An answer is no good one when more than one group in so many is wrong, or when fewer than this part of the last list is left. */
	const WRONG = 10;
	const LEAST = 0.5;

	/** How many groups are kept at most, four times as many as there are. */
	const MOST = 1000;

	/** The countries the file writes in another way than the plugin. */
	const LANDS = array(
		'USA'       => 'United States',
		'DR Congo'  => 'Democratic Republic of the Congo',
		'Eswatini'  => 'Eswatini (Swaziland)',
		'Hong Kong' => 'Hong Kong / Macao',
		'NA'        => 'Namibia',
	);

	/** The words of a group's name that do not say which group it is, without accents. */
	const COMMON = array( 'wordpress', 'wp', 'meetup', 'meetups', 'group', 'groups', 'grupo', 'user', 'users', 'community', 'comunidad', 'comunidade', 'communaute', 'the', 'of', 'in', 'for', 'de', 'del' );

	/** What is kept of a group. */
	const KEPT = array( 'name', 'url', 'service', 'city', 'country', 'last', 'lat', 'lng' );

	/**
	 * Hook the reading to the events' task, after theirs.
	 */
	public static function init(): void {
		add_action( WPCPM_Community_Events::HOOK, array( __CLASS__, 'run' ), 20 );
	}

	/**
	 * Read the file, when there is a newer one than the last good answer.
	 */
	public static function run(): void {
		$began = WPCPM_Community_Events::now();
		$kept  = self::kept_in( get_option( self::OPTION, array() ) );

		// The last time it was 04:00 in UTC.
		if ( ! WPCPM_Community_Events::on() || $kept['at'] >= $began - ( $began - self::READY ) % DAY_IN_SECONDS ) {
			return;
		}

		$groups = self::checked( json_decode( WPCPM_Community_Events::get( self::SOURCE ), true ), $kept );

		if ( ! WPCPM_Community_Events::still_on() ) {
			return;
		}

		// This request's copy may be older than the row, and a save is measured against the copy.
		wp_cache_delete( self::OPTION, 'options' );
		$kept = self::kept_in( WPCPM_Community_Events::stored( self::OPTION ) );

		// Another reading ended well meanwhile.
		if ( $kept['at'] >= $began ) {
			return;
		}

		update_option(
			self::OPTION,
			array(
				'at'     => null === $groups ? $kept['at'] : WPCPM_Community_Events::now(),
				'failed' => null === $groups,
				'groups' => $groups ?? $kept['groups'],
			) + $kept,
			false
		);
	}

	/*
	 * --------------------------------------------------------------------
	 * Checking
	 * --------------------------------------------------------------------
	 */

	/**
	 * The active groups of an answer, each once.
	 *
	 * @param mixed $answer What came back, decoded.
	 * @param array $kept   What is kept of the last good one.
	 * @return array[]|null Null for no good answer.
	 */
	private static function checked( $answer, array $kept ): ?array {
		$rows   = $answer['meetups']['allGroups'] ?? null;
		$places = self::places( $answer['meetups']['map'] ?? null );
		$made   = $answer['dates']['meetups'] ?? null;

		// A file that nobody makes anew any more stays where it is, and says so only by its day.
		if ( ! self::is_day( $made ) || $made < gmdate( 'Y-m-d', WPCPM_Community_Events::now() - WPCPM_Community_Events::FRESH ) ) {
			return null;
		}

		if ( ! is_array( $rows ) || array() === $places ) {
			return null;
		}

		$groups = array();

		foreach ( $rows as $row ) {
			$group = is_array( $row ) ? self::group( $row, $places ) : null;

			if ( null !== $group ) {
				$groups[] = $group;
			}
		}

		if ( ( count( $rows ) - count( $groups ) ) * self::WRONG > count( $rows ) || self::is_displaced( $groups ) ) {
			return null;
		}

		$groups = self::active( self::placed( self::once( $groups ), $kept['groups'] ) );

		return array() === $groups || self::is_thin( $groups, $kept ) ? null : $groups;
	}

	/**
	 * The places of the file's map, which is flat: every degree is as wide as any other.
	 *
	 * @param mixed $map The map: its size, and for each group its point and its number.
	 * @return array<string, float[]> Latitude and longitude, by the group's number. Empty for anything that is no such map.
	 */
	private static function places( $map ): array {
		$width  = $map['w'] ?? null;
		$height = $map['h'] ?? null;
		$points = $map['points'] ?? null;
		$places = array();

		if ( ! is_array( $points ) || ! self::is_number( $width ) || ! self::is_number( $height ) || $width <= 0 || $height <= 0 ) {
			return array();
		}

		foreach ( $points as $point ) {
			$id = is_array( $point ) ? ( $point[3] ?? null ) : null;

			if ( ( ! is_int( $id ) && ! is_string( $id ) ) || ! self::is_number( $point[0] ?? null ) || ! self::is_number( $point[1] ?? null ) ) {
				continue;
			}

			$at = WPCPM_Community_Events::coordinates(
				array(
					'latitude'  => 90 - $point[1] / $height * 180,
					'longitude' => $point[0] / $width * 360 - 180,
				)
			);

			// Three digits are a hundred meters, more than the map knows.
			if ( null !== $at[0] && null !== $at[1] ) {
				$places[ (string) $id ] = array( round( $at[0], 3 ), round( $at[1], 3 ) );
			}
		}

		return $places;
	}

	/**
	 * Whether something is a number one can count with.
	 *
	 * @param mixed $value What the answer has.
	 * @return bool
	 */
	private static function is_number( $value ): bool {
		return is_int( $value ) || ( is_float( $value ) && is_finite( $value ) );
	}

	/**
	 * One group of the file, checked. Nothing else of the row is looked at.
	 *
	 * @param array $row    A group, as the answer has it.
	 * @param array $places `places()`.
	 * @return array|null What is kept of it, and what it is chosen by; null for one that is wrong: without a name, without an
	 *                    address a student may be sent to, with a last day that makes no sense, or without one of the fields
	 *                    it is chosen by. '' is no last day, which a group has that never met, and no city or country.
	 */
	private static function group( array $row, array $places ): ?array {
		$name    = WPCPM_Community_Events::text( $row['group'] ?? null, WPCPM_Community_Events::PLACE_LETTERS );
		$url     = WPCPM_Community_Events::url( $row['url'] ?? null );
		$service = self::is_person( $url ) ? '' : WPCPM_Community_Events::service( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$last    = $row['last'] ?? null;
		$land    = $row['country'] ?? null;
		$city    = $row['city'] ?? null;
		$met     = $row['inPerson365'] ?? null;
		$online  = $row['online365'] ?? null;

		if ( '' === $name || ! in_array( $service, self::SERVICES, true ) || ! self::is_day( $last ) || ! is_string( $land ) || ! is_string( $city ) || ! is_int( $met ) || ! is_int( $online ) ) {
			return null;
		}

		// "Indonesia · Online" is a country and a way to meet.
		$land = trim( explode( '·', WPCPM_Community_Events::text( $land, WPCPM_Community_Events::PLACE_LETTERS ) )[0] );
		$id   = $row['id'] ?? null;
		$at   = is_int( $id ) || is_string( $id ) ? ( $places[ (string) $id ] ?? null ) : null;
		$city = WPCPM_Community_Events::text( $city, WPCPM_Community_Events::PLACE_LETTERS );

		return array(
			'name'    => $name,
			'url'     => $url,
			'service' => $service,
			'city'    => $city,
			'country' => WPCPM_Community_Events::code_of( self::LANDS[ $land ] ?? $land ),
			'last'    => $last,
			'lat'     => $at[0] ?? null,
			'lng'     => $at[1] ?? null,
			'land'    => WPCPM_Community_Events::folded( $land ),
			'town'    => WPCPM_Community_Events::folded( $city ),
			'words'   => self::words( $name, $city ),
			'met'     => $met,
			'online'  => $online,
		);
	}

	/**
	 * Whether an address is the page of a person. Those of the people who lead a group are on the same host as the groups.
	 *
	 * @param string $url The address.
	 * @return bool
	 */
	private static function is_person( string $url ): bool {
		return false !== stripos( (string) wp_parse_url( $url, PHP_URL_PATH ), '/members/' );
	}

	/**
	 * Whether a day is one: of the calendar and not still to come, or '' for none. Where the day has already changed a group can
	 * have met tomorrow.
	 *
	 * @param mixed $value What the answer has.
	 * @return bool
	 */
	private static function is_day( $value ): bool {
		if ( '' === $value ) {
			return true;
		}

		return is_string( $value )
			&& 1 === preg_match( '/^(\d{4})-(\d\d)-(\d\d)\z/', $value, $m )
			&& checkdate( (int) $m[2], (int) $m[3], (int) $m[1] )
			&& $value <= gmdate( 'Y-m-d', WPCPM_Community_Events::now() + DAY_IN_SECONDS );
	}

	/**
	 * Whether the places of an answer are not those of its cities: most groups in a city whose place the site knows are not
	 * near it. The map is then drawn in another way, and every distance would be wrong.
	 *
	 * @param array[] $groups The groups.
	 * @return bool
	 */
	private static function is_displaced( array $groups ): bool {
		$near = 0;
		$far  = 0;

		foreach ( $groups as $group ) {
			$apart = WPCPM_Community_Events_List::apart( $group, self::city_of( $group ) );

			if ( INF !== $apart ) {
				$apart <= WPCPM_Community_Events_List::NEAR_KM ? ++$near : ++$far;
			}
		}

		return $far > $near;
	}

	/**
	 * Whether far fewer groups are left than in the last good list, or far fewer with a place, while that list may still be
	 * shown. After that, what there is is better than nothing.
	 *
	 * @param array[] $groups The groups.
	 * @param array   $kept   What is kept of the last good answer.
	 * @return bool
	 */
	private static function is_thin( array $groups, array $kept ): bool {
		$placed = static function ( array $some ): int {
			return count( array_filter( array_column( $some, 'lat' ), 'is_float' ) );
		};

		return self::is_fresh( $kept )
			&& ( count( $groups ) < self::LEAST * count( $kept['groups'] ) || $placed( $groups ) < self::LEAST * $placed( $kept['groups'] ) );
	}

	/*
	 * --------------------------------------------------------------------
	 * Which groups, and where
	 * --------------------------------------------------------------------
	 */

	/**
	 * The groups, each once. One that moves from Meetup.com to WordPress.org is on both for a while: the WordPress.org one
	 * stays, for it needs no second account, with the other one's place if it has none, the later of the two last days and what
	 * either of them did. Which one it was is told by `likeness()`; when two fit equally well nobody knows, and all stay.
	 *
	 * @param array[] $groups The groups.
	 * @return array[]
	 */
	private static function once( array $groups ): array {
		$old = array_filter(
			$groups,
			static function ( array $group ): bool {
				return WPCPM_Community_Events::ON_MEETUP === $group['service'];
			}
		);

		foreach ( array_diff_key( $groups, $old ) as $key => $group ) {
			$best  = 0;
			$twins = array();

			foreach ( $old as $at => $other ) {
				$like = self::likeness( $group, $other );

				if ( $like > $best ) {
					$best  = $like;
					$twins = array();
				}

				if ( $like > 0 && $like === $best ) {
					$twins[] = $at;
				}
			}

			if ( 1 !== count( $twins ) ) {
				continue;
			}

			$twin = $old[ $twins[0] ];

			$groups[ $key ] = array(
				'last'   => max( $group['last'], $twin['last'] ),
				'lat'    => $group['lat'] ?? $twin['lat'],
				'lng'    => $group['lng'] ?? $twin['lng'],
				'met'    => $group['met'] + $twin['met'],
				'online' => $group['online'] + $twin['online'],
			) + $group;

			unset( $groups[ $twins[0] ], $old[ $twins[0] ] );
		}

		// One address is one group.
		$once = array();

		foreach ( $groups as $group ) {
			$once += array( strtolower( rtrim( $group['url'], '/' ) ) => $group );
		}

		return array_values( $once );
	}

	/**
	 * How much two groups look like one that moved. Only within one country; then, from the surest: the same name in the same
	 * city, the same name with the city written in another way, one name that holds the other in the same city, and the same
	 * city with the same last day, for a name that was translated. A name is its words without those every group has.
	 *
	 * @param array $a A group.
	 * @param array $b Another.
	 * @return int 0 for two groups.
	 */
	private static function likeness( array $a, array $b ): int {
		if ( $a['land'] !== $b['land'] || '' === $a['land'] ) {
			return 0;
		}

		$here = '' !== $a['town'] && $a['town'] === $b['town'];

		if ( $a['words'] === $b['words'] && array() !== $a['words'] ) {
			return $here ? 4 : 3;
		}

		if ( ! $here ) {
			return 0;
		}

		if ( array() === array_diff( $a['words'], $b['words'] ) || array() === array_diff( $b['words'], $a['words'] ) ) {
			return 2;
		}

		return $a['last'] === $b['last'] ? 1 : 0;
	}

	/**
	 * The words of a name that say which group it is; its city's when there are none, as in "WordPress Meetup Group".
	 *
	 * @param string $name The group's name.
	 * @param string $city Its city.
	 * @return string[] In one order, each once.
	 */
	private static function words( string $name, string $city ): array {
		$split = static function ( string $text ): array {
			return (array) preg_split( '/[^\p{L}\p{N}]+/u', WPCPM_Community_Events::folded( $text ), -1, PREG_SPLIT_NO_EMPTY );
		};
		$words = array_diff( $split( $name ), self::COMMON );
		$words = array_unique( array() === $words ? $split( $city ) : $words );

		sort( $words );

		return $words;
	}

	/**
	 * The groups with a place for those the file's map does not have: their city's, as the site knows it, that of another group
	 * there, or the one the last good list had there. Most places came with the Meetup.com page a group has left since.
	 *
	 * @param array[] $groups The groups, the ones that no longer meet too.
	 * @param array[] $before Those of the last good list, as kept.
	 * @return array[]
	 */
	private static function placed( array $groups, array $before ): array {
		$cities = array();
		$place  = array_flip( array( 'lat', 'lng' ) );

		foreach ( $groups as $group ) {
			if ( null !== $group['lat'] && '' !== $group['town'] && '' !== $group['land'] ) {
				$cities += array( $group['town'] . '|' . $group['land'] => array_intersect_key( $group, $place ) );
			}
		}

		// A country's code is in capitals, and the names above are not.
		foreach ( $before as $group ) {
			if ( '' !== $group['city'] && '' !== $group['country'] ) {
				$cities += array( WPCPM_Community_Events::folded( $group['city'] ) . '|' . $group['country'] => array_intersect_key( $group, $place ) );
			}
		}

		foreach ( $groups as $key => $group ) {
			if ( null === $group['lat'] ) {
				$city           = self::city_of( $group );
				$groups[ $key ] = ( null === $city['lat'] ? ( $cities[ $group['town'] . '|' . $group['land'] ] ?? $cities[ $group['town'] . '|' . $group['country'] ] ?? array() ) : $city ) + $group;
			}
		}

		return $groups;
	}

	/**
	 * Where a group's city is, when the site's list of cities has it.
	 *
	 * @param array $group A group.
	 * @return array{lat: float|null, lng: float|null}
	 */
	private static function city_of( array $group ): array {
		return WPCPM_Community_Events_List::place_of( $group['city'], WPCPM_Community_Events::name_of( $group['country'] ) );
	}

	/**
	 * The groups a student could go to, with what is kept of each: those that are active, but for the ones that only met
	 * online in the last year, and the ones of which neither the place nor the country is known. Of very many, those that met
	 * last.
	 *
	 * @param array[] $groups The groups.
	 * @return array[]
	 */
	private static function active( array $groups ): array {
		$active = array();

		foreach ( $groups as $group ) {
			$somewhere = null !== $group['lat'] || '' !== $group['country'];

			if ( $somewhere && self::is_active( $group, WPCPM_Community_Events::now() ) && ( $group['met'] > 0 || 0 === $group['online'] ) ) {
				$active[] = array_intersect_key( $group, array_flip( self::KEPT ) );
			}
		}

		if ( count( $active ) > self::MOST ) {
			array_multisort( array_column( $active, 'last' ), SORT_DESC, $active );
		}

		return array_slice( $active, 0, self::MOST );
	}

	/**
	 * Whether a group still meets: it did in the last ninety days.
	 *
	 * @param array $group A group, as kept.
	 * @param int   $now   Unix time.
	 * @return bool
	 */
	public static function is_active( array $group, int $now ): bool {
		return $group['last'] >= gmdate( 'Y-m-d', $now - self::ACTIVE * DAY_IN_SECONDS );
	}

	/*
	 * --------------------------------------------------------------------
	 * What is kept
	 * --------------------------------------------------------------------
	 */

	/**
	 * What the option holds, or an empty record.
	 *
	 * @param mixed $kept What was read of the option.
	 * @return array{v: int, at: int, failed: bool, groups: array[]}
	 */
	private static function kept_in( $kept ): array {
		if ( is_array( $kept ) && self::SHAPE === ( $kept['v'] ?? 0 ) && is_array( $kept['groups'] ?? null ) ) {
			return $kept;
		}

		return array(
			'v'      => self::SHAPE,
			'at'     => 0,
			'failed' => false,
			'groups' => array(),
		);
	}

	/**
	 * Whether a list may be shown: it was read in the last seven days.
	 *
	 * @param array $kept `kept_in()`.
	 * @return bool
	 */
	private static function is_fresh( array $kept ): bool {
		return $kept['at'] > WPCPM_Community_Events::now() - WPCPM_Community_Events::FRESH;
	}

	/**
	 * The groups that may be shown. One that has not met for ninety days since the reading may still be among them.
	 *
	 * @return array[]|null Null while there is no list read in the last seven days.
	 */
	public static function groups(): ?array {
		$kept = self::kept_in( get_option( self::OPTION, array() ) );

		return self::is_fresh( $kept ) ? $kept['groups'] : null;
	}

	/**
	 * How the readings went, for Administrators, in the shape `WPCPM_Community_Events::record()` has for the lists of events.
	 *
	 * @param int $on_since When the events were switched on, or the plugin activated again.
	 * @return array{name: string, at: int, failed: bool, late: bool, count: int} Late after two days without a good answer,
	 *               also when no reading ever ended: one that the host cuts short writes nothing.
	 */
	public static function record( int $on_since ): array {
		$kept  = self::kept_in( get_option( self::OPTION, array() ) );
		$now   = WPCPM_Community_Events::now();
		$count = 0;

		foreach ( $kept['groups'] as $group ) {
			$count += self::is_active( $group, $now ) ? 1 : 0;
		}

		return array(
			'name'   => __( 'WordPress groups', 'wpcredits-program-manager' ),
			'at'     => $kept['at'],
			'failed' => $kept['failed'],
			'late'   => max( $on_since, $kept['at'] ) < $now - WPCPM_Community_Events::LATE,
			'count'  => $count,
		);
	}
}
