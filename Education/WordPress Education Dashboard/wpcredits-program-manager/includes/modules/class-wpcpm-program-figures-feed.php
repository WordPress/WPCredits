<?php
/**
 * People - the public feed of the program's figures.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `GET /wp-json/wpcpm/v1/program-figures`: the program's figures by calendar month and today, and the counts of the
 * feedback's rating and choice answers, for the outside readers that read Airtable until now.
 *
 * **From the record, or from the copies.** The mode is asked once, through `WPCPM_People::on_site()`, and nothing
 * else of it: in site mode the figures come from the record (the list view, the history, the enrollments'
 * feedback); before the switch, from the copies the syncs keep. A figure the copies cannot give is `null`, never a
 * guess: they hold no time of a move, no track of a paused student, no country of a student outside a school and no
 * feedback, so the five student figures of every month, the tracks, the countries, the two student counts and the
 * feedback are `null` until the site keeps the record, and an outside reader reads Airtable until `by_track` is no
 * longer `null`. In site mode the history counts from the switch on: the fill wrote no move, so it cannot tell what
 * came before. The switch's own month adds the history to what was counted for it by hand (`BEFORE_THE_SWITCH`), so it
 * shows the whole month to date. A month before it has `null` for its five, and so has the month of a switch nobody
 * counted for, whose few days would read as a month's figures, unless it came in the month's first second.
 *
 * **Who is counted.** An enrollment counts when it is live (a removed one is in no list), is not spam, and is not at
 * a test school (`WPCPM_Test_Institutions`, the rule every count of the site follows). Today's figures count the
 * current enrollments less the registered ones, which wait for a decision: the roster the copies keep does not count
 * those either, so a school's figure does not jump at the switch. They hold the students enrolled ahead of their start
 * date too; `now.starting_later` says how many those are. Without them the total is the stats page's students in the
 * program, except that a person with two enrollments under way is two here and one there.
 *
 * **Counts, never people.** The route is public, so the answer holds month keys, track keys, country names, the
 * names of confirmed schools, the feedback's question columns and the answers each question offers, and numbers:
 * never a person's name, address or username, a key of an enrollment or a mentor, a school's record ID, a free text,
 * a note, a reason or an accessibility answer. A rating is counted only as a whole number on its scale and a choice
 * only as one of the question's choices, so nothing typed reaches the answer.
 *
 * A reader: `build()` writes nothing, and runs in either mode and while the record is frozen. Every broken-down
 * count in `now.by_country`, `now.by_institution` and `feedback` is given as `"<5"` from 1 to 4 and rounded to the
 * nearest 5 from 5 up. The whole program's totals (`months`, `by_track`, `mentors`, `starting_later`) are exact. The
 * route is metered per address through `WPCPM_Ceiling` and caches the built answer in a transient for fifteen minutes.
 */
final class WPCPM_Program_Figures_Feed {

	/** Registered under `wpcpm/v1`. */
	const ROUTE = '/program-figures';

	/** The built answer, held for a while. */
	const TRANSIENT = 'wpcpm_program_figures_feed_3';

	/** This route's own name for the per-address ceiling. */
	const CEILING = 'program-figures-feed';

	/** Requests one address may make in an hour. */
	const PER_HOUR = 60;

	/** How long an answer is kept and may be kept by a cache on the way, in seconds. */
	const CACHE_SECONDS = 900;

	/** A broken-down count below this is too small to give as it is. */
	const SMALL = 5;

	/** The answer's shape, `v`. */
	const VERSION = 1;

	/** The five student figures of a month, in the answer's order. */
	private const STUDENT_FIGURES = array( 'registered', 'enrolled', 'graduated', 'dropped_out', 'not_continuing' );

	/** The state a move lands on => the figure the move counts for. */
	private const MOVED_TO = array(
		'enrolled'           => 'enrolled',
		'graduated'          => 'graduated',
		'dropped_out'        => 'dropped_out',
		'not_moving_forward' => 'not_continuing',
	);

	/** How an enrollment was made => the figure the making counts for: a registration, or a school's import at Enrolled. */
	private const MADE_AS = array(
		'registration' => 'registered',
		'import'       => 'enrolled',
	);

	/**
	 * The switch's month before the switch: the moment of the switch these were counted up to => its five figures.
	 *
	 * Counted once, on 28 December 2026, enrollment by enrollment, as the feed counts (no spam, no test school): a
	 * registration by the day its row was made, an import as enrolled, and an end by the first of the two old tables to
	 * record it. For a switch at any other moment they do not hold, and its month is `null`.
	 *
	 * The mentors, counted on 1 January 2027, are the ones of Airtable's own list who became active in that month: the
	 * applications of this site (`activations()`) know nothing of them.
	 */
	private const BEFORE_THE_SWITCH = array(
		1798412719 => array( // 27 December 2026, 23:05:19 UTC.
			'registered'        => 34,
			'enrolled'          => 156,
			'graduated'         => 35,
			'dropped_out'       => 15,
			'not_continuing'    => 3,
			'mentors_activated' => 3,
		),
	);

	/** Rows read and released together while walking the record. */
	private const PAGE_SIZE = 500;

	/** The key `by_track` and `by_country` count under when there is no track or no country. */
	private const NONE = 'none';

	/**
	 * Hook the route.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * Register the feed: public, and taking no argument, since the answer is the same for everybody who asks.
	 */
	public static function register_route() {
		register_rest_route(
			'wpcpm/v1',
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_figures' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The feed: metered first, then the cached answer or a fresh one.
	 *
	 * @param WP_REST_Request $request The request. Unused: the route reads no argument.
	 * @return WP_REST_Response
	 */
	public static function rest_figures( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found,VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- the REST dispatcher always hands the callback a request; see the docblock.
		if ( ! WPCPM_Ceiling::claim( WPCPM_Form_Guard::actor_key( self::CEILING ), self::PER_HOUR, HOUR_IN_SECONDS ) ) {
			return new WP_REST_Response(
				array(
					'code'    => 'wpcpm_feed_busy',
					'message' => __( 'Too many requests. Try again in an hour.', 'wpcredits-program-manager' ),
				),
				429
			);
		}

		$answer = get_transient( self::TRANSIENT );

		if ( ! is_array( $answer ) ) {
			$answer = self::build();

			set_transient( self::TRANSIENT, $answer, self::CACHE_SECONDS );
		}

		$response = new WP_REST_Response( $answer, 200 );
		$response->header( 'Cache-Control', 'public, max-age=' . self::CACHE_SECONDS );

		return $response;
	}

	/**
	 * Remove the cached answer. Called on uninstall.
	 */
	public static function delete_all(): void {
		delete_transient( self::TRANSIENT );
		delete_transient( 'wpcpm_program_figures_feed_2' );
		delete_transient( 'wpcpm_program_figures_feed' );
	}

	/**
	 * The answer, built fresh.
	 *
	 * @param int $now A Unix time, or 0 for now.
	 * @return array `v`, `built` (`c`, UTC), `months` (`Y-m` => `registered`, `enrolled`, `graduated`, `dropped_out`,
	 *               `not_continuing`, `mentors_activated`; an object while there are none), `now` (`by_track`,
	 *               `by_country`, `by_institution`, `mentors`, `starting_later`) and `feedback` (column => answer => count).
	 */
	public static function build( $now = 0 ): array {
		$now     = $now > 0 ? (int) $now : time();
		$on_site = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();

		// The list view, read once, says which enrollments count and is today's source in site mode.
		$view    = $on_site ? WPCPM_People_Views::list_view() : array();
		$counted = $on_site ? self::counted( $view ) : array();
		$months  = self::months( $now, $on_site, $counted );

		$answer = array(
			'v'        => self::VERSION,
			'built'    => gmdate( 'c', $now ),
			'months'   => empty( $months ) ? new stdClass() : $months,
			'now'      => $on_site ? self::now_from_record( $view, $counted, $now ) : self::now_from_copies(),
			'feedback' => $on_site ? self::feedback( $counted ) : null,
		);

		return self::hide_small( $answer );
	}

	/**
	 * Apply the small-count rule as the build's last act to every count of `now.by_country`, `now.by_institution`
	 * and each question of `feedback`: 1 to SMALL - 1 becomes `"<5"`, SMALL or more is rounded to the nearest
	 * multiple of SMALL. Zero and `null` stay as they are; the whole program's totals are left untouched.
	 *
	 * @param array $answer The built answer.
	 * @return array
	 */
	private static function hide_small( array $answer ): array {
		if ( isset( $answer['now'] ) && is_array( $answer['now'] ) ) {
			foreach ( array( 'by_country', 'by_institution' ) as $key ) {
				if ( isset( $answer['now'][ $key ] ) && is_array( $answer['now'][ $key ] ) ) {
					$answer['now'][ $key ] = self::hide_small_map( $answer['now'][ $key ] );
				}
			}
		}

		if ( isset( $answer['feedback'] ) && is_array( $answer['feedback'] ) ) {
			foreach ( $answer['feedback'] as $column => $counts ) {
				if ( is_array( $counts ) ) {
					$answer['feedback'][ $column ] = self::hide_small_map( $counts );
				}
			}
		}

		return $answer;
	}

	/**
	 * Give each count of a map as the rule allows: 0 and `null` as they are, 1 to SMALL - 1 as `"<5"`, and SMALL or
	 * more rounded to the nearest multiple of SMALL.
	 *
	 * @param array $map Key => count.
	 * @return array
	 */
	private static function hide_small_map( array $map ): array {
		$label = '<' . self::SMALL;

		foreach ( $map as $key => $count ) {
			if ( ! is_int( $count ) || $count < 1 ) {
				continue;
			}

			$map[ $key ] = $count < self::SMALL ? $label : intdiv( $count + intdiv( self::SMALL, 2 ), self::SMALL ) * self::SMALL;
		}

		return $map;
	}

	/**
	 * The enrollments the feed counts: the list view's (so no removed one), less the spam ones and those at a test
	 * school.
	 *
	 * @param array $view The list view.
	 * @return array<string, array> Enrollment key => its list row.
	 */
	private static function counted( array $view ): array {
		$rows = isset( $view['enrollments'] ) && is_array( $view['enrollments'] ) ? $view['enrollments'] : array();
		$held = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['institution'] ) && is_string( $row['institution'] ) && '' !== $row['institution'] ) {
				$held[ trim( $row['institution'] ) ] = true;
			}
		}

		// The schools held that are tests, by the one rule every count of the site asks.
		$tests   = array_diff_key( $held, WPCPM_Test_Institutions::real_keys( $held ) );
		$counted = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				foreach ( array( 'key', 'state', 'institution', 'track' ) as $field ) {
					if ( isset( $row[ $field ] ) && is_string( $row[ $field ] ) ) {
						$row[ $field ] = trim( $row[ $field ] );
					}
				}
			}

			if ( ! is_array( $row ) || ! isset( $row['key'] ) || ! WPCPM_People_Keys::is_enrollment_key( $row['key'] ) ) {
				continue;
			}

			$state  = isset( $row['state'] ) && is_string( $row['state'] ) ? $row['state'] : '';
			$school = isset( $row['institution'] ) && is_string( $row['institution'] ) ? $row['institution'] : '';

			if ( WPCPM_Enrollment_States::SPAM === $state || isset( $tests[ $school ] ) ) {
				continue;
			}

			$counted[ $row['key'] ] = $row;
		}

		return $counted;
	}

	/**
	 * Every calendar month from the first one a figure counts in to this one, each with its six figures.
	 *
	 * The mentors activated are the applications feed's, added as it adds them, on the site's clock, so the two feeds
	 * agree but for the switch's own month, which has the mentors of the older records too. The five student figures are UTC months of the history, counted only in site mode: from the switch on,
	 * with the switch's month before it added, where that was counted; else from the first whole month after the switch.
	 * Any other month holds `null` for them. A month is walked by its number, from the first that counts to the later of
	 * this month in UTC and on the site's clock, so a key that is no month of the year, or comes after this month, is
	 * never reached.
	 *
	 * @param int   $now     A Unix time.
	 * @param bool  $on_site Whether the site keeps the record.
	 * @param array $counted The enrollments counted, by key.
	 * @return array
	 */
	private static function months( $now, $on_site, array $counted ): array {
		$activated = self::activations();
		$switched  = $on_site && class_exists( 'WPCPM_People_Switch' ) ? WPCPM_People_Switch::switched_at() : 0;
		$switched  = $switched <= $now ? $switched : 0;
		$before    = isset( self::BEFORE_THE_SWITCH[ $switched ] ) ? array( gmdate( 'Y-m', $switched ) => self::BEFORE_THE_SWITCH[ $switched ] ) : array();
		$start     = $switched > 0 && empty( $before ) ? self::first_whole_month( $switched ) : $switched;
		$history   = $start > 0 && $start <= $now ? self::history( $start, $counted ) : array();
		$last      = max( self::month_index( gmdate( 'Y-m', $now ) ), self::month_index( wp_date( 'Y-m', $now ) ) );
		$first     = -1;

		foreach ( array_merge( array_keys( array_filter( $activated ) ), array_keys( $history ), array_keys( $before ) ) as $month ) {
			$at = self::month_index( $month );

			if ( $at >= 0 && $at <= $last && ( $first < 0 || $at < $first ) ) {
				$first = $at;
			}
		}

		if ( $first < 0 ) {
			return array();
		}

		// The first month the history speaks for; none while no switch is stamped.
		$from = $start > 0 ? self::month_index( gmdate( 'Y-m', $start ) ) : $last + 1;
		$out  = array();

		for ( $at = $first; $at <= $last; $at++ ) {
			$month = sprintf( '%04d-%02d', intdiv( $at, 12 ), $at % 12 + 1 );
			$row   = array();

			foreach ( self::STUDENT_FIGURES as $figure ) {
				$earlier        = isset( $before[ $month ][ $figure ] ) ? $before[ $month ][ $figure ] : 0;
				$row[ $figure ] = $at >= $from ? $earlier + ( isset( $history[ $month ][ $figure ] ) ? count( $history[ $month ][ $figure ] ) : 0 ) : null;
			}

			$row['mentors_activated'] = ( isset( $activated[ $month ] ) ? $activated[ $month ] : 0 ) + ( isset( $before[ $month ]['mentors_activated'] ) ? $before[ $month ]['mentors_activated'] : 0 );
			$out[ $month ]            = $row;
		}

		return $out;
	}

	/**
	 * The first second, in UTC, of the first month the site kept the record all through: the switch's own month when it
	 * came in that second, else the next one.
	 *
	 * @param int $switched When the switch turned the setting on.
	 * @return int A Unix time.
	 */
	private static function first_whole_month( $switched ): int {
		$month = (int) gmdate( 'n', $switched );
		$year  = (int) gmdate( 'Y', $switched );
		$start = gmmktime( 0, 0, 0, $month, 1, $year );

		return $switched > $start ? gmmktime( 0, 0, 0, $month + 1, 1, $year ) : $start;
	}

	/**
	 * The mentors activated by month, as the applications feed counts them: the counts deleted rows left, plus
	 * `WPCPM_Mentor_Application::month_counts_of()` of every row the site holds, the `activated` figure alone.
	 *
	 * @return array<string, int> Month key => count; a key may be no month, and `months()` skips it.
	 */
	private static function activations(): array {
		$out = array();

		foreach ( WPCPM_Mentor_Application::kept_counts() as $month => $row ) {
			if ( is_array( $row ) && isset( $row['activated'] ) ) {
				$out[ (string) $month ] = ( isset( $out[ (string) $month ] ) ? $out[ (string) $month ] : 0 ) + (int) $row['activated'];
			}
		}

		foreach ( WPCPM_Mentor_Application::applications( WPCPM_Mentor_Application::states() ) as $post ) {
			foreach ( WPCPM_Mentor_Application::month_counts_of( $post ) as $month => $row ) {
				if ( is_array( $row ) && isset( $row['activated'] ) ) {
					$out[ (string) $month ] = ( isset( $out[ (string) $month ] ) ? $out[ (string) $month ] : 0 ) + (int) $row['activated'];
				}
			}
		}

		return $out;
	}

	/**
	 * The five student figures by UTC month, from the history, in pages of 500 rows by ascending ID: the rows of the
	 * two enrollment kinds dated from a moment on, each enrollment once per figure in a month.
	 *
	 * @param int   $start   The first second counted: the switch's own, or its first whole month's.
	 * @param array $counted The enrollments counted, by key.
	 * @return array<string, array<string, array<string, true>>> Month => figure => enrollment key => true.
	 */
	private static function history( $start, array $counted ): array {
		$seen  = array();
		$after = 0;

		do {
			$posts = self::page(
				array(
					'post_type'   => WPCPM_Institution_Audit::POST_TYPE,
					'post_status' => 'private',
					'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- each page of the history, by its indexed kind.
						array(
							'key'     => WPCPM_Institution_Audit::META_KIND,
							'value'   => array( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED ),
							'compare' => 'IN',
						),
					),
					'date_query'  => array(
						array(
							'column'    => 'post_date_gmt',
							'after'     => gmdate( 'Y-m-d H:i:s', $start ),
							'inclusive' => true,
						),
					),
				),
				$after
			);
			$size  = count( $posts );

			foreach ( $posts as $post ) {
				if ( ! is_object( $post ) || ! isset( $post->ID, $post->post_date_gmt ) ) {
					continue;
				}
				$after = (int) $post->ID;

				// The date is read again here, so a row the query let through by another clock is not counted.
				$at = strtotime( $post->post_date_gmt . ' UTC' );

				if ( false === $at || $at < $start ) {
					continue;
				}

				$key = get_post_meta( (int) $post->ID, WPCPM_Institution_Audit::META_ENROLLMENT, true );
				$key = is_string( $key ) ? trim( $key ) : '';

				if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) || ! isset( $counted[ $key ] ) ) {
					continue;
				}

				$figure = self::figure_of( get_post_meta( (int) $post->ID, WPCPM_Institution_Audit::META_KIND, true ), get_post_meta( (int) $post->ID, WPCPM_Institution_Audit::META_DATA, true ) );

				if ( '' !== $figure ) {
					$seen[ gmdate( 'Y-m', $at ) ][ $figure ][ $key ] = true;
				}
			}

			self::release_page( $posts );
			unset( $posts, $post );
		} while ( self::PAGE_SIZE === $size );

		return $seen;
	}

	/**
	 * The figure one history row counts for: a move from Registered to Enrolled, or to Graduated, Dropped out or
	 * Not moving forward; an enrollment made from a registration, or by a school's import at Enrolled. Any other row
	 * counts for none.
	 *
	 * @param mixed $kind The row's kind.
	 * @param mixed $data The row's data.
	 * @return string A figure, or ''.
	 */
	private static function figure_of( $kind, $data ): string {
		if ( ! is_array( $data ) ) {
			return '';
		}

		if ( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED === $kind ) {
			$to   = isset( $data['to'] ) && is_string( $data['to'] ) ? trim( $data['to'] ) : '';
			$from = isset( $data['from'] ) && is_string( $data['from'] ) ? trim( $data['from'] ) : '';

			if ( WPCPM_Enrollment_States::ENROLLED === $to && WPCPM_Enrollment_States::REGISTERED !== $from ) {
				return '';
			}

			return isset( self::MOVED_TO[ $to ] ) ? self::MOVED_TO[ $to ] : '';
		}

		if ( WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED === $kind ) {
			$made = isset( $data['made'] ) && is_string( $data['made'] ) ? trim( $data['made'] ) : '';

			return isset( self::MADE_AS[ $made ] ) ? self::MADE_AS[ $made ] : '';
		}

		return '';
	}

	/**
	 * Today, from the record: the current enrollments by track, by country and by confirmed school, and the mentors.
	 *
	 * @param array $view    The list view.
	 * @param array $counted The enrollments counted, by key.
	 * @param int   $now     A Unix time.
	 * @return array
	 */
	private static function now_from_record( array $view, array $counted, $now ): array {
		$tracks = array();

		foreach ( WPCPM_Tracks::live() as $track ) {
			$key = is_array( $track ) && isset( $track['key'] ) && is_string( $track['key'] ) ? $track['key'] : '';

			if ( 1 === preg_match( WPCPM_Track_Palette::KEY_PATTERN, $key ) ) {
				$tracks[ $key ] = 0;
			}
		}

		$confirmed  = self::confirmed();
		$schools    = array_fill_keys( array_values( $confirmed ), 0 );
		$countries  = array();
		$current    = array();
		$mentors    = array(
			WPCPM_Mentor_Records::ACTIVE   => 0,
			WPCPM_Mentor_Records::INACTIVE => 0,
		);
		$active     = array();
		$mentor_set = isset( $view['mentors'] ) && is_array( $view['mentors'] ) ? $view['mentors'] : array();

		foreach ( $mentor_set as $row ) {
			$state = is_array( $row ) && isset( $row['state'] ) && is_string( $row['state'] ) ? trim( $row['state'] ) : '';
			$key   = is_array( $row ) && isset( $row['key'] ) && is_string( $row['key'] ) ? trim( $row['key'] ) : '';

			if ( isset( $mentors[ $state ] ) ) {
				++$mentors[ $state ];
			}

			if ( WPCPM_Mentor_Records::ACTIVE === $state && WPCPM_People_Keys::is_mentor_key( $key ) ) {
				$active[ $key ] = true;
			}
		}

		foreach ( $counted as $row ) {
			if ( self::is_running( isset( $row['state'] ) ? $row['state'] : '' ) ) {
				$current[] = $row;
			}
		}

		$with  = 0;
		$later = 0;

		foreach ( $current as $row ) {
			if ( WPCPM_Program_Stats::starts_later( isset( $row['start'] ) ? $row['start'] : '', $now ) ) {
				++$later;
			}

			$track            = isset( $row['track'] ) && is_string( $row['track'] ) ? $row['track'] : '';
			$track            = 1 === preg_match( WPCPM_Track_Palette::KEY_PATTERN, $track ) ? $track : self::NONE;
			$tracks[ $track ] = ( isset( $tracks[ $track ] ) ? $tracks[ $track ] : 0 ) + 1;

			$school = isset( $row['institution'] ) && is_string( $row['institution'] ) ? $row['institution'] : '';

			if ( isset( $confirmed[ $school ] ) ) {
				++$schools[ $confirmed[ $school ] ];
			}

			$country               = self::country_of( $school );
			$countries[ $country ] = ( isset( $countries[ $country ] ) ? $countries[ $country ] : 0 ) + 1;

			$mentor = isset( $row['mentor'] ) && is_string( $row['mentor'] ) ? trim( $row['mentor'] ) : '';

			if ( isset( $active[ $mentor ] ) ) {
				++$with;
			}
		}

		return array(
			'by_track'       => self::sorted( $tracks ),
			'by_country'     => self::sorted( $countries ),
			'by_institution' => self::sorted( $schools ),
			'mentors'        => array(
				'active'                  => $mentors[ WPCPM_Mentor_Records::ACTIVE ],
				'inactive'                => $mentors[ WPCPM_Mentor_Records::INACTIVE ],
				'students_with_mentor'    => $with,
				'students_without_mentor' => count( $current ) - $with,
			),
			'starting_later' => $later,
		);
	}

	/**
	 * Today, from the copies: each confirmed school's current count from the roster the copies keep (the
	 * Institutions screen's number), and the mentors by the copies' Active flag. The rest the copies cannot give.
	 *
	 * @return array
	 */
	private static function now_from_copies(): array {
		$schools = array();

		foreach ( self::confirmed() as $record_id => $name ) {
			$schools[ $name ] = ( isset( $schools[ $name ] ) ? $schools[ $name ] : 0 ) + (int) WPCPM_Roster_Index::current_count( $record_id );
		}

		$active   = 0;
		$inactive = 0;

		// One walk of the copies' mentors, counted by state, as two asks by state would count them.
		foreach ( WPCPM_People::mentors() as $row ) {
			$state = isset( $row['state'] ) ? $row['state'] : '';

			if ( WPCPM_Mentor_Records::ACTIVE === $state ) {
				++$active;
			} elseif ( WPCPM_Mentor_Records::INACTIVE === $state ) {
				++$inactive;
			}
		}

		return array(
			'by_track'       => null,
			'by_country'     => null,
			'by_institution' => self::sorted( $schools ),
			'mentors'        => array(
				'active'                  => $active,
				'inactive'                => $inactive,
				'students_with_mentor'    => null,
				'students_without_mentor' => null,
			),
			'starting_later' => null,
		);
	}

	/**
	 * Whether an enrollment counts as current today: a current state, less Registered, which waits for a decision.
	 *
	 * @param mixed $state A state key.
	 * @return bool
	 */
	private static function is_running( $state ): bool {
		return is_string( $state ) && WPCPM_Enrollment_States::REGISTERED !== $state && WPCPM_Enrollment_States::is_current( $state );
	}

	/**
	 * Every confirmed school that is no test, as the confirmation announcer picks them, by the name of the institution
	 * it is part of (`WPCPM_Institution_Groups`): its own name for a school that stands alone. The counts are added up
	 * under that name, so the departments of one institution are one entry, before the small-count rule.
	 *
	 * @return array<string, string> Record ID => name, trimmed; a school with no name, or a name with a record ID's
	 *                               shape, left out.
	 */
	private static function confirmed(): array {
		$rows  = array();
		$index = WPCPM_Institutions_Index::rows();

		// Which institution each record is part of, worked out once from the rows just read.
		$whole = WPCPM_Institution_Groups::of_rows( $index );

		foreach ( $index as $record_id => $row ) {
			if ( ! is_array( $row ) || ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
				continue;
			}

			if ( WPCPM_Institution_Agreement::STAGE_CONFIRMED === trim( (string) ( isset( $row['stage'] ) ? $row['stage'] : '' ) ) ) {
				$rows[ (string) $record_id ] = $row;
			}
		}

		$names = array();

		foreach ( WPCPM_Test_Institutions::real_keys( $rows ) as $record_id => $row ) {
			$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';

			if ( isset( $whole[ $record_id ] ) && $whole[ $record_id ]['part'] ) {
				$name = trim( (string) $whole[ $record_id ]['name'] );
			}

			if ( '' !== $name && ! WPCPM_Mentors_Sync::is_record_id( $name ) ) {
				$names[ (string) $record_id ] = $name;
			}
		}

		return $names;
	}

	/**
	 * The country an enrollment's school is in, by name.
	 *
	 * @param string $school The enrollment's school, a record ID or ''.
	 * @return string The country's name, trimmed; `NONE` for no school, a school the index does not hold, or one with
	 *                no country.
	 */
	private static function country_of( $school ): string {
		$row     = '' === $school ? null : WPCPM_Institutions_Index::row( $school );
		$country = is_array( $row ) && isset( $row['country_name'] ) && is_scalar( $row['country_name'] ) ? trim( (string) $row['country_name'] ) : '';

		return '' === $country || WPCPM_Mentors_Sync::is_record_id( $country ) ? self::NONE : $country;
	}

	/**
	 * The feedback, from the record: for each rating and choice question of each form, the consents left out, how
	 * many enrollments hold each answer. Read in pages of 500 IDs, each page's meta primed and released.
	 *
	 * @param array $counted The enrollments counted, by key.
	 * @return array|stdClass Column => (answer => count, or an object when nobody answered), in the forms' order; an
	 *                        object when no question is counted.
	 */
	private static function feedback( array $counted ) {
		$questions = array();

		foreach ( WPCPM_Student_Feedback::forms() as $form_key => $form ) {
			foreach ( isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array() as $column => $spec ) {
				$type = is_array( $spec ) && isset( $spec['type'] ) ? $spec['type'] : '';

				// The consents are the student's answers to the school and the program, not the program's to count.
				if ( ! in_array( $type, array( 'rating', 'select' ), true ) || ( isset( $spec['group'] ) && 'permissions' === $spec['group'] ) ) {
					continue;
				}

				$questions[ (string) $column ] = array(
					'form'    => (string) $form_key,
					'answers' => self::offered( $spec ),
				);
			}
		}

		// Each question's answers at 0, in the order the question offers them, which is the answer's order.
		$counts = array();

		foreach ( $questions as $column => $question ) {
			$counts[ $column ] = array_fill_keys( $question['answers'], 0 );
		}

		$after = 0;

		do {
			$ids  = self::page(
				array(
					'post_type'   => WPCPM_Enrollments::POST_TYPE,
					'post_status' => WPCPM_Enrollments::READ_STATUSES,
					'fields'      => 'ids',
				),
				$after
			);
			$size = count( $ids );

			foreach ( $ids as $post_id ) {
				$after = (int) $post_id;
				$key   = get_post_meta( $post_id, WPCPM_Enrollments::META_KEY, true );
				$key   = is_string( $key ) ? trim( $key ) : '';

				if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) || ! isset( $counted[ $key ] ) ) {
					continue;
				}

				$feedback = get_post_meta( $post_id, WPCPM_Enrollments::META_FEEDBACK, true );

				if ( ! is_array( $feedback ) ) {
					continue;
				}

				foreach ( $questions as $column => $question ) {
					$entry   = isset( $feedback[ $question['form'] ] ) && is_array( $feedback[ $question['form'] ] ) ? $feedback[ $question['form'] ] : array();
					$answers = isset( $entry['answers'] ) && is_array( $entry['answers'] ) ? $entry['answers'] : array();
					$answer  = isset( $answers[ $column ] ) && ( is_string( $answers[ $column ] ) || is_int( $answers[ $column ] ) ) ? (string) $answers[ $column ] : '';

					// Only an answer the question offers has a place to be counted in: anything else may be typed text.
					if ( '' !== $answer && isset( $counts[ $column ][ $answer ] ) ) {
						++$counts[ $column ][ $answer ];
					}
				}
			}

			self::release_page( $ids );
			unset( $ids );
		} while ( self::PAGE_SIZE === $size );

		$out = array();

		foreach ( $counts as $column => $held ) {
			$held           = array_filter( $held );
			$out[ $column ] = empty( $held ) ? new stdClass() : $held;
		}

		return empty( $out ) ? new stdClass() : $out;
	}

	/**
	 * One page of posts or IDs above the last ID counted, with its meta primed.
	 *
	 * @param array $args  The post type, statuses and any history constraints.
	 * @param int   $after The last ID read, or 0 for the first page.
	 * @return array
	 */
	private static function page( array $args, $after ): array {
		$args  = array_merge(
			$args,
			array(
				'numberposts'            => self::PAGE_SIZE,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'suppress_filters'       => false,
				'no_found_rows'          => true,
				'cache_results'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'wpcpm_figures_page'     => true,
			)
		);
		$where = static function ( $sql, $query ) use ( $after ) {
			global $wpdb;

			return true === $query->get( 'wpcpm_figures_page' ) ? $sql . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after ) : $sql;
		};
		add_filter( 'posts_where', $where, 10, 2 );

		try {
			$rows = get_posts( $args );
		} finally {
			remove_filter( 'posts_where', $where, 10 );
		}

		$ids = array_map(
			static function ( $row ) {
				return is_object( $row ) ? (int) $row->ID : (int) $row;
			},
			$rows
		);

		if ( ! empty( $ids ) ) {
			update_meta_cache( 'post', $ids );
		}

		return $rows;
	}

	/**
	 * Let a counted page's post and meta caches go before reading another page.
	 *
	 * @param array $rows The page's posts or IDs.
	 */
	private static function release_page( array $rows ) {
		foreach ( $rows as $row ) {
			$id = is_object( $row ) ? (int) $row->ID : (int) $row;
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
	}

	/**
	 * The answers a question offers, in its order: a choice question's choices; a rating's whole numbers from 1 to its
	 * top, as text, as a rating is stored.
	 *
	 * @param array $spec The question.
	 * @return string[]
	 */
	private static function offered( array $spec ): array {
		if ( 'select' === $spec['type'] ) {
			$choices = isset( $spec['choices'] ) && is_array( $spec['choices'] ) ? $spec['choices'] : array();

			$not_empty = static function ( $piece ) {
				return '' !== (string) $piece;
			};

			return array_values( array_filter( array_map( 'strval', array_filter( $choices, 'is_scalar' ) ), $not_empty ) );
		}

		$top = isset( $spec['max'] ) ? max( 1, (int) $spec['max'] ) : 5;

		return array_map( 'strval', range( 1, $top ) );
	}

	/**
	 * A map sorted by key, `none` last; an empty map an object, so a reader always receives one.
	 *
	 * @param array $map Key => count.
	 * @return array|stdClass
	 */
	private static function sorted( array $map ) {
		$none = isset( $map[ self::NONE ] ) ? $map[ self::NONE ] : null;

		unset( $map[ self::NONE ] );
		ksort( $map, SORT_STRING );

		if ( null !== $none ) {
			$map[ self::NONE ] = $none;
		}

		return empty( $map ) ? new stdClass() : $map;
	}

	/**
	 * A month's place in the line of months: its year times twelve, plus its month counted from zero, as the
	 * applications feed walks them.
	 *
	 * @param mixed $month A key such as `2027-03`.
	 * @return int The place, or -1 for anything that is not a month of the year written that way.
	 */
	private static function month_index( $month ): int {
		if ( 1 !== preg_match( '/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $month, $found ) ) {
			return -1;
		}

		return (int) $found[1] * 12 + (int) $found[2] - 1;
	}
}
