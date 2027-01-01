<?php
/**
 * The Mentor activity view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators see how the mentors use the site and the hours they gave: a view of the Administrator
 * Dashboard's frame, at `?wpcpm_view=mentor-activity`. It took the place of the Mentor engagement card on The program and
 * of the Mentors screen's Engagement tab, whose addresses lead here.
 *
 * **The view:** the head says how many mentors are active and how many of them were seen in the last 30 days; the bar
 * holds the filter (each choice with its count, which nothing else changes), and under it, always in view, the search,
 * the period and the fields that narrow; then the card Hours by area, folded; then one table, a mentor a row, by name,
 * the name the row's one link, to the mentor's card in the Mentors view; and at the end the card of the figures about
 * everybody.
 *
 * **The period** is a month, a quarter or a semester, the month just ended when none is chosen. A mentor's calls, group
 * sessions, notes and hours are those of the period; their students and their last visit are as of now. What a mentor's
 * calls and notes come to in all is on Mentor impact.
 *
 * **Hours by area** adds up what every mentor gave in the period, whatever the other fields say
 * (`WPCPM_Mentor_Hours::sums()`). An area with fewer than five mentors, in the period or in one of its months, is marked:
 * its hours are not for publishing, as they come close to saying what one person gave. Claude's answer holds back the same.
 *
 * **No ranking:** the list opens by name, and the hours are no order of it. Nothing here scores a mentor.
 *
 * **What the row leaves out** is in the file (`matrix()`): the students before, the last sign-in, the schedule, the calls
 * with a note, the calls and sessions to come, the last note and the areas of the hours given. It holds no address.
 *
 * **Where it comes from:** the mentors' records with their answers (`WPCPM_Mentor_Hours::mentors()`), the current students
 * as the Mentors view counts them, and `WPCPM_Mentor_Engagement::report()` by the mentor's account, each read once a
 * drawing. A record with no account has no figures of an account, and its row says so.
 *
 * The dashboard draws the view only while the site keeps the record (`shown()`). It changes no record and hooks one
 * action, the file's.
 */
final class WPCPM_Mentor_Activity_View {

	/** The view's name in the dashboard's address. */
	const VIEW = 'mentor-activity';

	/** The mentors shown. */
	const ARG_SHOW = 'wpcpm_activity_show';

	/** Find: a name, an address, a username, or a record's key. */
	const ARG_FIND = 'wpcpm_activity_find';

	/** The period: a month, a quarter or a semester. */
	const ARG_PERIOD = 'wpcpm_activity_period';

	/** Narrow to the mentors `with` current students, or `without`. */
	const ARG_STUDENTS = 'wpcpm_activity_students';

	/** Narrow to the mentors who gave their hours for the period (`yes`), were asked and did not (`no`), or were not asked (`unasked`). */
	const ARG_HOURS = 'wpcpm_activity_hours';

	/** Narrow to the mentors of one of `FOLLOW`. */
	const ARG_FOLLOW = 'wpcpm_activity_follow';

	/** The card of the figures about everybody: the anchor the Mentor engagement card had, so a link to it lands here. */
	const FIGURES_ID = 'wpcpm-mentor-engagement';

	/** The card of the hours by contribution area. */
	const AREAS_ID = 'wpcpm-hours-by-area';

	/** What there is to follow up, each a view of `WPCPM_Mentor_Engagement`, as the Mentors view has them. */
	private const FOLLOW = array(
		WPCPM_Mentor_Engagement::VIEW_NO_HOURS,
		WPCPM_Mentor_Engagement::VIEW_QUIET,
		WPCPM_Mentor_Engagement::VIEW_NEVER,
		WPCPM_Mentor_Engagement::VIEW_IDLE,
	);

	/** The choices of the filter, the first the default. */
	private const SHOW = array( 'active', 'inactive', 'administrators', 'all' );

	/** The list's prefix for its sort, direction, page and rows (`WPCPM_List_State`). */
	private const PREFIX = 'wpcpm_activity';

	/** The file's action on admin-post.php, and the key its nonce is made with. */
	private const ACTION_CSV = 'wpcpm_mentor_activity_csv';

	/**
	 * Whether the dashboard has the view: only while the site keeps the record, which holds the mentors' hours.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return class_exists( 'WPCPM_Mentor_Hours' ) && class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Hook the file's handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_CSV, array( __CLASS__, 'handle_csv' ) );
	}

	/**
	 * Draw the view.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! self::shown() ) {
			return;
		}

		$asked = self::asked_all();
		$read  = self::read( $asked['period'] );
		$state = self::list_state( get_current_user_id() );
		$page  = WPCPM_List_State::slice( self::ordered( self::matching( $read['rows'], $asked ), $state ), $state );
		$first = WPCPM_List_State::args( $state, array( 'page' => 1 ) );

		self::render_head( $read['summary'], (string) ( $frame['page_name'] ?? '' ) );

		if ( is_callable( $frame['messages'] ?? null ) ) {
			call_user_func( $frame['messages'] );
		}

		$fields = self::fields( $asked );

		self::render_bar( $asked, $fields, self::counts( $read['rows'] ), $state );

		// The period is no choice to take off: it always has one.
		unset( $fields['period'] );

		$without = static function ( string $key ) use ( $asked, $first ): string {
			return self::address( array( $key => '' ) + $asked, $first );
		};

		echo WPCPM_UI::chosen( $fields, $without, self::address( array_fill_keys( array_keys( $fields ), '' ) + $asked, $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		$words = WPCPM_Mentor_Hours::period_label( $asked['period'], WPCPM_Mentor_Hours::now() );

		self::render_areas( $read['sums'], $words, $read['months'] );

		if ( $page['total'] > 0 ) {
			/* translators: %s: how many mentors the list holds. */
			$count = sprintf( _n( '%s mentor', '%s mentors', (int) $page['total'], 'wpcredits-program-manager' ), number_format_i18n( $page['total'] ) );
			/* translators: %s: a period, such as "December 2026" or "October to December 2026". */
			$note = sprintf( __( 'Calls, group sessions, notes and hours: %s.', 'wpcredits-program-manager' ), $words );

			echo WPCPM_UI::list_head( $count, self::file_form( $asked, $state, $page ), $note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part and in file_form().
		}

		if ( $page['total'] > 0 ) {
			self::render_list( $page, $state, $asked );
		} else {
			$wide = array( 'show' => 'all' ) + $asked;
			$more = 'all' === $asked['show'] ? array() : WPCPM_UI::wider( count( self::matching( $read['rows'], $wide ) ), self::tabs()['all'], self::address( $wide ) );

			echo WPCPM_UI::none_found( __( 'No mentor matches.', 'wpcredits-program-manager' ), $fields, self::tabs()[ $asked['show'] ], $more ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().
		}

		self::render_figures( $read['summary'] );
	}

	/*
	 * The rows
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every live mentor record with what the view says of it, and the figures about everybody.
	 *
	 * @param string $period A period's key.
	 * @return array{rows: array[], summary: array<string, int>, sums: array, months: string[]}
	 *               A row: `key`, `name`, `email`, `active`, `now` (the current students), `account` (the engagement
	 *               report's row, or null), and `given` (what the mentor gave in the period, as `WPCPM_Mentor_Hours::of()`,
	 *               with `months`, how many of its months they were asked about, and `said`, one of the choices of
	 *               `ARG_HOURS`). `sums`: the period's hours by area, as `WPCPM_Mentor_Hours::sums()`. `months`: the
	 *               period's months that have ended.
	 */
	private static function read( string $period ): array {
		$now      = WPCPM_Mentor_Hours::now();
		$months   = WPCPM_Mentor_Hours::months_in( $period, $now );
		$report   = WPCPM_Mentor_Engagement::report(
			$now,
			static function ( int $time ) use ( $months ): bool {
				return in_array( WPCPM_Mentor_Hours::month_of( $time ), $months, true );
			}
		);
		$accounts = array_column( $report['rows'], null, 'id' );
		$students = WPCPM_Mentors_View::current();
		$mentors  = WPCPM_Mentor_Hours::mentors();
		$asked    = WPCPM_Mentor_Hours::asked( $mentors, $months );
		$rows     = array();

		foreach ( $mentors as $mentor ) {
			$given           = WPCPM_Mentor_Hours::of( $mentor['given'], $months );
			$given['months'] = WPCPM_Mentor_Hours::months_asked( $mentor, $asked );
			$given['said']   = $given['answered'] > 0 ? 'yes' : ( $given['months'] > 0 ? 'no' : 'unasked' );

			$rows[] = array(
				'key'     => $mentor['key'],
				'name'    => '' !== trim( (string) $mentor['name'] ) ? trim( (string) $mentor['name'] ) : $mentor['key'],
				'email'   => (string) $mentor['email'],
				'active'  => WPCPM_Mentor_Records::ACTIVE === $mentor['state'],
				'now'     => (int) ( $students[ $mentor['key'] ] ?? 0 ),
				'account' => $accounts[ $mentor['user_id'] ] ?? null,
				'given'   => $given,
			);
		}

		return array(
			'rows'    => $rows,
			'summary' => $report['summary'],
			'sums'    => WPCPM_Mentor_Hours::sums( $mentors, $months ),
			'months'  => $months,
		);
	}

	/**
	 * Whether a row belongs to a choice of the filter. The active are counted as the Mentors view counts them, the
	 * Administrators who mentor among them.
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $show One of `SHOW`.
	 * @return bool
	 */
	private static function belongs( array $row, string $show ): bool {
		switch ( $show ) {
			case 'active':
				return $row['active'];
			case 'inactive':
				return ! $row['active'];
			case 'administrators':
				return null !== $row['account'] && WPCPM_Mentor_Engagement::in_view( $row['account'], WPCPM_Mentor_Engagement::VIEW_STAFF );
			default:
				return true;
		}
	}

	/**
	 * How many rows each choice of the filter holds.
	 *
	 * @param array[] $rows Rows of `read()`.
	 * @return array<string, int>
	 */
	private static function counts( array $rows ): array {
		$counts = array_fill_keys( self::SHOW, 0 );

		foreach ( $rows as $row ) {
			foreach ( self::SHOW as $show ) {
				$counts[ $show ] += self::belongs( $row, $show ) ? 1 : 0;
			}
		}

		return $counts;
	}

	/**
	 * The rows the reader's choices leave.
	 *
	 * @param array[]  $rows  Rows of `read()`.
	 * @param string[] $asked `asked_all()`.
	 * @return array[]
	 */
	private static function matching( array $rows, array $asked ): array {
		return array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $asked ): bool {
					return self::belongs( $row, $asked['show'] )
						&& self::found( $row, $asked['find'] )
						&& ( '' === $asked['students'] || ( 'with' === $asked['students'] ) === ( $row['now'] > 0 ) )
						&& ( '' === $asked['hours'] || $asked['hours'] === $row['given']['said'] )
						&& ( '' === $asked['follow'] || ( null !== $row['account'] && WPCPM_Mentor_Engagement::in_view( $row['account'], $asked['follow'] ) ) );
				}
			)
		);
	}

	/**
	 * Whether a row is found by the words asked: in the name, whatever its accents and letter case, in an address or the
	 * username, or as the record's key, letter for letter.
	 *
	 * @param array  $row  A row of `read()`.
	 * @param string $find The words; '' finds every row.
	 * @return bool
	 */
	private static function found( array $row, string $find ): bool {
		return '' === $find
			|| $find === $row['key']
			|| false !== strpos( self::fold( $row['name'] ), self::fold( $find ) )
			|| false !== stripos( $row['email'], $find )
			|| ( null !== $row['account'] && WPCPM_Mentor_Engagement::matches( $row['account'], $find ) );
	}

	/**
	 * Words as two are compared: accents taken off, lowercase, trimmed.
	 *
	 * @param string $text Words.
	 * @return string
	 */
	private static function fold( string $text ): string {
		$text = remove_accents( trim( $text ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * When a mentor was last on the site: the last visit, or the last sign-in while no visit is on record.
	 *
	 * @param array $row A row of `read()`.
	 * @return int A Unix time, 0 for none on record and for no account.
	 */
	private static function visited( array $row ): int {
		return null === $row['account'] ? 0 : ( $row['account']['last_visit'] > 0 ? $row['account']['last_visit'] : $row['account']['last_sign_in'] );
	}

	/**
	 * What sorts the list, each a column's name and what it holds. The hours are left out: nobody is ranked by them.
	 *
	 * @return array[]
	 */
	private static function sorts(): array {
		return array(
			'mentor'   => array( __( 'Mentor', 'wpcredits-program-manager' ), 'text' ),
			'now'      => array( __( 'Current students', 'wpcredits-program-manager' ), 'number' ),
			'visit'    => array( __( 'Last visit', 'wpcredits-program-manager' ), 'date' ),
			'calls'    => array( __( 'Calls', 'wpcredits-program-manager' ), 'number' ),
			'sessions' => array( __( 'Group sessions', 'wpcredits-program-manager' ), 'number' ),
			'notes'    => array( __( 'Notes', 'wpcredits-program-manager' ), 'number' ),
		);
	}

	/**
	 * What the list is sorted by, its page and its rows a page, from the address. It opens by name.
	 *
	 * @param int $user_id The reader whose rows a page are read and kept; 0 for nobody (the file).
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( int $user_id ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sorts() ), 'mentor', 'asc', null, $user_id );
	}

	/**
	 * The rows in the order asked, those it holds equal by name.
	 *
	 * @param array[] $rows  `matching()`.
	 * @param array   $state `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $rows, array $state ): array {
		$name  = static function ( array $row ): string {
			return self::fold( $row['name'] );
		};
		$count = static function ( string $key ): callable {
			return static function ( array $row ) use ( $key ) {
				return null === $row['account'] ? null : $row['account']['in'][ $key ];
			};
		};
		$rows  = WPCPM_List_State::order(
			$rows,
			array(
				'sort' => 'mentor',
				'dir'  => 'asc',
			),
			array( 'mentor' => $name )
		);

		return WPCPM_List_State::order(
			$rows,
			$state,
			array(
				'mentor'   => $name,
				'now'      => static function ( array $row ): int {
					return $row['now'];
				},
				'visit'    => static function ( array $row ): ?int {
					$time = self::visited( $row );

					return $time > 0 ? $time : null;
				},
				'calls'    => $count( 'calls' ),
				'sessions' => $count( 'sessions' ),
				'notes'    => $count( 'notes' ),
			)
		);
	}

	/*
	 * The file
	 * --------------------------------------------------------------------
	 */

	/**
	 * Send the list as a CSV file, every page of it: the nonce, the capability, the mode, then the rows.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! self::shown() ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$body = WPCPM_Institution_Export::csv( self::matrix() );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="mentor-activity-' . sanitize_key( self::asked_all()['period'] ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; each cell is quoted in csv().
		echo $body;
		exit;
	}

	/**
	 * The file's cells: the headings, then a row for each mentor the address's choices leave, in its order. A figure of an
	 * account is an empty cell for a mentor with none.
	 *
	 * @return array[]
	 */
	public static function matrix(): array {
		$asked = self::asked_all();
		$out   = array(
			array(
				__( 'Mentor', 'wpcredits-program-manager' ),
				__( 'State', 'wpcredits-program-manager' ),
				__( 'Administrator', 'wpcredits-program-manager' ),
				__( 'Period', 'wpcredits-program-manager' ),
				__( 'Hours given', 'wpcredits-program-manager' ),
				__( 'Areas of the hours given', 'wpcredits-program-manager' ),
				__( 'Calls', 'wpcredits-program-manager' ),
				__( 'Calls with a note', 'wpcredits-program-manager' ),
				__( 'Group sessions', 'wpcredits-program-manager' ),
				__( 'Notes', 'wpcredits-program-manager' ),
				__( 'Current students', 'wpcredits-program-manager' ),
				__( 'Students before', 'wpcredits-program-manager' ),
				__( 'Last visit', 'wpcredits-program-manager' ),
				__( 'Last sign-in', 'wpcredits-program-manager' ),
				__( 'Schedule', 'wpcredits-program-manager' ),
				__( 'Calls to come', 'wpcredits-program-manager' ),
				__( 'Group sessions to come', 'wpcredits-program-manager' ),
				__( 'Last note', 'wpcredits-program-manager' ),
			),
		);
		$words = WPCPM_Mentor_Hours::period_label( $asked['period'], WPCPM_Mentor_Hours::now() );
		$day   = static function ( int $time ): string {
			return $time > 0 ? (string) wp_date( 'Y-m-d', $time ) : '';
		};

		foreach ( self::ordered( self::matching( self::read( $asked['period'] )['rows'], $asked ), self::list_state( 0 ) ) as $row ) {
			$cells = array(
				$row['name'],
				self::state_words( $row ),
				'',
				$words,
				$row['given']['answered'] > 0 ? (string) $row['given']['hours'] : self::silence( $row['given'] ),
				implode( ', ', $row['given']['areas'] ),
				'',
				'',
				'',
				'',
				(string) $row['now'],
				'',
				'',
				'',
				'',
				'',
				'',
				'',
			);

			if ( null !== $row['account'] ) {
				$of    = $row['account'];
				$cells = array(
					2  => $of['staff'] ? __( 'Yes', 'wpcredits-program-manager' ) : __( 'No', 'wpcredits-program-manager' ),
					6  => (string) $of['in']['calls'],
					7  => (string) $of['in']['noted'],
					8  => (string) $of['in']['sessions'],
					9  => (string) $of['in']['notes'],
					11 => (string) $of['students_past'],
					12 => $day( $of['last_visit'] ),
					13 => $day( $of['last_sign_in'] ),
					14 => WPCPM_Mentor_Engagement::schedule_label( $of ),
					15 => (string) $of['calls_upcoming'],
					16 => (string) $of['sessions_upcoming'],
					17 => $day( $of['last_note'] ),
				) + $cells;
				ksort( $cells );
			}

			$out[] = $cells;
		}

		return $out;
	}

	/**
	 * The form that asks for the file, with what the list holds.
	 *
	 * @param string[] $asked `asked_all()`.
	 * @param array    $state `list_state()`.
	 * @param array    $page  `WPCPM_List_State::slice()`.
	 * @return string Escaped markup.
	 */
	private static function file_form( array $asked, array $state, array $page ): string {
		$held = array( 'action' => self::ACTION_CSV );

		foreach ( self::args() as $key => $name ) {
			$held[ $name ] = $asked[ $key ];
		}

		$held[ self::PREFIX . '_sort' ] = $state['sort'];
		$held[ self::PREFIX . '_dir' ]  = $state['dir'];

		return '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . WPCPM_UI::hidden_fields( '', $held )
			. WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button( (int) $page['total'], (int) $page['pages'] ) . '</form>';
	}

	/*
	 * The reader's choices
	 * --------------------------------------------------------------------
	 */

	/**
	 * The view's arguments, each by the name its choice has here.
	 *
	 * @return array<string, string>
	 */
	private static function args(): array {
		return array(
			'show'     => self::ARG_SHOW,
			'find'     => self::ARG_FIND,
			'period'   => self::ARG_PERIOD,
			'students' => self::ARG_STUDENTS,
			'hours'    => self::ARG_HOURS,
			'follow'   => self::ARG_FOLLOW,
		);
	}

	/**
	 * What the address asks, each choice one the view has: the filter's first and the month just ended when it asks for
	 * neither or for one that is not there, '' for the rest.
	 *
	 * @return array<string, string> By the keys of `args()`.
	 */
	private static function asked_all(): array {
		$asked   = array_map( array( __CLASS__, 'asked' ), self::args() );
		$periods = WPCPM_Mentor_Hours::periods( WPCPM_Mentor_Hours::now() );
		$one     = static function ( string $value, array $known, string $other = '' ): string {
			return in_array( $value, $known, true ) ? $value : $other;
		};

		return array(
			'show'     => $one( $asked['show'], self::SHOW, self::SHOW[0] ),
			'find'     => $asked['find'],
			'period'   => $one( $asked['period'], array_merge( ...array_values( $periods ) ), $periods['months'][0] ),
			'students' => $one( $asked['students'], array( 'with', 'without' ) ),
			'hours'    => $one( $asked['hours'], array( 'yes', 'no', 'unasked' ) ),
			'follow'   => $one( $asked['follow'], self::FOLLOW ),
		);
	}

	/**
	 * A GET argument, a view to read, which changes nothing.
	 *
	 * @param string $name The argument.
	 * @return string The value as typed, cleaned and trimmed; '' when it is not asked.
	 */
	private static function asked( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below.
		return trim( sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) );
	}

	/**
	 * The list's address with the reader's choices, then the sort, the page and the rows. What the view opens with is left
	 * out.
	 *
	 * @param string[] $asked     `asked_all()`.
	 * @param array    $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( array $asked, array $list_args = array() ): string {
		$args = array();

		foreach ( self::args() as $key => $name ) {
			$args[ $name ] = $asked[ $key ];
		}

		$args[ self::ARG_SHOW ]   = self::SHOW[0] === $asked['show'] ? '' : $asked['show'];
		$args[ self::ARG_PERIOD ] = WPCPM_Mentor_Hours::ended( WPCPM_Mentor_Hours::now(), 1 )[0] === $asked['period'] ? '' : $asked['period'];

		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $args + $list_args );
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title, and how many mentors are active and were seen lately.
	 *
	 * @param array  $summary   The engagement report's `summary`.
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( array $summary, string $page_name ): void {
		$everyone = WPCPM_Mentor_Engagement::everyone( $summary );

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'Mentor activity', 'wpcredits-program-manager' ) );
		printf( '<p class="wpcpm-head__lede">%s</p>', esc_html( WPCPM_Administrators_Cards::mentor_engagement_phrase( $everyone['active'], $everyone['seen_30'] ) . '.' ) );
		echo '</div></header>';
	}

	/**
	 * The filter's tabs, in their order, each with its name.
	 *
	 * @return string[]
	 */
	private static function tabs(): array {
		return array(
			'active'         => __( 'Active', 'wpcredits-program-manager' ),
			'inactive'       => __( 'Inactive', 'wpcredits-program-manager' ),
			'administrators' => __( 'Administrators', 'wpcredits-program-manager' ),
			'all'            => __( 'All', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The filter and, under it, the fields, in one GET form with one button. The form keeps the choice shown; Sort by, which
	 * the sheet shows only where the table stacks its rows, carries the sort through it at every width.
	 *
	 * @param string[] $asked  `asked_all()`.
	 * @param array[]  $fields `fields()`.
	 * @param int[]    $counts `counts()`.
	 * @param array    $state  `list_state()`.
	 */
	private static function render_bar( array $asked, array $fields, array $counts, array $state ): void {
		$items = array();

		foreach ( self::tabs() as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				'href'    => self::address( array( 'show' => $key ) + $asked, WPCPM_List_State::args( $state, array( 'page' => 1 ) ) ),
				'current' => $asked['show'] === $key,
			);
		}

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-mentor-activity-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sorts(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
				'wide'    => true,
			)
		);
		$held    = array(
			WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW,
			self::ARG_SHOW                           => $asked['show'],
		);

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo '<form method="get" role="search">' . WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $held );
		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>';
		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>';
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The list's fields: the search, the period, then what narrows the list.
	 *
	 * @param string[] $asked `asked_all()`.
	 * @return array[] As `WPCPM_UI::narrow()` takes them, by their keys.
	 */
	private static function fields( array $asked ): array {
		$all    = __( 'All', 'wpcredits-program-manager' );
		$now    = WPCPM_Mentor_Hours::now();
		$groups = array(
			'months'    => __( 'Months', 'wpcredits-program-manager' ),
			'quarters'  => __( 'Quarters', 'wpcredits-program-manager' ),
			'semesters' => __( 'Semesters', 'wpcredits-program-manager' ),
		);
		$spans  = array();

		foreach ( WPCPM_Mentor_Hours::periods( $now ) as $kind => $periods ) {
			$options = array();

			foreach ( $periods as $period ) {
				// A month by its short name, which the field's box has room for at every width; the line over the list says it in full.
				$options[ $period ] = 'months' === $kind ? WPCPM_Mentor_Hours::month_words( $period, 'M Y' ) : WPCPM_Mentor_Hours::period_label( $period, $now );
			}

			$spans[] = array(
				'label'   => $groups[ $kind ],
				'options' => $options,
			);
		}

		$fields = array(
			'find'     => array(
				'label' => __( 'Find a mentor', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'attrs' => array( 'placeholder' => __( 'Name, email or username', 'wpcredits-program-manager' ) ),
			),
			'period'   => array(
				'label'   => __( 'Period', 'wpcredits-program-manager' ),
				'options' => $spans,
			),
			'students' => array(
				'label'   => __( 'Students', 'wpcredits-program-manager' ),
				'options' => array(
					''        => $all,
					'with'    => __( 'With current students', 'wpcredits-program-manager' ),
					'without' => __( 'With no current student', 'wpcredits-program-manager' ),
				),
			),
			'hours'    => array(
				'label'   => __( 'Hours given', 'wpcredits-program-manager' ),
				'options' => array(
					''        => $all,
					'yes'     => __( 'Answered', 'wpcredits-program-manager' ),
					'no'      => __( 'Not answered', 'wpcredits-program-manager' ),
					'unasked' => __( 'Not asked', 'wpcredits-program-manager' ),
				),
			),
			'follow'   => array(
				'label'   => __( 'Follow up', 'wpcredits-program-manager' ),
				'options' => array( '' => $all ) + array_replace( array_fill_keys( self::FOLLOW, '' ), array_intersect_key( WPCPM_Mentor_Engagement::views(), array_flip( self::FOLLOW ) ) ),
			),
		);

		foreach ( $fields as $key => $field ) {
			$fields[ $key ] = $field + array(
				'key'   => $key,
				'id'    => 'wpcpm-mentor-activity-' . $key,
				'name'  => self::args()[ $key ],
				'type'  => 'select',
				'value' => $asked[ $key ],
			);
		}

		return $fields;
	}

	/**
	 * A state in words.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function state_words( array $row ): string {
		return $row['active'] ? __( 'Active', 'wpcredits-program-manager' ) : __( 'Inactive', 'wpcredits-program-manager' );
	}

	/**
	 * The table, a mentor a row, and under it the paging line and what the file adds.
	 *
	 * @param array    $page  `WPCPM_List_State::slice()`.
	 * @param array    $state `list_state()`.
	 * @param string[] $asked `asked_all()`.
	 */
	private static function render_list( array $page, array $state, array $asked ): void {
		$kinds   = array(
			'text'   => 'text',
			'date'   => 'date',
			'number' => 'num',
		);
		$columns = array();

		foreach ( self::sorts() as $key => $of ) {
			$columns[ $key ] = array(
				'key'   => $key,
				'label' => $of[0],
				'kind'  => $kinds[ $of[1] ],
				'sorts' => $key,
			);
		}

		$columns['mentor']['header'] = 'row';
		$columns['hours']            = array(
			'key'   => 'hours',
			'label' => __( 'Hours given', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$columns['state']            = array(
			'key'   => 'state',
			'label' => __( 'State', 'wpcredits-program-manager' ),
			'kind'  => 'short',
			'joins' => true,
		);

		$address = static function ( array $list_args ) use ( $asked ): string {
			return self::address( $asked, $list_args );
		};
		$card    = (string) WPCPM_Administrators_Dashboard::view_url( 'mentors' );
		$out     = WPCPM_UI::table_open(
			WPCPM_List_State::columns( array_values( $columns ), $state, $address ),
			array(
				'caption' => __( 'Mentors', 'wpcredits-program-manager' ),
				'wide'    => true,
			)
		);

		foreach ( $page['rows'] as $row ) {
			$link = '<a href="' . esc_url( add_query_arg( WPCPM_Administrators_Dashboard::ARG_MENTOR, $row['key'], $card ) ) . '">' . WPCPM_UI::breakable( $row['name'] ) . '</a>';
			$also = self::belongs( $row, 'administrators' ) ? WPCPM_UI::cell_sub( __( 'Administrator', 'wpcredits-program-manager' ) ) : '';
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $columns['mentor'], $link . $also );
			$out .= WPCPM_UI::cell( $columns['now'], esc_html( number_format_i18n( $row['now'] ) ) );
			$out .= self::visit_cell( $columns['visit'], $row );

			foreach ( array( 'calls', 'sessions', 'notes' ) as $key ) {
				$out .= WPCPM_UI::cell( $columns[ $key ], null === $row['account'] ? '' : esc_html( number_format_i18n( $row['account']['in'][ $key ] ) ) );
			}

			$out .= self::hours_cell( $columns['hours'], $row['given'] );
			$out .= WPCPM_UI::cell( $columns['state'], WPCPM_Mentors_View::state_tag( $row['active'] ? WPCPM_Mentor_Records::ACTIVE : WPCPM_Mentor_Records::INACTIVE ) );
			$out .= WPCPM_UI::row_close();
		}

		$out .= WPCPM_UI::table_close() . WPCPM_List_State::paging( __( 'Mentors, pages', 'wpcredits-program-manager' ), $state, $page, $address );

		echo $out . WPCPM_UI::intro( __( 'The file also holds the areas of the hours given, and each mentor\'s schedule, last sign-in, students before, last note, calls with a note, and the calls and group sessions to come.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The day a mentor was last on the site, or why there is none.
	 *
	 * @param array $column The column.
	 * @param array $row    A row of `read()`.
	 * @return string Escaped markup.
	 */
	private static function visit_cell( array $column, array $row ): string {
		$time = self::visited( $row );

		if ( $time < 1 ) {
			return WPCPM_UI::cell( $column, null === $row['account'] ? esc_html__( 'No account', 'wpcredits-program-manager' ) : esc_html__( 'Not on record', 'wpcredits-program-manager' ), 'empty' );
		}

		// A sign-in from before the site began to record visits.
		return WPCPM_UI::cell( $column, WPCPM_UI::whole( WPCPM_Dates::day( $time ) ) . ( $row['account']['last_visit'] > 0 ? '' : WPCPM_UI::cell_sub( __( 'last sign-in', 'wpcredits-program-manager' ) ) ) );
	}

	/**
	 * Why a mentor has no hours in the period: they did not answer, or nobody asked them.
	 *
	 * @param array $given A row's `given`.
	 * @return string
	 */
	private static function silence( array $given ): string {
		return 'no' === $given['said'] ? __( 'Not answered', 'wpcredits-program-manager' ) : __( 'Not asked', 'wpcredits-program-manager' );
	}

	/**
	 * The hours a mentor gave in the period, and for how many of the months they were asked about when not for all; or why
	 * there are none.
	 *
	 * @param array $column The column.
	 * @param array $given  A row's `given`.
	 * @return string Escaped markup.
	 */
	private static function hours_cell( array $column, array $given ): string {
		if ( $given['answered'] < 1 ) {
			return WPCPM_UI::cell( $column, esc_html( self::silence( $given ) ), 'empty' );
		}

		$months = '';

		if ( $given['answered'] < $given['months'] ) {
			/* translators: 1: how many months a mentor answered, 2: how many months they were asked about. */
			$months = WPCPM_UI::cell_sub( '', WPCPM_UI::whole( sprintf( __( '%1$s of %2$s months', 'wpcredits-program-manager' ), number_format_i18n( $given['answered'] ), number_format_i18n( $given['months'] ) ) ) );
		}

		return WPCPM_UI::cell( $column, esc_html( WPCPM_Mentor_Hours::words( $given['hours'] ) ) . $months );
	}

	/**
	 * The card Hours by area: how much every mentor gave in the period and how many answered, in its head; then a row an
	 * area, the most hours first, and last the hours with no area. Mentors who were not asked are not said to be silent: a
	 * period names its months that were asked about when not all were.
	 *
	 * @param array    $sums   `WPCPM_Mentor_Hours::sums()`.
	 * @param string   $words  The period, in words.
	 * @param string[] $months The period's months that have ended.
	 */
	private static function render_areas( array $sums, string $words, array $months ): void {
		$rows = $sums['areas'];
		$body = '';

		if ( $sums['none']['mentors'] > 0 ) {
			$rows[] = array( 'name' => __( 'No area given', 'wpcredits-program-manager' ) ) + $sums['none'];
		}

		if ( $sums['answered'] > 0 ) {
			$phrase = sprintf(
				/* translators: 1: a period, such as "December 2026", 2: a number of hours with its word, such as "212 hours", 3: how many mentors answered, 4: how many were asked. */
				_n( '%1$s: %2$s, from %3$s of %4$s mentor', '%1$s: %2$s, from %3$s of %4$s mentors', $sums['asked'], 'wpcredits-program-manager' ),
				$words,
				WPCPM_Mentor_Hours::words( $sums['total'] ),
				number_format_i18n( $sums['answered'] ),
				number_format_i18n( $sums['asked'] )
			);

			if ( array() === $rows ) {
				/* translators: %s: a period, such as "December 2026". */
				$body = WPCPM_UI::intro( sprintf( __( 'Whoever answered gave no hours in %s.', 'wpcredits-program-manager' ), $words ), 'muted' );
			} else {
				$body = WPCPM_UI::intro( __( 'Of every mentor, whatever is chosen above but the period. Hours that name two or three areas are shared equally between them.', 'wpcredits-program-manager' ), 'muted' ) . self::areas_table( $rows );
			}
		} elseif ( $sums['asked'] > 0 ) {
			/* translators: %s: a period, such as "December 2026". */
			$phrase = sprintf( __( '%s: nobody has answered', 'wpcredits-program-manager' ), $words );
			$body   = WPCPM_UI::intro(
				sprintf(
					/* translators: 1: how many mentors could have answered, 2: a period, such as "December 2026". */
					_n( 'None of %1$s mentor gave their hours for %2$s.', 'None of %1$s mentors gave their hours for %2$s.', $sums['asked'], 'wpcredits-program-manager' ),
					number_format_i18n( $sums['asked'] ),
					$words
				),
				'muted'
			);
		} elseif ( WPCPM_Mentor_Hours::asks() ) {
			$first = WPCPM_Mentor_Hours::first_asked();

			/* translators: %s: a period, such as "December 2026". */
			$phrase = sprintf( __( '%s: nobody was asked', 'wpcredits-program-manager' ), $words );
			/* translators: %s: a period, such as "December 2026". */
			$body = sprintf( __( 'Mentors were not asked for their hours for %s.', 'wpcredits-program-manager' ), $words );

			if ( $first > max( $months ) ) {
				/* translators: %s: a month, such as "December 2026". */
				$body .= ' ' . sprintf( __( 'The first month asked about is %s.', 'wpcredits-program-manager' ), WPCPM_Mentor_Hours::month_words( $first ) );
			}

			$body = WPCPM_UI::intro( $body, 'muted' );
		} else {
			$phrase = __( 'Mentors are not asked for their hours', 'wpcredits-program-manager' );
		}

		if ( $sums['asked'] > 0 && array() !== $sums['months'] && count( $sums['months'] ) < count( $months ) ) {
			$about = implode( ', ', array_map( array( 'WPCPM_Mentor_Hours', 'month_words' ), $sums['months'] ) );
			/* translators: %s: months, such as "November 2026, December 2026". */
			$body = WPCPM_UI::intro( sprintf( __( 'Months mentors were asked about: %s.', 'wpcredits-program-manager' ), $about ), 'muted' ) . $body;
		}

		if ( ! WPCPM_Mentor_Hours::asks() ) {
			$body .= WPCPM_UI::intro( '', '', '', esc_html__( 'Mentors are not asked for their hours now.', 'wpcredits-program-manager' ) . ' ' . WPCPM_Settings_View::link( 'mentors-on-program', __( 'Open Mentors on the program', 'wpcredits-program-manager' ) ) );
		}

		$card = array(
			'id'     => self::AREAS_ID,
			'title'  => __( 'Hours by area', 'wpcredits-program-manager' ),
			'folds'  => true,
			'phrase' => $phrase,
		);

		echo WPCPM_UI::card_open( $card ) . $body . WPCPM_UI::card_close( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The areas as a table, those with too few mentors marked.
	 *
	 * @param array[] $rows Each `name`, `hours`, `mentors`, `small` and `held`.
	 * @return string Escaped markup.
	 */
	private static function areas_table( array $rows ): string {
		$area    = array(
			'key'    => 'area',
			'label'  => __( 'Area', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$hours   = array(
			'key'   => 'hours',
			'label' => __( 'Hours', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$mentors = array(
			'key'   => 'mentors',
			'label' => __( 'Mentors', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$out     = WPCPM_UI::table_open( array( $area, $hours, $mentors ), array( 'caption' => __( 'Hours by area', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$mark = '';

			// Five is WPCPM_Mentor_Impact::SMALL_AREA.
			if ( $row['held'] ) {
				$mark = WPCPM_UI::cell_sub(
					$row['small']
						? __( 'Fewer than five mentors: too small to publish', 'wpcredits-program-manager' )
						: __( 'Fewer than five mentors in one of the months: too small to publish', 'wpcredits-program-manager' )
				);
			}

			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $area, WPCPM_UI::breakable( $row['name'] ) . $mark );
			$out .= WPCPM_UI::cell( $hours, esc_html( WPCPM_Mentor_Hours::number( $row['hours'] ) ) );
			$out .= WPCPM_UI::cell( $mentors, esc_html( number_format_i18n( $row['mentors'] ) ) ) . WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * The figures about everybody, as the Mentor engagement card had them, folded.
	 *
	 * @param array $summary The engagement report's `summary`.
	 */
	private static function render_figures( array $summary ): void {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo WPCPM_UI::card_open(
			array(
				'id'     => self::FIGURES_ID,
				'title'  => __( 'Mentor engagement', 'wpcredits-program-manager' ),
				'folds'  => true,
				'phrase' => __( 'Visits, students, calls and notes to date', 'wpcredits-program-manager' ),
			)
		);
		echo WPCPM_Administrators_Cards::mentor_engagement_tiles( $summary ) . WPCPM_UI::card_close( true );
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
