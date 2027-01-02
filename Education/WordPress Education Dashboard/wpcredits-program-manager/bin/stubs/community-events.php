<?php
/**
 * Invented answers in the shape WordPress.org's list of events has, for the suites of the community events.
 *
 * No event, group or city here is real: the addresses are on the hosts the reader takes, with paths that name examples.
 *
 * @package WPCreditsProgramManager
 */

/**
 * One event as the list carries it.
 *
 * @param array  $over What to change; `location` is merged into the event's own.
 * @param string $zone The zone its local times are in.
 * @return array
 */
function ce_event( array $over = array(), string $zone = 'Europe/Warsaw' ): array {
	$start = (int) ( $over['start'] ?? 1800000000 );
	$hours = (float) ( $over['hours'] ?? 2 );
	$end   = $start + (int) ( $hours * 3600 );
	$clock = new DateTimeZone( $zone );
	$place = (array) ( $over['location'] ?? array() );
	unset( $over['start'], $over['hours'], $over['location'] );

	return $over + array(
		'type'                 => 'meetup',
		'title'                => 'Example evening',
		'url'                  => 'https://events.wordpress.org/group/example-city/event/example-evening/',
		'meetup'               => 'WordPress Example City',
		'meetup_url'           => 'https://events.wordpress.org/group/example-city/',
		'date'                 => ( new DateTime( '@' . $start ) )->setTimezone( $clock )->format( 'Y-m-d H:i:s' ),
		'end_date'             => ( new DateTime( '@' . $end ) )->setTimezone( $clock )->format( 'Y-m-d H:i:s' ),
		'start_unix_timestamp' => $start,
		'end_unix_timestamp'   => $end,
		'location'             => $place + array(
			'location'  => 'Example City, Example Country',
			'country'   => 'pl',
			'latitude'  => 52.0,
			'longitude' => 21.0,
		),
	);
}

/**
 * A whole-day event, as the list carries a WordCamp: its first and last day at midnight.
 *
 * @param string $first The first day, `Y-m-d`.
 * @param string $last  The last day, `Y-m-d`.
 * @param array  $over  As `ce_event()` takes it.
 * @param string $zone  The zone its days are in.
 * @return array
 */
function ce_camp( string $first, string $last, array $over = array(), string $zone = 'Europe/Warsaw' ): array {
	$clock = new DateTimeZone( $zone );

	return ce_event(
		$over + array(
			'type'                 => 'wordcamp',
			'title'                => 'WordCamp Example',
			'url'                  => 'https://example.wordcamp.org/2027/',
			'meetup'               => '',
			'meetup_url'           => '',
			'date'                 => $first . ' 00:00:00',
			'end_date'             => $last . ' 00:00:00',
			'start_unix_timestamp' => ( new DateTime( $first . ' 00:00:00', $clock ) )->getTimestamp(),
			'end_unix_timestamp'   => ( new DateTime( $last . ' 00:00:00', $clock ) )->getTimestamp(),
		),
		$zone
	);
}

/**
 * A whole answer.
 *
 * @param array[] $events  Its events.
 * @param string  $country The country asked for.
 * @return string JSON.
 */
function ce_answer( array $events, string $country = 'PL' ): string {
	return (string) json_encode(
		array(
			'sandboxed' => false,
			'error'     => null,
			'location'  => array( 'country' => $country ),
			'events'    => $events,
		)
	);
}

/**
 * One WordCamp as central.wordcamp.org's list carries it, with the people that list names beside it. They are invented,
 * and nothing of them may be kept.
 *
 * @param string $title Its title.
 * @param string $first Its first day, `Y-m-d`.
 * @param string $last  Its last day, or '' as the list has for one day.
 * @param array  $over  What to change; null takes a field away.
 * @return array
 */
function ce_wordcamp( string $title = 'WordCamp Example 2027', string $first = '2027-02-13', string $last = '2027-02-14', array $over = array() ): array {
	$at = static function ( string $day ): string {
		return '' === $day ? '' : (string) gmmktime( 0, 0, 0, (int) substr( $day, 5, 2 ), (int) substr( $day, 8, 2 ), (int) substr( $day, 0, 4 ) );
	};

	return array_filter(
		$over + array(
			'id'                              => 4711,
			'slug'                            => 'example-slug',
			'title'                           => array( 'rendered' => $title ),
			'Start Date (YYYY-mm-dd)'         => $at( $first ),
			'End Date (YYYY-mm-dd)'           => $at( $last ),
			'Event Timezone'                  => 'Europe/Warsaw',
			'Location'                        => 'Example City, Poland',
			'URL'                             => 'https://example.wordcamp.org/2027/',
			'Virtual event only'              => '',
			'Hide from Event Feeds'           => '',
			'Organizer Name'                  => 'Organizer Person',
			'WordPress.org Username'          => 'organizer-account',
			'Email Address'                   => 'organizer@example.test',
			'Telephone'                       => '+00 000 111 222',
			'Mailing Address'                 => 'Organizer Street 1',
			'Budget Wrangler Name'            => 'Wrangler Person',
			'_venue_street_name'              => 'Venue Street',
			'Number of Anticipated Attendees' => '150',
		),
		static function ( $value ): bool {
			return null !== $value;
		}
	);
}

/**
 * One WordPress group as the Community Team's dashboard of events has it, with the people that list names beside it. They
 * are invented, and nothing of them may be kept.
 *
 * @param string $name Its name.
 * @param string $last The day it last met, `Y-m-d`, or ''.
 * @param array  $over What to change; null takes a field away. `at`, a latitude and a longitude, is where the answer's map
 *                     has it, and null there is a group the map does not have.
 * @return array
 */
function cg_group( string $name = 'Example City WordPress Meetup', string $last = '2027-01-10', array $over = array() ): array {
	static $id = 4711000;
	++$id;

	return array_filter(
		$over + array(
			'id'           => $id,
			'group'        => $name,
			'city'         => 'Example City',
			'country'      => 'Poland',
			'url'          => 'https://www.meetup.com/example-' . $id . '/',
			'last'         => $last,
			'lastInPerson' => $last,
			'inPerson365'  => 6,
			'online365'    => 0,
			'members'      => 98765,
			'leaders'      => array( 'Leader Person', array( 'name' => 'Second Leader', 'url' => 'https://www.meetup.com/members/leader-account/' ) ),
			'cat'          => 'example-category',
			'since'        => '2011-11-11',
			'at'           => array( 52.0, 21.0 ),
		),
		static function ( $value, $field ): bool {
			return null !== $value || 'at' === $field;
		},
		ARRAY_FILTER_USE_BOTH
	);
}

/**
 * A group that is on events.wordpress.org, as the same list has it: no people, and no place on the map.
 *
 * @param string $name Its name.
 * @param string $last The day it last met, `Y-m-d`, or ''.
 * @param array  $over As `cg_group()` takes it.
 * @return array
 */
function cg_moved( string $name = 'WordPress Example City', string $last = '2027-01-10', array $over = array() ): array {
	static $n = 0;
	++$n;

	return cg_group(
		$name,
		$last,
		$over + array(
			'id'      => 'gp:example-' . $n,
			'url'     => 'https://events.wordpress.org/group/example-' . $n . '/',
			'source'  => 'gatherpress',
			'members' => null,
			'leaders' => null,
			'at'      => null,
		)
	);
}

/**
 * The whole file of that dashboard, as far as it is read: the groups, and the map that has their places.
 *
 * @param array  $groups What `cg_group()` and `cg_moved()` give, or anything else.
 * @param array  $map    What to change in the map.
 * @param string $day    The day the file says it was made, `Y-m-d`.
 * @return string JSON.
 */
function cg_answer( array $groups, array $map = array(), string $day = '2027-01-15' ): string {
	$points = array();

	foreach ( $groups as $key => $group ) {
		if ( is_array( $group ) && isset( $group['at'] ) ) {
			$points[] = array( ( $group['at'][1] + 180 ) / 360 * 1000, ( 90 - $group['at'][0] ) / 180 * 500, 'active', $group['id'] );
		}
		if ( is_array( $group ) ) {
			unset( $groups[ $key ]['at'] );
		}
	}

	return (string) json_encode(
		array(
			'dates'   => array( 'meetups' => $day ),
			'meetups' => array(
				'organizers' => array( array( 'name' => 'Leader Person' ) ),
				'allGroups'  => array_values( $groups ),
				'map'        => $map + array(
					'w'      => 1000,
					'h'      => 500,
					'points' => $points,
				),
			),
		)
	);
}
