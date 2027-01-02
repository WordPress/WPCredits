<?php
/**
 * The events of the WordPress community, read from two public lists: WordPress.org's own, which WordPress's dashboard shows
 * under "WordPress Events and News", and the WordCamps of the whole world, which central.wordcamp.org keeps.
 *
 * **It reads by a booked task, never while a page is drawn.** Twice a day it asks the first list once for each country that
 * has current students, and the second list once. A question holds a country's code and nothing about anybody, and no page
 * waits for an answer.
 *
 * **What comes back is a stranger's.** Each event is checked field by field (`event()`, `camp()`), its title is made plain
 * text, and it is taken only when its link is `https` and on a host of `HOSTS`. The second list also names the people
 * behind a WordCamp: only the fields of `CAMP_FIELDS` are asked for, and nothing else of it is read, kept or logged.
 *
 * **A reading that fails changes nothing.** Each list keeps its last good answer until the next good one, and a failure of
 * one list never touches another. A list older than `FRESH` is not shown any more.
 *
 * **An event that has begun stays until its last day is over** (`with_begun()`): WordPress.org's list stops naming it a day
 * after its start.
 *
 * While the setting `community_events_enabled` is off nothing is asked, booked or kept.
 *
 * The groups that hold the events are read in the same task by a class of their own, `WPCPM_Community_Groups`.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, checks and keeps the lists.
 */
final class WPCPM_Community_Events {

	/** The setting that switches the events on. */
	const SETTING = 'community_events_enabled';

	/** The lists, by country, in one option that is not loaded with every page. */
	const OPTION = 'wpcpm_community_events';

	/** The version of what the option holds. Anything else in it is no list. */
	const SHAPE = 1;

	/** The booked task. */
	const HOOK = 'wpcpm_community_events_read';

	/** WordPress.org's list, and the list of WordCamps. */
	const SOURCE = 'https://api.wordpress.org/events/1.0/';
	const CAMPS  = 'https://central.wordcamp.org/wp-json/wp/v2/wordcamps';

	/** What is asked of a WordCamp, and all that is read of it. */
	const CAMP_FIELDS = array( 'title', 'Start Date (YYYY-mm-dd)', 'End Date (YYYY-mm-dd)', 'Location', 'URL', 'Event Timezone', 'Virtual event only', 'Hide from Event Feeds' );

	/** Where a student finds every WordPress group, for when there is no list or no event. */
	const GROUPS = 'https://events.wordpress.org/group/';

	/** How many events to ask for: the most the list gives for one question. */
	const NUMBER = 100;

	/** How long one question may take, in seconds, and how large an answer may be, in bytes. */
	const TIMEOUT = 8;
	const BYTES   = 1048576;

	/** A reading stops after this many seconds, and after this many questions in a row without a good answer. */
	const LONGEST = 60;
	const MISSES  = 3;

	/** For how long a list is shown after its reading, and after how long without one somebody has to look. */
	const FRESH = WEEK_IN_SECONDS;
	const LATE  = 2 * DAY_IN_SECONDS;

	/** What a student does on an event's page: signs up with one account or the other, or reads it. */
	const ON_WORDPRESS = 'wordpress';
	const ON_MEETUP    = 'meetup';
	const ON_PAGE      = 'page';

	/**
	 * The one list of hosts an event's link may be on, each with its service. One that begins with a dot stands for the
	 * sites under it. Campus Connect is on events.wordpress.org.
	 */
	const HOSTS = array(
		'events.wordpress.org' => self::ON_WORDPRESS,
		'www.meetup.com'       => self::ON_MEETUP,
		'.wordcamp.org'        => self::ON_PAGE,
	);

	/** The sites of the flagship events, the three largest WordCamps. */
	const FLAGSHIPS = array( 'asia.wordcamp.org', 'europe.wordcamp.org', 'us.wordcamp.org' );

	/** The most letters a title, a group's name or a place, and a link may have. A longer link is refused, a text is cut. */
	const TITLE_LETTERS = 200;
	const PLACE_LETTERS = 120;
	const URL_LETTERS   = 500;

	/** How far ahead an event may be, and how long one may last: a Campus Connect runs for a whole semester. */
	const AHEAD = 730 * DAY_IN_SECONDS;
	const LASTS = 200 * DAY_IN_SECONDS;

	/** How far a day's midnight somewhere is from the same day's midnight in UTC, at most, in seconds: 14 hours. */
	const ZONES = 50400;

	/** Letters that print nothing: a title of these alone is no title. */
	const UNSEEN = '/[\x{115F}\x{1160}\x{2800}\x{3164}\x{FFA0}]/u';

	/**
	 * The time a suite set, or null.
	 *
	 * @var int|null
	 */
	private static $clock = null;

	/**
	 * Hook the task and its booking.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Whether the events are switched on.
	 *
	 * @return bool
	 */
	public static function on(): bool {
		return (bool) WPCPM_Settings::get_value( self::SETTING, false );
	}

	/**
	 * The time now.
	 *
	 * @return int
	 */
	public static function now(): int {
		return null === self::$clock ? time() : self::$clock;
	}

	/**
	 * Set the time; for the suites only. Null gives the clock back.
	 *
	 * @param int|null $now A Unix time.
	 */
	public static function set_clock( ?int $now ): void {
		self::$clock = $now;
	}

	/*
	 * --------------------------------------------------------------------
	 * The task
	 * --------------------------------------------------------------------
	 */

	/**
	 * Book the task while the events are on, and take it back, with the lists, once they are off.
	 */
	public static function schedule(): void {
		$booked = wp_next_scheduled( self::HOOK );

		if ( ! self::on() ) {
			if ( $booked ) {
				wp_clear_scheduled_hook( self::HOOK );
				delete_option( self::OPTION );
				delete_option( WPCPM_Community_Groups::OPTION );
			}

			return;
		}

		if ( $booked ) {
			return;
		}

		$booked = true === wp_schedule_event( self::now(), 'twicedaily', self::HOOK );
		$kept   = self::kept();

		// A booking that fails is tried again with the next page, and the days without a reading go on counting.
		if ( ! $booked && $kept['since'] > 0 ) {
			return;
		}

		// Whether a reading is late counts from here, for each list: nothing was booked before, as while the plugin was off.
		$kept['since']          = self::now();
		$kept['camps']['since'] = self::now();

		foreach ( array_keys( $kept['countries'] ) as $code ) {
			$kept['countries'][ $code ]['since'] = self::now();
		}

		update_option( self::OPTION, $kept, false );
	}

	/**
	 * Take the task back when the plugin is deactivated. The lists stay, and are too old to show a week later.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Read the WordCamps, then the list of every country that has current students, the one that waited longest first. Each
	 * answer is written as it comes, so a reading cut short, by itself or by the host, is finished by the next one. The two
	 * are on two services: the failures of one do not end the questions to the other.
	 */
	public static function run(): void {
		if ( ! self::on() ) {
			return;
		}

		$began     = self::now();
		$kept      = self::kept();
		$camps     = self::read( $kept['camps'], self::ask_camps() );
		$countries = array();

		foreach ( self::countries() as $code => $name ) {
			$countries[ $code ] = array( 'name' => $name ) + ( $kept['countries'][ $code ] ?? self::unread( $began ) );
		}

		$order = array_keys( $countries );

		usort(
			$order,
			static function ( string $a, string $b ) use ( $countries ): int {
				return array( $countries[ $a ]['tried'], $a ) <=> array( $countries[ $b ]['tried'], $b );
			}
		);

		$missed = 0;
		$goes   = self::keep( $began, $countries, $camps );

		foreach ( $order as $code ) {
			if ( ! $goes || $missed >= self::MISSES || self::now() - $began >= self::LONGEST ) {
				break;
			}

			$countries[ $code ] = self::read( $countries[ $code ], self::ask( $code ) );
			$missed             = $countries[ $code ]['failed'] ? $missed + 1 : 0;
			$goes               = self::keep( $began, $countries, $camps );
		}
	}

	/**
	 * A list after a question: with what came back, or as it was when nothing good did.
	 *
	 * @param array        $kept   The list, as kept.
	 * @param array[]|null $events The answer's events, or null for no good answer.
	 * @return array
	 */
	private static function read( array $kept, ?array $events ): array {
		$kept['tried']  = self::now();
		$kept['failed'] = null === $events;

		if ( null !== $events ) {
			$kept['at']     = self::now();
			$kept['events'] = self::with_begun( $events, $kept['events'] );
		}

		return $kept;
	}

	/**
	 * The events of a new answer, with those of the last one that have begun and are not over. WordPress.org's list names
	 * only what began yesterday or later, so an event of several days would go on its third day. One that had not begun was
	 * called off or moved, and goes.
	 *
	 * @param array[] $events The new answer's events.
	 * @param array[] $before Those kept of the last one.
	 * @return array[]
	 */
	private static function with_begun( array $events, array $before ): array {
		$named = array_column( $events, 'url' );

		foreach ( $before as $event ) {
			if ( $event['start'] <= self::now() && ! self::is_over( $event, self::now() ) && ! in_array( $event['url'], $named, true ) ) {
				$events[] = $event;
			}
		}

		return $events;
	}

	/**
	 * Write what a reading has brought so far, unless the events were switched off while it ran. Another reading may have
	 * ended meanwhile: of each list the newer one stays.
	 *
	 * @param int                  $began     When this reading began.
	 * @param array<string, array> $countries The countries' lists, by code.
	 * @param array                $camps     The list of WordCamps.
	 * @return bool Whether the events are still switched on, and the reading goes on.
	 */
	private static function keep( int $began, array $countries, array $camps ): bool {
		if ( ! self::still_on() ) {
			return false;
		}

		$kept  = self::kept_in( self::stored( self::OPTION ) );
		$newer = static function ( array $mine, array $other ): array {
			return $other['at'] > $mine['at'] ? $other + $mine : $mine;
		};

		foreach ( $countries as $code => $country ) {
			$countries[ $code ] = $newer( $country, $kept['countries'][ $code ] ?? $country );
		}

		// This request's copy may be older than the row, and a save is measured against the copy.
		wp_cache_delete( self::OPTION, 'options' );
		update_option(
			self::OPTION,
			array(
				'v'         => self::SHAPE,
				'since'     => $kept['since'] > 0 ? $kept['since'] : $began,
				'tried'     => max( $began, $kept['tried'] ),
				'countries' => $countries,
				'camps'     => $newer( $camps, $kept['camps'] ),
			),
			false
		);

		return true;
	}

	/**
	 * Whether the events are still switched on, after a reading and before anything is written.
	 *
	 * @phpstan-impure It reads the database each time.
	 *
	 * @return bool
	 */
	public static function still_on(): bool {
		$settings = self::stored( WPCPM_Settings::OPT_NAME );

		return is_array( $settings ) && ! empty( $settings[ self::SETTING ] );
	}

	/**
	 * An option as the database holds it now, past this request's copy: a reading may take a minute, and another request
	 * can have saved meanwhile.
	 *
	 * @phpstan-impure It reads the database each time.
	 *
	 * @param string $name The option.
	 * @return mixed The value, or null when there is none.
	 */
	public static function stored( string $name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The row itself: see above.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );

		return null === $raw ? null : maybe_unserialize( $raw );
	}

	/**
	 * The countries to ask about: those of the institutions with current students. One the plugin has no code for, added by
	 * an Administrator, is left out.
	 *
	 * @return array<string, string> Code => name, by code.
	 */
	public static function countries(): array {
		$rows      = WPCPM_Institutions_Index::rows();
		$countries = array();

		foreach ( array_keys( array_filter( WPCPM_Roster_Index::current_counts( array_keys( $rows ) ) ) ) as $school ) {
			$code = self::code_of( (string) ( $rows[ $school ]['country_name'] ?? '' ) );

			if ( '' !== $code ) {
				$countries[ $code ] = self::name_of( $code );
			}
		}

		ksort( $countries );

		return $countries;
	}

	/**
	 * A country's code, by its name, whatever its case and accents.
	 *
	 * @param string $name The name, as an institution's record has it.
	 * @return string Two capital letters, or '' for a name without one.
	 */
	public static function code_of( string $name ): string {
		static $codes = null;

		if ( null === $codes ) {
			$codes = array();

			foreach ( self::names() as $code => $country ) {
				$codes[ self::folded( $country ) ] = $code;
			}
		}

		return $codes[ self::folded( $name ) ] ?? '';
	}

	/**
	 * A name without its case and accents, to find it by.
	 *
	 * @param string $text The name.
	 * @return string
	 */
	public static function folded( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( remove_accents( trim( $text ) ), 'UTF-8' ) : strtolower( remove_accents( trim( $text ) ) );
	}

	/**
	 * A country's name, by its code.
	 *
	 * @param string $code Two letters.
	 * @return string '' for a code the plugin does not have.
	 */
	public static function name_of( string $code ): string {
		return self::names()[ strtoupper( $code ) ] ?? '';
	}

	/**
	 * The countries' names, by code.
	 *
	 * @return array<string, string>
	 */
	private static function names(): array {
		static $names = null;

		if ( null === $names ) {
			$names = array_flip( (array) require WPCPM_PLUGIN_DIR . 'includes/data/country-codes.php' );
		}

		return $names;
	}

	/*
	 * --------------------------------------------------------------------
	 * Asking and checking
	 * --------------------------------------------------------------------
	 */

	/**
	 * Ask for one country's list.
	 *
	 * @param string $code The country.
	 * @return array[]|null Its events, or null for no good answer.
	 */
	private static function ask( string $code ): ?array {
		$answer = json_decode(
			self::get(
				self::SOURCE,
				array(
					'country' => $code,
					'number'  => self::NUMBER,
				)
			),
			true
		);

		if ( ! is_array( $answer ) || ! empty( $answer['error'] ) || ! isset( $answer['events'] ) || ! is_array( $answer['events'] ) ) {
			return null;
		}

		return self::events(
			$answer['events'],
			static function ( array $item ) use ( $code ): ?array {
				return self::event( $item, $code );
			}
		);
	}

	/**
	 * Ask for the scheduled WordCamps of the whole world, and only for the fields that are read: the service also holds who
	 * organizes each, which is not ours to fetch.
	 *
	 * @return array[]|null The WordCamps, or null for no good answer.
	 */
	private static function ask_camps(): ?array {
		$body   = self::get(
			self::CAMPS,
			array(
				'per_page' => self::NUMBER,
				'status'   => 'wcpt-scheduled',
				'_fields'  => self::CAMP_FIELDS,
			)
		);
		$answer = json_decode( $body, true );

		// An error is an object there, and a list a list.
		if ( ! is_array( $answer ) || '[' !== substr( ltrim( $body ), 0, 1 ) ) {
			return null;
		}

		return self::events(
			$answer,
			static function ( array $item ): ?array {
				return self::camp( $item );
			}
		);
	}

	/**
	 * Fetch an address. WordPress's own name for itself holds the site's address, so the question has a plain one.
	 *
	 * @param string $address The address.
	 * @param array  $args    Its arguments.
	 * @return string The answer, or '' for none or one that is no success.
	 */
	public static function get( string $address, array $args = array() ): string {
		$response = wp_safe_remote_get(
			$address . ( array() === $args ? '' : '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) ),
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => self::BYTES,
				'user-agent'          => 'WPCreditsProgramManager/' . WPCPM_VERSION,
			)
		);

		return is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * The events of an answer that are still ahead. An answer whose events all have another shape than the one expected is
	 * no good answer: it would empty a list because the service changed. Events left out because they are not for this site
	 * are not that.
	 *
	 * @param array    $items The answer's events.
	 * @param callable $check `event()` or `camp()`.
	 * @return array[]|null Null when none has the shape of an event.
	 */
	private static function events( array $items, callable $check ): ?array {
		$events = array();
		$shaped = 0;

		foreach ( array_slice( $items, 0, self::NUMBER ) as $item ) {
			$event = is_array( $item ) ? $check( $item ) : null;

			if ( null === $event ) {
				continue;
			}

			++$shaped;

			if ( array() !== $event && ! self::is_over( $event, self::now() ) ) {
				$events[] = $event;
			}
		}

		return array() !== $items && 0 === $shaped ? null : $events;
	}

	/**
	 * One event of WordPress.org's list, checked: what the page needs of it.
	 *
	 * @param array  $item An event, as the answer has it.
	 * @param string $code The country asked about.
	 * @return array|null As `fitting()` answers, or null when a field it cannot do without has the wrong type or makes no
	 *                    sense.
	 */
	private static function event( array $item, string $code ): ?array {
		$title = self::text( $item['title'] ?? null, self::TITLE_LETTERS );
		$start = $item['start_unix_timestamp'] ?? null;
		$end   = $item['end_unix_timestamp'] ?? $start;
		$where = $item['location'] ?? null;
		$days  = self::days( $item );

		if ( '' === $title || ! is_int( $start ) || ! is_int( $end ) || ! is_array( $where ) || null === $days ) {
			return null;
		}

		$url     = self::url( $item['url'] ?? null );
		$service = '' === $url ? '' : self::service( (string) wp_parse_url( $url )['host'] );
		$place   = self::text( $where['location'] ?? null, self::PLACE_LETTERS );
		$online  = 'online' === strtolower( $place );
		$at      = self::coordinates( $where );
		$country = is_string( $where['country'] ?? null ) && '' !== self::name_of( $where['country'] ) ? strtoupper( $where['country'] ) : $code;

		// An event in another country is not one of this one. An online event is for everybody, and keeps its own country.
		if ( ! $online && $country !== $code ) {
			return array();
		}

		return self::fitting(
			array(
				'title'   => $title,
				'url'     => $url,
				// A Campus Connect is on the host of the groups, and is a WordCamp to the list: nobody joins a group there.
				'service' => self::ON_WORDPRESS === $service && 'wordcamp' === ( $item['type'] ?? '' ) ? self::ON_PAGE : $service,
				'group'   => self::text( $item['meetup'] ?? null, self::PLACE_LETTERS ),
				'start'   => $start,
				'end'     => $end,
				'day'     => substr( $item['date'], 0, 10 ),
				'days'    => $days,
				'place'   => $online ? '' : $place,
				'online'  => $online,
				'country' => $country,
				'lat'     => $at[0],
				'lng'     => $at[1],
			)
		);
	}

	/**
	 * One WordCamp of the second list, checked and in the shape of the other events: its title, its first and last day, its
	 * place and its address. Nothing else of the item is looked at.
	 *
	 * @param array $item A WordCamp, as the answer has it.
	 * @return array|null As `event()`. Empty too for what is no WordCamp, and for one that wishes to stay off the lists.
	 */
	private static function camp( array $item ): ?array {
		$title = self::text( is_array( $item['title'] ?? null ) ? ( $item['title']['rendered'] ?? null ) : null, self::TITLE_LETTERS );
		$first = self::whole_day( $item['Start Date (YYYY-mm-dd)'] ?? null );
		$last  = in_array( $item['End Date (YYYY-mm-dd)'] ?? '', array( '', null ), true ) ? $first : self::whole_day( $item['End Date (YYYY-mm-dd)'] );

		if ( '' === $title || '' === $first || '' === $last ) {
			return null;
		}

		$zone   = self::zone( $item['Event Timezone'] ?? null );
		$place  = self::text( $item['Location'] ?? null, self::PLACE_LETTERS );
		$online = ! empty( $item['Virtual event only'] );
		$comma  = strrpos( $place, ',' );
		$event  = array(
			'title'   => $title,
			'url'     => self::url( $item['URL'] ?? null ),
			'service' => self::ON_PAGE,
			'group'   => '',
			'start'   => ( new DateTimeImmutable( $first, $zone ) )->getTimestamp(),
			'end'     => ( new DateTimeImmutable( $last, $zone ) )->getTimestamp(),
			'day'     => $first,
			'days'    => array( $first, $last ),
			'place'   => $online ? '' : $place,
			'online'  => $online,
			// Its country is the last part of its place, when the plugin knows it.
			'country' => self::code_of( false === $comma ? $place : substr( $place, $comma + 1 ) ),
			'lat'     => null,
			'lng'     => null,
		);

		return '' === self::camp_of( $event ) || ! empty( $item['Hide from Event Feeds'] ) ? array() : self::fitting( $event );
	}

	/**
	 * An event when it may be shown: with a link that is allowed, not longer than `LASTS`, and at a time that makes sense.
	 *
	 * @param array $event An event, its texts already plain.
	 * @return array{title: string, url: string, service: string, group: string, start: int, end: int, day: string, days: string[], place: string, online: bool, country: string, lat: float|null, lng: float|null}|array{}|null
	 *               Empty for one that is left out, null for a time without sense.
	 */
	private static function fitting( array $event ): ?array {
		if ( $event['start'] > self::now() + self::AHEAD || $event['end'] < $event['start'] ) {
			return null;
		}

		return '' === $event['url'] || $event['end'] - $event['start'] > self::LASTS ? array() : $event;
	}

	/**
	 * Whether an event is a WordCamp: it has a site of its own on wordcamp.org, and its name or the site says so.
	 *
	 * @param array $event An event with its `title` and its `url`.
	 * @return string 'flagship', 'camp', or '' for anything else.
	 */
	public static function camp_of( array $event ): string {
		$host = '' === $event['url'] ? '' : strtolower( (string) ( wp_parse_url( $event['url'] )['host'] ?? '' ) );

		if ( in_array( $host, self::FLAGSHIPS, true ) ) {
			return 'flagship';
		}

		return '.wordcamp.org' === substr( $host, -13 ) && 0 === stripos( $event['title'], 'WordCamp' ) ? 'camp' : '';
	}

	/**
	 * A day the list of WordCamps gives as its midnight in UTC, in seconds.
	 *
	 * @param mixed $value What the answer has: digits, as a text or a number.
	 * @return string `Y-m-d`, or '' for anything else.
	 */
	private static function whole_day( $value ): string {
		return ( is_string( $value ) || is_int( $value ) ) && 1 === preg_match( '/^\d{9,10}\z/', (string) $value ) ? gmdate( 'Y-m-d', (int) $value ) : '';
	}

	/**
	 * The time zone a WordCamp names, or UTC.
	 *
	 * @param mixed $value What the answer has.
	 * @return DateTimeZone
	 */
	private static function zone( $value ): DateTimeZone {
		return new DateTimeZone( is_string( $value ) && in_array( $value, timezone_identifiers_list(), true ) ? $value : 'UTC' );
	}

	/**
	 * A text as plain words on one line: no tag, no script, entities as the letters they stand for, no sign that turns the
	 * reading direction, and no more letters than fit. Markup goes twice, for an entity can hide a tag.
	 *
	 * @param mixed $value What the answer has.
	 * @param int   $most  How many letters.
	 * @return string '' for anything that is no text, and for letters nobody can see.
	 */
	public static function text( $value, int $most ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$text = self::without_tags( html_entity_decode( self::without_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$text = (string) preg_replace( '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text );
		$text = trim( (string) preg_replace( '/[\s\x{00}-\x{1F}\x{7F}]+/u', ' ', $text ) );
		$text = trim( mb_substr( $text, 0, $most ) );

		return 1 === preg_match( '/[\p{L}\p{N}\p{P}\p{S}]/u', (string) preg_replace( self::UNSEEN, '', $text ) ) ? $text : '';
	}

	/**
	 * A text without its tags. A "<" that no tag begins with, as in "1 <3 WordPress", is a letter and stays.
	 *
	 * @param string $text The text.
	 * @return string
	 */
	private static function without_tags( string $text ): string {
		$text = (string) preg_replace( '~<(?![a-z/!?])~i', "\x01", str_replace( "\x01", ' ', $text ) );

		return str_replace( "\x01", '<', wp_strip_all_tags( $text ) );
	}

	/**
	 * A link, when it is one a student may be sent to: `https`, on a host of `HOSTS`, with nothing in front of the host and
	 * no port, and of plain letters only.
	 *
	 * @param mixed $value What the answer has.
	 * @return string The link, or ''.
	 */
	public static function url( $value ): string {
		if ( ! is_string( $value ) || strlen( $value ) > self::URL_LETTERS || 1 !== preg_match( '~^https://[A-Za-z0-9._\~:/?#\[\]@!$&()*+,;=%-]+\z~', $value ) ) {
			return '';
		}

		$parts = wp_parse_url( $value );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
			return '';
		}

		return '' === self::service( $parts['host'] ) ? '' : $value;
	}

	/**
	 * The service of a host.
	 *
	 * @param string $host The host of a link.
	 * @return string An `ON_*` constant, or '' for a host that is not on the list.
	 */
	public static function service( string $host ): string {
		$host = strtolower( $host );

		foreach ( self::HOSTS as $known => $service ) {
			if ( $host === $known || ( '.' === $known[0] && strlen( $host ) > strlen( $known ) && substr( $host, -strlen( $known ) ) === $known ) ) {
				return $service;
			}
		}

		return '';
	}

	/**
	 * The first and the last day of a whole-day event, which the list gives at midnight where the event is. They are days,
	 * not moments: nobody's clock moves them. Only a WordCamp, or a Campus Connect, has them: a meetup from midnight to
	 * midnight is a meetup with a time.
	 *
	 * @param array $item An event, as the answer has it.
	 * @return string[]|null Two days, `Y-m-d`; empty for an event with a time; null for days that make no sense, or are not
	 *                       those of the event's own time.
	 */
	private static function days( array $item ): ?array {
		$start = $item['start_unix_timestamp'] ?? null;
		$ends  = array(
			array( $item['date'] ?? null, $start ),
			array( $item['end_date'] ?? ( $item['date'] ?? null ), $item['end_unix_timestamp'] ?? $start ),
		);
		$days  = array();
		$fit   = true;

		foreach ( $ends as $end ) {
			if ( ! is_string( $end[0] ) || 1 !== preg_match( '/^(\d{4})-(\d\d)-(\d\d) (\d\d:\d\d:\d\d)\z/', $end[0], $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return null;
			}

			if ( '00:00:00' === $m[4] && 'wordcamp' === ( $item['type'] ?? '' ) ) {
				$days[] = substr( $end[0], 0, 10 );
				$fit    = $fit && is_int( $end[1] ) && abs( gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ) - $end[1] ) <= self::ZONES;
			}
		}

		if ( 2 !== count( $days ) ) {
			return array();
		}

		return $fit && $days[0] <= $days[1] ? $days : null;
	}

	/**
	 * Where an event is, when both numbers are on the globe. Zero and zero is a place nobody filled in.
	 *
	 * @param array $where The event's `location`.
	 * @return array{0: float|null, 1: float|null}
	 */
	public static function coordinates( array $where ): array {
		$lat = $where['latitude'] ?? null;
		$lng = $where['longitude'] ?? null;

		if ( ( ! is_int( $lat ) && ! is_float( $lat ) ) || ( ! is_int( $lng ) && ! is_float( $lng ) ) || abs( $lat ) > 90 || abs( $lng ) > 180 || ( 0.0 === (float) $lat && 0.0 === (float) $lng ) ) {
			return array( null, null );
		}

		return array( (float) $lat, (float) $lng );
	}

	/**
	 * Whether an event is over: one with a time at its end, a whole-day one when its last day ends where it is, which its
	 * end, that day's midnight, is a day before.
	 *
	 * @param array $event An event, as kept.
	 * @param int   $now   Unix time.
	 * @return bool
	 */
	public static function is_over( array $event, int $now ): bool {
		return $event['end'] + ( array() === $event['days'] ? 0 : DAY_IN_SECONDS ) <= $now;
	}

	/*
	 * --------------------------------------------------------------------
	 * What is kept
	 * --------------------------------------------------------------------
	 */

	/**
	 * What the option holds, or an empty record.
	 *
	 * @return array{v: int, since: int, tried: int, countries: array<string, array>, camps: array}
	 */
	private static function kept(): array {
		return self::kept_in( get_option( self::OPTION, array() ) );
	}

	/**
	 * The same, of a value.
	 *
	 * @param mixed $kept What was read of the option.
	 * @return array{v: int, since: int, tried: int, countries: array<string, array>, camps: array}
	 */
	private static function kept_in( $kept ): array {
		if ( ! is_array( $kept ) || self::SHAPE !== ( $kept['v'] ?? 0 ) || ! is_array( $kept['countries'] ?? null ) || ! is_array( $kept['camps'] ?? null ) ) {
			return array(
				'v'         => self::SHAPE,
				'since'     => 0,
				'tried'     => 0,
				'countries' => array(),
				'camps'     => self::unread( self::now() ),
			);
		}

		return $kept;
	}

	/**
	 * A list nobody has read yet.
	 *
	 * @param int $since Since when it is asked for.
	 * @return array{since: int, tried: int, at: int, failed: bool, events: array[]}
	 */
	private static function unread( int $since ): array {
		return array(
			'since'  => $since,
			'tried'  => 0,
			'at'     => 0,
			'failed' => false,
			'events' => array(),
		);
	}

	/**
	 * The lists that may be shown, each read in the last seven days. Past events may still be in them.
	 *
	 * @return array<string, array{name: string, events: array[]}> By the country's code.
	 */
	public static function lists(): array {
		$lists = array();

		foreach ( self::kept()['countries'] as $code => $country ) {
			if ( $country['at'] > self::now() - self::FRESH ) {
				$lists[ $code ] = array(
					'name'   => $country['name'],
					'events' => $country['events'],
				);
			}
		}

		return $lists;
	}

	/**
	 * The WordCamps of the whole world that may be shown.
	 *
	 * @return array[]|null Null while there is no list read in the last seven days.
	 */
	public static function camps(): ?array {
		$camps = self::kept()['camps'];

		return $camps['at'] > self::now() - self::FRESH ? $camps['events'] : null;
	}

	/**
	 * How the readings went, for Administrators: those of the events, and that of the WordPress groups.
	 *
	 * @return array{since: int, tried: int, late: bool, stopped: bool, countries: array<string, array{name: string, at: int, failed: bool, late: bool, count: int}>, camps: array{name: string, at: int, failed: bool, late: bool, count: int}, groups: array{name: string, at: int, failed: bool, late: bool, count: int}}
	 *               When the events were switched on, or the plugin activated again; when the last reading began, 0 for none;
	 *               whether all of it, or one list, has had no good answer for two days; whether there was no reading at all
	 *               in them; and each country, the WordCamps and the groups: when the last good reading was, whether the last
	 *               question got no good answer, whether that has gone on for two days, and how many events are ahead, or how
	 *               many groups are active.
	 */
	public static function record(): array {
		$kept    = self::kept();
		$limit   = self::now() - self::LATE;
		$stopped = max( $kept['since'], $kept['tried'] ) < $limit;
		$lists   = array();

		foreach ( $kept['countries'] + array( 'camps' => $kept['camps'] + array( 'name' => __( 'WordCamps', 'wpcredits-program-manager' ) ) ) as $key => $list ) {
			$count = 0;

			foreach ( $list['events'] as $event ) {
				$count += self::is_over( $event, self::now() ) ? 0 : 1;
			}

			$lists[ $key ] = array(
				'name'   => $list['name'],
				'at'     => $list['at'],
				'failed' => $list['failed'],
				'late'   => max( $list['since'], $list['at'] ) < $limit,
				'count'  => $count,
			);
		}

		$groups = WPCPM_Community_Groups::record( $kept['since'] );

		return array(
			'since'     => $kept['since'],
			'tried'     => $kept['tried'],
			'late'      => $stopped || $groups['late'] || in_array( true, array_column( $lists, 'late' ), true ),
			'stopped'   => $stopped,
			'countries' => array_diff_key( $lists, array( 'camps' => true ) ),
			'camps'     => $lists['camps'],
			'groups'    => $groups,
		);
	}
}
