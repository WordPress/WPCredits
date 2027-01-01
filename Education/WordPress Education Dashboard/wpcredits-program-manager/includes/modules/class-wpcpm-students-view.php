<?php
/**
 * The Students view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators see every live enrollment of the site's record: a view of the Administrator Dashboard's frame,
 * at `?wpcpm_view=students`, with each enrollment's student, track, state, mentor, start and hours, shown by state,
 * narrowed by track, institution, mentor, country, Administrator and start day, and found by name, address or
 * WordPress.org username. Each row's name opens the enrollment's card (`ARG_ENROLLMENT`).
 *
 * **Sorted and paged.** A column's heading sorts the list by it, and a second press reverses it; the list is drawn a
 * page at a time, 20, 50 or 100 rows. What the list is sorted by, its page and its rows are `WPCPM_List_State`'s, under
 * the prefix `wpcpm_students`; every link the view draws keeps the state shown, the search, the narrowing and the sort.
 * A student's country and Administrator are their institution's: the country the institutions' index holds for it, and
 * the Administrators who look after the school (`WPCPM_Institution_Talks_View::looked_after_by()`).
 *
 * The view is the Mentors view's twin and is drawn from the same shared parts in the same order: the head, the frame's
 * messages, the muted line that says the record is read only (with the setting off), the bar in one GET form (the filter,
 * then the search, then the fields that narrow the list, always in view), the table, or one line when nothing matches. It has no CSS of its
 * own.
 *
 * **What "Current" means here.** The filter's Current is the list's own: Enrolled, Paused and Pending graduation. The
 * store's one-current rule (`WPCPM_Enrollment_States::current_states()`) also counts Waiting for a decision as current,
 * and that state has its own filter here; nobody should take this filter for the rule.
 *
 * **Where the rows come from:** the list view (`WPCPM_People_Views::list_view()`), read once a request, never a record at
 * a time, and no post meta at all: an answer, a note or an accessibility need is in no row and can never be found. The
 * institutions' names come from the institutions' index, read once; the mentors' names from the list's own mentors. The
 * address and the username are matched and never carried into a row.
 *
 * **The CSV.** With the site keeping the record, the foot of the view downloads the list as it is shown, with the filter,
 * the find, the narrowing and the sort it was asked with, and every page of it: reference, student, track, state, institution, mentor, start date and end
 * date, and no other column, so no address, username, answer, note, accessibility need or hours leaves the site in it. The
 * handler (`handle_csv()`, hooked by `init()`) checks the nonce, then the capability, then the mode, before any row is
 * read; the foot's form is the only thing that asks for it. The end date is the one meta value it reads, by one query
 * for each lot of 500 posts; no history and no hours are read for the file; it is built in memory and streamed, never
 * written to disk.
 *
 * The view writes nothing, asks Airtable nothing and hooks one action: the CSV's.
 */
final class WPCPM_Students_View {

	/** The view's name in the dashboard's address. */
	private const VIEW = 'students';

	/** The enrollment's card, by the enrollment's key. */
	private const ARG_ENROLLMENT = 'wpcpm_enrollment';

	/** The filter shown. */
	private const ARG_SHOW = 'wpcpm_students_show';

	/** Find: words, an address or a WordPress.org username. */
	private const ARG_FIND = 'wpcpm_students_find';

	/** Narrow the list to one track. */
	private const ARG_TRACK = 'wpcpm_students_track';

	/** Narrow the list to one institution. */
	private const ARG_INSTITUTION = 'wpcpm_students_institution';

	/** Narrow the list to one mentor. */
	private const ARG_MENTOR_OF = 'wpcpm_students_mentor';

	/** The address's argument for the country the list is narrowed to: a Countries record ID, or `none`. */
	private const ARG_COUNTRY = 'wpcpm_students_country';

	/** The address's argument for the Administrator the list is narrowed to: an account's ID. */
	private const ARG_ADMIN = 'wpcpm_students_admin';

	/** The address's argument for the invitation the list is narrowed to. */
	private const ARG_INVITE = WPCPM_Student_Invites::ARG;

	/** The address's arguments for the start days the list is narrowed to, each `Y-m-d`, both included. */
	private const ARG_FROM = 'wpcpm_students_from';
	private const ARG_TO   = 'wpcpm_students_to';

	/** The list's prefix for its sort, direction, page and rows (`WPCPM_List_State`). */
	private const PREFIX = 'wpcpm_students';

	/** The sort, and the column, that the list has at Pending graduation alone: how long each has waited. */
	private const WAITING = 'waiting';

	/** The sort, and the column, that the list has while the field Invitation holds a choice: the day each was invited. */
	private const INVITED = 'invited';

	/** The CSV's action on admin-post.php, and the key its nonce is made with. */
	private const ACTION_CSV = 'wpcpm_students_csv';

	/** How many posts one query of the end date asks for. */
	private const END_LOT = 500;

	/** What a narrowing says for "none recorded". */
	private const NONE = 'none';

	/** The filters, the first the default. */
	private const SHOW = array( 'current', 'registered', 'paused', 'pending', 'graduated', 'left', 'all' );

	/**
	 * The list view, read once for the request.
	 *
	 * @var array|null
	 */
	private static $list = null;

	/**
	 * The institutions' names by record ID, read once for the request.
	 *
	 * @var array|null
	 */
	private static $schools = null;

	/**
	 * The live tracks by key, read once for the request.
	 *
	 * @var array|null
	 */
	private static $tracks = null;

	/**
	 * Each institution's country by record ID (`id`, a Countries record ID, and `name`), read with the names.
	 *
	 * @var array|null
	 */
	private static $lands = null;

	/**
	 * The institutions an Administrator's talks count as theirs, by the account asked: record ID => true.
	 *
	 * @var array
	 */
	private static $mine = array();

	/**
	 * The states' words and tones, read once for the request.
	 *
	 * @var array|null
	 */
	private static $states = null;

	/**
	 * Hook the CSV's handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_CSV, array( __CLASS__, 'handle_csv' ) );
	}

	/**
	 * Forget what was read, so the next call reads the list view again (a suite that changes the record between drawings).
	 */
	public static function forget() {
		self::$list    = null;
		self::$schools = null;
		self::$tracks  = null;
		self::$states  = null;
		self::$lands   = null;
		self::$mine    = array();
	}

	/**
	 * Draw the view, or an enrollment's card when one is asked for.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes and the card slot, after the head).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		$key = self::asked( self::ARG_ENROLLMENT );

		if ( '' !== $key && class_exists( 'WPCPM_Enrollment_Card' ) ) {
			WPCPM_Enrollment_Card::render( $key, $frame );

			return;
		}

		$show   = self::shown();
		$find   = self::asked( self::ARG_FIND );
		$narrow = self::narrowed();
		$counts = self::counts();
		$state  = self::list_state( get_current_user_id() );

		// The list's address with some choices: the state shown (left out when it is the one the list opens with), the
		// search and the narrowing, then the sort, the page and the rows.
		$to = static function ( string $words, array $by, array $list_args ) use ( $show ): string {
			return self::address( 'current' === $show ? '' : $show, $words, $by, $list_args );
		};
		// One choice changed: the state and the sort stay, and the list starts at its first page.
		$first = WPCPM_List_State::args( $state, array( 'page' => 1 ) );

		$here = $to( $find, $narrow, WPCPM_List_State::args( $state ) );

		// A press for several students opens its own page in the list's place, to check before it is done.
		if ( WPCPM_People::on_site() && WPCPM_Students_Bulk_View::render_check( $here, (string) $frame['page_name'] ) ) {
			return;
		}

		self::render_head( $counts, (string) $frame['page_name'] . self::whose( $to, $find, $narrow, $first ) );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		WPCPM_Students_Bulk_View::render_outcome( WPCPM_Students_Bulk_View::is_asked() );
		WPCPM_Student_Invites::messages( $narrow['invite'], $here );

		if ( ! WPCPM_People::on_site() ) {
			echo WPCPM_UI::intro( self::read_only_line(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		// The rows the choices leave, in the order asked, and of them the page asked: only its rows are shaped.
		$picked = self::ordered( self::picked( $show, $find, $narrow ), $state );
		$page   = WPCPM_List_State::slice( $picked, $state );
		$rows   = array();

		foreach ( self::with_waiting( $page['rows'] ) as $row ) {
			$rows[] = self::shaped( $row ) + array(
				'waits'   => self::waits( $row ),
				'account' => (int) ( $row['user_id'] ?? 0 ),
				'post_id' => (int) ( $row['post_id'] ?? 0 ),
			);
		}

		$link    = static function ( array $list_args ) use ( $to, $find, $narrow ): string {
			return $to( $find, $narrow, $list_args );
		};
		$without = static function ( string $key ) use ( $to, $find, $narrow, $first ): string {
			return 'find' === $key ? $to( '', $narrow, $first ) : $to( $find, array_merge( $narrow, array( $key => '' ) ), $first );
		};
		$fields  = self::fields( $find, $narrow );
		$total   = (int) $page['total'];

		self::render_bar( $show, $find, $narrow, $fields, $counts, $state );
		echo WPCPM_UI::chosen( $fields, $without, $to( '', array_fill_keys( array_keys( $narrow ), '' ), $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( $total < 1 ) {
			$all  = self::tabs()['all'];
			$more = 'all' === $show ? array() : WPCPM_UI::wider( count( self::picked( 'all', $find, $narrow ) ), $all, self::address( 'all', $find, $narrow ) );

			echo WPCPM_UI::none_found( __( 'No student matches.', 'wpcredits-program-manager' ), $fields, self::tabs()[ $show ], $more ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		/* translators: %s: how many enrollments the list holds. */
		$count = sprintf( _n( '%s enrollment', '%s enrollments', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) );
		$notes = array();

		// Current holds the paused and the pending, who have tabs of their own, so the tabs add up to more than All. Said
		// where the two numbers are read, and only while there is such a student.
		if ( in_array( $show, array( 'current', 'all' ), true ) && $counts['paused'] + $counts['pending'] > 0 ) {
			$notes[] = __( 'Current includes Paused and Pending graduation.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_People::on_site() ) {
			$notes[] = __( 'Press a name to open one student and change their track, mentor or dates.', 'wpcredits-program-manager' );
		}

		echo WPCPM_UI::list_head( $count, self::file_form( $show, $find, $narrow, $state, $page ), implode( ' ', $notes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in file_form().
		self::render_list( $rows, $state, $page, $link, $narrow['invite'], $picked );
	}

	/**
	 * The line that says the record is read only until the switch.
	 *
	 * @return string
	 */
	private static function read_only_line(): string {
		return __( 'Read only: the site does not keep the record now. Change students and mentors in Airtable.', 'wpcredits-program-manager' );
	}

	/**
	 * The enrollments shown: those of a filter, then those the narrowing keeps, then those that match the words asked
	 * for, by name.
	 *
	 * @param string $show   A filter's key; anything else is `current`.
	 * @param string $find   Words, an address, a WordPress.org username or a record's ID; '' for none.
	 * @param array  $narrow `track` (a track's key), `institution` (a record ID), `mentor` (a mentor's key) and
	 *                       `country` (the Countries record ID of the student's institution), each compared trimmed and
	 *                       exactly, `none` for the enrollments with none; `admin` (an Administrator's account ID: the
	 *                       students of the schools that Administrator's talks count as theirs; anything else finds
	 *                       nobody); `invite` (`WPCPM_Student_Invites`: never invited, or invited); `from` and `to` (start days, `Y-m-d`, both included: while either is asked an
	 *                       enrollment with no start day is left out; a day that is none narrows nothing). '' or missing
	 *                       for no narrowing.
	 * @return array[] Each: key, name, track (its name), state, institution (its name), mentor (their name), start (the
	 *                 day as stored), hours (in words), unconfirmed (whether a waiting enrollment came from a
	 *                 registration whose address nobody confirmed). Empty values are ''.
	 */
	public static function rows( $show = 'current', $find = '', array $narrow = array() ): array {
		$out = array();

		foreach ( self::picked( $show, $find, $narrow ) as $row ) {
			$out[] = self::shaped( $row );
		}

		return $out;
	}

	/**
	 * The list's rows a filter, a narrowing and a find keep, as the list view holds them, in the order they are shown.
	 *
	 * @param string $show   See `rows()`.
	 * @param string $find   See `rows()`.
	 * @param array  $narrow See `rows()`.
	 * @return array[] Rows of the list view.
	 */
	private static function picked( $show, $find, array $narrow ): array {
		$show   = in_array( $show, self::SHOW, true ) ? $show : 'current';
		$find   = trim( (string) $find );
		$states = self::states_of( $show );
		$track  = self::narrow_value( $narrow, 'track' );
		$school = self::narrow_value( $narrow, 'institution' );
		$mentor = self::narrow_value( $narrow, 'mentor' );
		$land   = self::narrow_value( $narrow, 'country' );
		$admin  = self::narrow_value( $narrow, 'admin' );
		$theirs = '' !== $admin ? self::schools_of( $admin ) : array();
		$from   = self::day_of( self::narrow_value( $narrow, 'from' ) );
		$to     = self::day_of( self::narrow_value( $narrow, 'to' ) );
		$invite = WPCPM_Student_Invites::choice( self::narrow_value( $narrow, 'invite' ) );
		$people = '' !== $invite ? WPCPM_Student_Invites::holds( $invite ) : array();
		$words  = '' !== $find ? self::fold( $find ) : '';
		$mail   = '' !== $find ? self::fold_case( $find ) : '';
		$login  = '' !== $find ? WPCPM_Mentors_Sync::typed_username( $find ) : '';
		// A record's ID finds its student too: an answer to an Administrator's question gives the ID and never the name.
		$one = '' !== $find ? WPCPM_Enrollments::find_by_key( $find ) : 0;
		// So does the address a student signs in with, where the record holds another.
		$owner = false !== strpos( $find, '@' ) ? get_user_by( 'email', $find ) : false;
		$owner = $owner ? (int) $owner->ID : 0;
		$kept  = array();

		foreach ( self::read()['enrollments'] as $row ) {
			if ( null !== $states && ! in_array( self::text( $row['state'] ?? '' ), $states, true ) ) {
				continue;
			}

			$institution = self::text( $row['institution'] ?? '' );

			if ( ! self::narrows( $track, self::text( $row['track'] ?? '' ) ) || ! self::narrows( $school, $institution ) || ! self::narrows( $mentor, self::text( $row['mentor'] ?? '' ) ) ) {
				continue;
			}

			if ( '' !== $land && ! self::narrows( $land, self::land_of( $institution )['id'] ) ) {
				continue;
			}

			// For Not assigned the schools are those somebody is assigned to, and everybody else is meant.
			if ( '' !== $admin && ( self::NONE === $admin ) === isset( $theirs[ $institution ] ) ) {
				continue;
			}

			if ( '' !== $invite && ! isset( $people[ (int) ( $row['user_id'] ?? 0 ) ] ) ) {
				continue;
			}

			if ( '' !== $from || '' !== $to ) {
				$day = self::day_of( self::text( $row['start'] ?? '' ) );

				if ( '' === $day || ( '' !== $from && $day < $from ) || ( '' !== $to && $day > $to ) ) {
					continue;
				}
			}

			$name = self::text( $row['name'] ?? '' );
			$fold = self::fold( $name );

			if ( '' !== $find ) {
				$hold = false !== strpos( $fold, $words )
					|| false !== strpos( self::fold_case( self::text( $row['email'] ?? '' ) ), $mail )
					|| ( '' !== $login && self::fold_case( self::text( $row['username'] ?? '' ) ) === $login )
					|| ( $one > 0 && (int) ( $row['post_id'] ?? 0 ) === $one )
					|| ( $owner > 0 && (int) ( $row['user_id'] ?? 0 ) === $owner );

				if ( ! $hold ) {
					continue;
				}
			}

			$kept[] = array(
				'fold' => $fold,
				'key'  => (string) $row['key'],
				'row'  => $row,
			);
		}

		usort(
			$kept,
			static function ( array $a, array $b ): int {
				$by = strcmp( $a['fold'], $b['fold'] );

				return 0 !== $by ? $by : strcmp( $a['key'], $b['key'] );
			}
		);

		$out = array();

		foreach ( $kept as $one ) {
			$out[] = $one['row'];
		}

		return $out;
	}

	/**
	 * What the filter counts, which neither a search nor a narrowing changes.
	 *
	 * @return int[] Each filter's key (`current`, `registered`, `paused`, `pending`, `graduated`, `left`, `all`) and how
	 *               many live enrollments it holds; `all` holds every one, whatever its state.
	 */
	public static function counts(): array {
		$counts = array_fill_keys( self::SHOW, 0 );
		$by     = array();

		foreach ( self::SHOW as $filter ) {
			$states = self::states_of( $filter );

			if ( null !== $states ) {
				$by[ $filter ] = $states;
			}
		}

		foreach ( self::read()['enrollments'] as $row ) {
			++$counts['all'];

			$state = self::text( $row['state'] ?? '' );

			foreach ( $by as $filter => $states ) {
				if ( in_array( $state, $states, true ) ) {
					++$counts[ $filter ];
				}
			}
		}

		return $counts;
	}

	/*
	 * The CSV
	 * --------------------------------------------------------------------
	 */

	/**
	 * Send the list the reader was shown as a CSV file.
	 *
	 * In this order, before any row is read: the nonce, the capability, then the mode (with the setting off the record is
	 * read only and nothing is exported). It is a read, so the freeze of the record does not hold it. The filter, the find,
	 * the narrowing and the sort are the ones the foot's form carried; the file holds every page.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			wp_die( esc_html( self::read_only_line() ), 403 );
		}

		// Every page of the list, in the order asked. No reader is named, so the rows per page are neither read nor kept.
		$body = WPCPM_Institution_Export::csv( self::matrix( self::ordered( self::picked( self::shown(), self::asked( self::ARG_FIND ), self::narrowed() ), self::list_state( 0 ) ) ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::filename() . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; escaping it as HTML would corrupt every cell holding an ampersand or a quotation mark.
		echo $body;
		exit;
	}

	/**
	 * The file's name.
	 *
	 * @return string
	 */
	private static function filename(): string {
		return 'students-' . wp_date( 'Y-m-d' ) . '.csv';
	}

	/**
	 * The file's cells: the headings, then a row for each enrollment of the list.
	 *
	 * @param array[] $picked Rows of the list view, in the order shown.
	 * @return array[] Rows of cells; no column but the eight below.
	 */
	private static function matrix( array $picked ): array {
		$ends = self::end_dates( array_column( $picked, 'post_id' ) );
		$out  = array(
			array(
				__( 'Reference', 'wpcredits-program-manager' ),
				__( 'Student', 'wpcredits-program-manager' ),
				__( 'Track', 'wpcredits-program-manager' ),
				__( 'State', 'wpcredits-program-manager' ),
				__( 'Institution', 'wpcredits-program-manager' ),
				__( 'Mentor', 'wpcredits-program-manager' ),
				__( 'Start date', 'wpcredits-program-manager' ),
				__( 'End date', 'wpcredits-program-manager' ),
			),
		);

		foreach ( $picked as $row ) {
			$one   = self::shaped( $row, false );
			$out[] = array(
				$one['key'],
				$one['name'],
				$one['track'],
				self::state_of( $one['state'] )['words'],
				$one['institution'],
				$one['mentor'],
				$one['start'],
				$ends[ (int) ( $row['post_id'] ?? 0 ) ] ?? '',
			);
		}

		return $out;
	}

	/**
	 * The end dates of some enrollments, as stored, by the posts' IDs.
	 *
	 * @param array $ids The posts' IDs.
	 * @return string[] The end date of each post that holds one, by post ID.
	 */
	private static function end_dates( array $ids ): array {
		return array_map( array( __CLASS__, 'text' ), self::metas( $ids, WPCPM_Enrollments::META_END ) );
	}

	/**
	 * One meta of some enrollments, as stored, by the posts' IDs: one query of that meta key for each lot of posts, so no
	 * other meta of a post (an answer, an accessibility need) is ever loaded.
	 *
	 * @param array  $ids  The posts' IDs.
	 * @param string $name The meta key.
	 * @return array The value of each post that holds one, by post ID.
	 */
	private static function metas( array $ids, string $name ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$out = array();

		foreach ( array_chunk( $ids, self::END_LOT ) as $chunk ) {
			$marks = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One read of one meta key for a lot of posts; the marks are one %d for each ID.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( {$marks} )", array_merge( array( $name ), $chunk ) ), ARRAY_N );

			foreach ( is_array( $found ) ? $found : array() as $one ) {
				$out[ (int) $one[0] ] = $one[1];
			}
		}

		return $out;
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * The list view of the record, read once for the request.
	 *
	 * @return array `enrollments` and `mentors`, each a list of rows that hold a key.
	 */
	private static function read(): array {
		if ( null === self::$list ) {
			$list = WPCPM_People_Views::list_view();

			$mentors = self::keyed( $list['mentors'] ?? null );
			$names   = array();

			foreach ( $mentors as $row ) {
				$key = self::text( $row['key'] );

				if ( ! isset( $names[ $key ] ) ) {
					$names[ $key ] = self::text( $row['name'] ?? '' );
				}
			}

			self::$list = array(
				'enrollments'  => self::keyed( $list['enrollments'] ?? null ),
				'mentors'      => $mentors,
				'mentor_names' => $names,
			);
		}

		return self::$list;
	}

	/**
	 * The rows of a group of the list that hold a key.
	 *
	 * @param mixed $group A group of the list view.
	 * @return array[]
	 */
	private static function keyed( $group ): array {
		$rows = array();

		if ( ! is_array( $group ) ) {
			return $rows;
		}

		foreach ( $group as $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) && is_scalar( $row['key'] ) ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * The states a filter holds.
	 *
	 * @param string $filter A filter's key.
	 * @return string[]|null The states, or null for every enrollment.
	 */
	private static function states_of( string $filter ): ?array {
		switch ( $filter ) {
			case 'current':
				return array( WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::PENDING );
			case 'registered':
				return array( WPCPM_Enrollment_States::REGISTERED );
			case 'paused':
				return array( WPCPM_Enrollment_States::PAUSED );
			case 'pending':
				return array( WPCPM_Enrollment_States::PENDING );
			case 'graduated':
				return array( WPCPM_Enrollment_States::GRADUATED );
			case 'left':
				return array( WPCPM_Enrollment_States::DROPPED_OUT, WPCPM_Enrollment_States::NOT_MOVING_FORWARD, WPCPM_Enrollment_States::FAILED, WPCPM_Enrollment_States::SPAM );
		}

		return null;
	}

	/**
	 * A value of the narrowing, trimmed.
	 *
	 * @param array  $narrow The narrowing given to `rows()`.
	 * @param string $name   `track`, `institution` or `mentor`.
	 * @return string '' for none asked.
	 */
	private static function narrow_value( array $narrow, string $name ): string {
		return isset( $narrow[ $name ] ) ? self::text( $narrow[ $name ] ) : '';
	}

	/**
	 * Whether a row's value passes one narrowing: exactly the value asked, or none recorded when `none` is asked.
	 *
	 * @param string $asked The narrowing's value, '' for no narrowing.
	 * @param string $value The row's value, trimmed.
	 * @return bool
	 */
	private static function narrows( string $asked, string $value ): bool {
		if ( '' === $asked ) {
			return true;
		}

		return self::NONE === $asked ? '' === $value : $asked === $value;
	}

	/**
	 * A day as the list compares it: the first ten characters of a value that starts with a day that exists.
	 *
	 * @param string $value A day as asked (`Y-m-d`) or as stored (a day, or a day and a time).
	 * @return string `Y-m-d`, or '' for anything else.
	 */
	private static function day_of( string $value ): string {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?!\d)/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}

		return $m[1] . '-' . $m[2] . '-' . $m[3];
	}

	/**
	 * The institutions an Administrator looks after (`WPCPM_Institution_Talks_View::looked_after_by()`): a school assigned
	 * to them, and one assigned to nobody in a country they look after. For `none`, the institutions somebody is assigned
	 * to: a student at any other, or at none, is not assigned, as in the Overview's queues. The talks are read once a request, and only when an Administrator is asked.
	 *
	 * @param string $admin What was asked, trimmed.
	 * @return array<string, bool> Record ID => true; empty for anything that is no account managing the program.
	 */
	private static function schools_of( string $admin ): array {
		if ( ! isset( self::$mine[ $admin ] ) ) {
			$set = array();
			$id  = ctype_digit( $admin ) ? (int) $admin : 0;

			if ( self::NONE === $admin && class_exists( 'WPCPM_Institution_Talks_View' ) ) {
				foreach ( WPCPM_Institution_Talks_View::facts() as $key => $facts ) {
					if ( is_array( $facts ) && WPCPM_Institution_Talks_View::assignee_of( $facts ) > 0 ) {
						$set[ trim( (string) $key ) ] = true;
					}
				}
			} elseif ( $id > 0 && user_can( $id, WPCPM_Roles::CAP_MANAGE ) && class_exists( 'WPCPM_Institution_Talks_View' ) ) {
				foreach ( WPCPM_Institution_Talks_View::facts() as $key => $facts ) {
					if ( is_array( $facts ) && WPCPM_Institution_Talks_View::looked_after_by( $facts, $id ) ) {
						$set[ trim( (string) $key ) ] = true;
					}
				}
			}

			self::$mine[ $admin ] = $set;
		}

		return self::$mine[ $admin ];
	}

	/**
	 * What the list is sorted by, its page and its rows a page, from the address.
	 *
	 * @param int        $user_id The reader whose rows a page are read and kept; 0 for nobody (the file, a press).
	 * @param array|null $from    Where it is asked: the address, or the fields a press carried it in.
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( int $user_id, ?array $from = null ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sort_names( $from ) ), 'student', 'asc', $from, $user_id );
	}

	/**
	 * The rows in the order asked. They come by name, then by key, and rows the sort holds equal stay so, both ways; a
	 * row with nothing to sort by (no track, no mentor, no start day, no hours) comes last, both ways.
	 *
	 * @param array[] $picked `picked()`.
	 * @param array   $state  `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $picked, array $state ): array {
		if ( 'student' === $state['sort'] && 'asc' === $state['dir'] ) {
			return $picked;
		}

		$tracks = self::tracks();

		return WPCPM_List_State::order(
			$picked,
			$state,
			array(
				'student'     => static function ( array $row ) {
					return self::fold( $row['name'] ?? '' );
				},
				'track'       => static function ( array $row ) use ( $tracks ) {
					$track = self::text( $row['track'] ?? '' );

					return '' === $track ? null : self::fold( isset( $tracks[ $track ] ) ? $tracks[ $track ]['name'] : $track );
				},
				'state'       => static function ( array $row ) {
					return self::fold( self::state_of( self::text( $row['state'] ?? '' ) )['words'] );
				},
				'mentor'      => static function ( array $row ) {
					$mentor = self::text( $row['mentor'] ?? '' );

					return '' === $mentor ? null : self::fold( self::mentor_name( $mentor ) );
				},
				'started'     => static function ( array $row ) {
					$day = self::day_of( self::text( $row['start'] ?? '' ) );

					return '' === $day ? null : $day;
				},
				'hours'       => static function ( array $row ) {
					$hours = self::text( $row['hours'] ?? '' );

					return is_numeric( $hours ) ? (float) $hours : null;
				},
				self::WAITING => static function ( array $row ) {
					$at = self::waits( $row )['at'];

					return $at > 0 ? $at : null;
				},
				self::INVITED => static function ( array $row ) {
					$at = WPCPM_Invites::last( (int) ( $row['user_id'] ?? 0 ) );

					return $at > 0 ? $at : null;
				},
			)
		);
	}

	/**
	 * The columns the list sorts by, each with its heading and what it holds; at Pending graduation how long each student
	 * has waited is one more. With a choice of the field Invitation the day each was invited stands in the place of the
	 * mentor, the hours and the wait.
	 *
	 * @param array|null $from Where the choices are: the address, or the fields a press carried them in.
	 * @return array[] A sort's key => the column's name, then 'text', 'date' or 'number'.
	 */
	private static function sort_names( ?array $from = null ): array {
		$names = array(
			'student' => array( __( 'Student', 'wpcredits-program-manager' ), 'text' ),
			'track'   => array( __( 'Track', 'wpcredits-program-manager' ), 'text' ),
			'state'   => array( __( 'State', 'wpcredits-program-manager' ), 'text' ),
			'mentor'  => array( __( 'Mentor', 'wpcredits-program-manager' ), 'text' ),
			'started' => array( __( 'Started', 'wpcredits-program-manager' ), 'date' ),
			'hours'   => array( __( 'Hours', 'wpcredits-program-manager' ), 'number' ),
		);

		if ( '' !== self::narrowed( $from )['invite'] ) {
			unset( $names['mentor'], $names['hours'] );

			return $names + array( self::INVITED => array( __( 'Invitation sent', 'wpcredits-program-manager' ), 'date' ) );
		}

		return 'pending' === self::shown( $from ) ? $names + array( self::WAITING => array( __( 'Waiting since', 'wpcredits-program-manager' ), 'date' ) ) : $names;
	}

	/**
	 * Since when a student has waited to graduate: the day the site first saw them at Pending graduation.
	 *
	 * @param array $row A row of the list view.
	 * @return array{at: int, before: bool} `at` a Unix time, 0 for none known; `before`, that they already waited then.
	 */
	private static function waits( array $row ): array {
		$account = (int) ( $row['user_id'] ?? 0 );
		$stamp   = $account > 0 ? get_user_meta( $account, WPCPM_Students_Sync::META_PENDING, true ) : '';

		return array(
			'at'     => is_array( $stamp ) ? max( 0, (int) ( $stamp['at'] ?? 0 ) ) : 0,
			'before' => is_array( $stamp ) && ! empty( $stamp['before'] ),
		);
	}

	/**
	 * Rows of the list view, those who wait for a decision given whole with their history, read at once for them all:
	 * what the row says of their track and of their address is in it.
	 *
	 * @param array[] $rows Rows of the list view.
	 * @return array[] The same, in the same order.
	 */
	private static function with_waiting( array $rows ): array {
		$posts = array();

		foreach ( $rows as $row ) {
			if ( WPCPM_Enrollment_States::REGISTERED === self::text( $row['state'] ?? '' ) ) {
				$posts[] = (int) ( $row['post_id'] ?? 0 );
			}
		}

		$whole = WPCPM_Institution_Student_Track::of_list( $posts );

		foreach ( $rows as $i => $row ) {
			$rows[ $i ] = isset( $whole[ $row['key'] ]['history'] ) ? $whole[ $row['key'] ] : $row;
		}

		return $rows;
	}

	/**
	 * One enrollment as the view draws it. One that waits, given whole with its history
	 * (`WPCPM_Institution_Student_Track::with_history()`), says of its track whether it is chosen or only asked for.
	 *
	 * @param array $row  A row of the list view, or an enrollment.
	 * @param bool  $full False for the file and the page to check, which hold neither the hours nor the address note:
	 *                    neither is worked out.
	 * @return array See `rows()`.
	 */
	public static function shaped( array $row, bool $full = true ): array {
		$key    = (string) $row['key'];
		$track  = self::text( $row['track'] ?? '' );
		$state  = self::text( $row['state'] ?? '' );
		$tracks = self::tracks();
		$mentor = self::text( $row['mentor'] ?? '' );
		$hours  = self::text( $row['hours'] ?? '' );

		return array(
			'key'         => $key,
			'name'        => self::text( $row['name'] ?? '' ),
			'track'       => isset( $row['history'] ) ? WPCPM_Institution_Student_Track::line( $row, true ) : ( isset( $tracks[ $track ] ) ? $tracks[ $track ]['name'] : $track ),
			'state'       => $state,
			'institution' => self::school_name( self::text( $row['institution'] ?? '' ) ),
			'mentor'      => self::mentor_name( $mentor ),
			'start'       => self::text( $row['start'] ?? '' ),
			'hours'       => $full && '' !== $hours ? WPCPM_Program::hours_text( $hours, isset( $tracks[ $track ] ) ? $tracks[ $track ]['status'] : '' ) : '',
			'unconfirmed' => $full && WPCPM_Enrollment_States::REGISTERED === $state && self::address_unconfirmed( $row['history'] ?? WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) ),
		);
	}

	/**
	 * Whether the history says an enrollment came from a registration, sent since the site keeps the record or before,
	 * and does not say the person confirmed the address (`WPCPM_Student_Registration::confirm()`): only a link that was
	 * followed is proof, never who made the enrollment or when. Read for a waiting enrollment alone.
	 *
	 * @param array[] $history The enrollment's history.
	 * @return bool
	 */
	private static function address_unconfirmed( array $history ): bool {
		$unconfirmed = false;

		foreach ( $history as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['data']['made'] ) || ! in_array( $entry['data']['made'], array( 'registration', 'switch' ), true ) ) {
				continue;
			}

			if ( ! empty( $entry['data']['confirmed'] ) ) {
				return false;
			}

			$unconfirmed = true;
		}

		return $unconfirmed;
	}

	/**
	 * The live tracks by their key: the track's name and the status it is kept under.
	 *
	 * @return array<string, array{status: string, name: string}>
	 */
	private static function tracks(): array {
		if ( null === self::$tracks ) {
			$labels = WPCPM_Program::labels();
			$out    = array();

			foreach ( WPCPM_Tracks::live() as $status => $track ) {
				if ( ! is_array( $track ) || ! isset( $track['key'] ) || '' === self::text( $track['key'] ) ) {
					continue;
				}

				$name = isset( $labels[ $status ] ) ? self::text( $labels[ $status ] ) : '';

				$out[ self::text( $track['key'] ) ] = array(
					'status' => (string) $status,
					'name'   => '' !== $name ? $name : self::text( $track['label'] ?? '' ),
				);
			}

			self::$tracks = $out;
		}

		return self::$tracks;
	}

	/**
	 * The institutions' names by record ID, from the institutions' index, read once.
	 *
	 * @return string[]
	 */
	private static function schools(): array {
		if ( null === self::$schools ) {
			$names = array();
			$lands = array();

			foreach ( WPCPM_Institutions_Index::rows() as $record_id => $row ) {
				$name = is_array( $row ) ? self::text( $row['name'] ?? '' ) : '';

				if ( '' !== $name ) {
					$names[ trim( (string) $record_id ) ] = $name;
				}

				$land = is_array( $row ) ? self::text( $row['country'] ?? '' ) : '';

				if ( '' !== $land ) {
					$lands[ trim( (string) $record_id ) ] = array(
						'id'   => $land,
						'name' => self::text( $row['country_name'] ?? '' ),
					);
				}
			}

			self::$schools = $names;
			self::$lands   = $lands;
		}

		return self::$schools;
	}

	/**
	 * An institution's country, from the institutions' index.
	 *
	 * @param string $institution The institution's record ID, trimmed; '' for none.
	 * @return array{id: string, name: string} The Countries record ID and the country's name, each '' when the index holds
	 *                                         none for the institution, or does not hold the institution.
	 */
	private static function land_of( string $institution ): array {
		self::schools();

		return isset( self::$lands[ $institution ] ) ? self::$lands[ $institution ] : array(
			'id'   => '',
			'name' => '',
		);
	}

	/**
	 * An institution's name, '' when the index does not hold it.
	 *
	 * @param string $institution The institution's record ID, trimmed.
	 * @return string
	 */
	private static function school_name( string $institution ): string {
		$schools = self::schools();

		return isset( $schools[ $institution ] ) ? $schools[ $institution ] : '';
	}

	/**
	 * A mentor's name: the list's own, else the key as kept; '' for none.
	 *
	 * @param string $mentor A mentor's key, trimmed.
	 * @return string
	 */
	private static function mentor_name( string $mentor ): string {
		if ( '' === $mentor ) {
			return '';
		}

		$names = self::read()['mentor_names'];

		return isset( $names[ $mentor ] ) && '' !== $names[ $mentor ] ? $names[ $mentor ] : $mentor;
	}

	/**
	 * A state's words and tone, as every screen prints them.
	 *
	 * @param string $state A state's key.
	 * @return array{words: string, tone: string}
	 */
	private static function state_of( string $state ): array {
		if ( null === self::$states ) {
			self::$states = array();
		}

		if ( ! isset( self::$states[ $state ] ) ) {
			$words = WPCPM_Enrollment_States::words( $state );

			self::$states[ $state ] = array(
				'words' => '' !== $words ? $words : $state,
				'tone'  => WPCPM_Enrollment_States::tone( $state ),
			);
		}

		return self::$states[ $state ];
	}

	/**
	 * A text a record keeps, trimmed; '' for anything that is no text.
	 *
	 * @param mixed $value A field.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Words as two are compared: accents taken off, lowercase, trimmed.
	 *
	 * @param mixed $text Words.
	 * @return string
	 */
	private static function fold( $text ): string {
		$words = preg_replace( '/[\s\x{00A0}]+/u', ' ', self::text( $text ) );

		return trim( self::fold_case( remove_accents( null === $words ? self::text( $text ) : $words ) ) );
	}

	/**
	 * Words in lowercase.
	 *
	 * @param string $text Words.
	 * @return string
	 */
	private static function fold_case( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/*
	 * The reader's choices
	 * --------------------------------------------------------------------
	 */

	/**
	 * The filter asked for, `current` when none or an unknown one is.
	 *
	 * @param array|null $from Where it is asked: the address, or the fields a press carried it in.
	 * @return string
	 */
	private static function shown( ?array $from = null ): string {
		$asked = self::asked( self::ARG_SHOW, $from );

		return in_array( $asked, self::SHOW, true ) ? $asked : 'current';
	}

	/**
	 * The narrowing asked for.
	 *
	 * @param array|null $from Where it is asked: the address, or the fields a press carried it in.
	 * @return string[] `track`, `institution`, `mentor`, `country`, `admin`, `invite`, `from` and `to`, each '' for none
	 *                  asked; a day that is none is none asked.
	 */
	private static function narrowed( ?array $from = null ): array {
		return array(
			'track'       => self::asked( self::ARG_TRACK, $from ),
			'institution' => self::asked( self::ARG_INSTITUTION, $from ),
			'mentor'      => self::asked( self::ARG_MENTOR_OF, $from ),
			'country'     => self::asked( self::ARG_COUNTRY, $from ),
			'admin'       => self::asked( self::ARG_ADMIN, $from ),
			'invite'      => WPCPM_Student_Invites::choice( self::asked( self::ARG_INVITE, $from ) ),
			'from'        => self::day_of( self::asked( self::ARG_FROM, $from ) ),
			'to'          => self::day_of( self::asked( self::ARG_TO, $from ) ),
		);
	}

	/**
	 * An argument of the list, a view to read, which changes nothing.
	 *
	 * @param string     $name The argument.
	 * @param array|null $from Where it is: the address, or the fields a press carried it in.
	 * @return string The value as typed, cleaned and trimmed; '' when it is not asked.
	 */
	private static function asked( string $name, ?array $from = null ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		$from = null === $from ? $_GET : $from;

		return isset( $from[ $name ] ) && is_scalar( $from[ $name ] ) ? trim( sanitize_text_field( wp_unslash( (string) $from[ $name ] ) ) ) : '';
	}

	/**
	 * The address of everybody invited, the ones an invitation went to last first.
	 *
	 * @return string Not escaped.
	 */
	public static function invited_last(): string {
		return self::url(
			array(
				self::ARG_SHOW         => 'all',
				self::ARG_INVITE       => WPCPM_Student_Invites::SENT,
				self::PREFIX . '_sort' => self::INVITED,
				self::PREFIX . '_dir'  => 'desc',
			)
		);
	}

	/**
	 * The view's address with the reader's choices.
	 *
	 * @param array $args Arguments to set; '' leaves one out.
	 * @return string Not escaped.
	 */
	private static function url( array $args = array() ): string {
		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $args );
	}

	/**
	 * The address of the list with a reader's choices, in one order everywhere: the state shown, the search, the
	 * narrowing, then the sort, the page and the rows.
	 *
	 * @param string   $show      The state shown; '' leaves it out.
	 * @param string   $find      The words asked for.
	 * @param string[] $narrow    `narrowed()`.
	 * @param array    $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find, array $narrow, array $list_args = array() ): string {
		return self::url(
			array(
				self::ARG_SHOW        => $show,
				self::ARG_FIND        => $find,
				self::ARG_TRACK       => $narrow['track'],
				self::ARG_INSTITUTION => $narrow['institution'],
				self::ARG_MENTOR_OF   => $narrow['mentor'],
				self::ARG_COUNTRY     => $narrow['country'],
				self::ARG_ADMIN       => $narrow['admin'],
				self::ARG_INVITE      => $narrow['invite'],
				self::ARG_FROM        => $narrow['from'],
				self::ARG_TO          => $narrow['to'],
			) + $list_args
		);
	}

	/**
	 * The list a press was made on, as it stood, or the student's card it was made on, whose way back keeps the list's
	 * choices: built from the choices its form
	 * carried, never from an address.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	public static function address_from( array $from ): string {
		$key  = self::asked( self::ARG_ENROLLMENT, $from );
		$show = self::shown( $from );

		if ( '' !== $key ) {
			return self::url( array( self::ARG_ENROLLMENT => $key ) + WPCPM_List_State::carried( self::PREFIX, $from ) );
		}

		return self::address( 'current' === $show ? '' : $show, self::asked( self::ARG_FIND, $from ), self::narrowed( $from ), WPCPM_List_State::args( self::list_state( 0, $from ) ) );
	}

	/**
	 * Everybody the filters of a press leave, on every page of its list, who can be selected.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[] Enrollment keys, in the list's order.
	 */
	public static function keys( array $from ): array {
		return array_column( self::takes( self::ordered( self::picked( self::shown( $from ), self::asked( self::ARG_FIND, $from ), self::narrowed( $from ) ), self::list_state( 0, $from ) ) ), 'key' );
	}

	/**
	 * The list's address as a card of the Administrator Dashboard links to it: a filter, whose work the page shows, and
	 * what the list is sorted by.
	 *
	 * @param string $show A filter's key.
	 * @param array  $work `WPCPM_Work_Filter::asked()`: `admin`, and `country` by its name.
	 * @param string $sort A column's key, sorted ascending; '' for the list's own order.
	 * @return string Not escaped.
	 */
	public static function queue_url( string $show, array $work = array(), string $sort = '' ): string {
		$country = (string) ( $work['country'] ?? '' );
		self::schools();

		foreach ( '' === $country ? array() : (array) self::$lands as $land ) {
			if ( $country === $land['name'] ) {
				$country = $land['id'];
				break;
			}
		}

		return self::url(
			array(
				self::ARG_SHOW         => $show,
				self::ARG_COUNTRY      => $country,
				self::ARG_ADMIN        => (string) ( $work['admin'] ?? '' ),
				self::PREFIX . '_sort' => $sort,
			)
		);
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title and how many enrollments are current and how many wait for a decision.
	 *
	 * @param array  $counts    `counts()`.
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( array $counts, string $page_name ): void {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'Students', 'wpcredits-program-manager' ) );
		printf(
			'<p class="wpcpm-head__lede">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: how many enrollments are current, 2: how many are waiting for a decision. */
					_n( '%1$s current enrollment; %2$s waiting for a decision.', '%1$s current enrollments; %2$s waiting for a decision.', $counts['current'], 'wpcredits-program-manager' ),
					number_format_i18n( $counts['current'] ),
					number_format_i18n( $counts['registered'] )
				)
			)
		);
		echo '</div></header>';
	}

	/**
	 * Whose students are shown, at the head's end, with one link that shows the others: the students of the reader's own
	 * schools in one press, and back to everybody's. The same as the Administrator field, which stays for anybody else's.
	 *
	 * @param callable $to     The list's address for some words, narrowing and `WPCPM_List_State::args()`.
	 * @param string   $find   The words asked for, kept.
	 * @param string[] $narrow The narrowing asked for; all but the Administrator is kept.
	 * @param array    $first  The sort and the rows, at the first page.
	 * @return string Escaped markup.
	 */
	private static function whose( callable $to, string $find, array $narrow, array $first ): string {
		$viewer = get_current_user_id();
		$names  = class_exists( 'WPCPM_Settings_Choices' ) ? WPCPM_Settings_Choices::manager_accounts() : array();
		$mine   = (string) $viewer === $narrow['admin'];

		if ( '' === $narrow['admin'] ) {
			$label = __( 'Showing the students of all schools', 'wpcredits-program-manager' );
		} elseif ( $mine ) {
			$label = __( 'Showing the students of your schools', 'wpcredits-program-manager' );
		} elseif ( isset( $names[ (int) $narrow['admin'] ] ) ) {
			/* translators: %s: an Administrator's name. */
			$label = sprintf( __( 'Showing the students of the schools of %s', 'wpcredits-program-manager' ), (string) $names[ (int) $narrow['admin'] ] );
		} else {
			$label = __( 'Showing no student', 'wpcredits-program-manager' );
		}

		return WPCPM_UI::viewing_switch(
			$label,
			'' === $narrow['admin'] ? __( 'Show your schools', 'wpcredits-program-manager' ) : __( 'Show all schools', 'wpcredits-program-manager' ),
			$to( $find, array_merge( $narrow, array( 'admin' => '' === $narrow['admin'] ? (string) $viewer : '' ) ), $first )
		);
	}

	/**
	 * The filter's tabs, in their order, each with its name.
	 *
	 * @return string[]
	 */
	private static function tabs(): array {
		return array(
			'current'    => __( 'Current', 'wpcredits-program-manager' ),
			'registered' => __( 'Waiting for a decision', 'wpcredits-program-manager' ),
			'paused'     => __( 'Paused', 'wpcredits-program-manager' ),
			'pending'    => __( 'Pending graduation', 'wpcredits-program-manager' ),
			'graduated'  => __( 'Graduated', 'wpcredits-program-manager' ),
			'left'       => __( 'Left', 'wpcredits-program-manager' ),
			'all'        => __( 'All', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The filter and, under it, the fields that narrow, in one GET form with one button. The form keeps the state shown;
	 * Sort by and Order, which the sheet shows only where the table stacks its rows and draws no headings, carry the sort
	 * through it at every width.
	 *
	 * @param string   $show   The state shown.
	 * @param string   $find   The words asked for.
	 * @param string[] $narrow The narrowing asked for.
	 * @param array[]  $fields `fields()`.
	 * @param int[]    $counts `counts()`.
	 * @param array    $state  `list_state()`.
	 */
	private static function render_bar( string $show, string $find, array $narrow, array $fields, array $counts, array $state ): void {
		$items = array();
		// Another state of the filter keeps the search, the narrowing and the sort, and starts at its first page.
		$kept = WPCPM_List_State::args( $state, array( 'page' => 1 ) );

		foreach ( self::tabs() as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				'href'    => self::address( $key, $find, $narrow, $kept ),
				'current' => $show === $key,
			);
		}

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-students-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sort_names(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The list's fields, each once: the search, then a track, an institution, a mentor, a country, an Administrator
	 * and the first and the last day of starting. The institutions, the mentors and the countries are the ones the
	 * list's students hold, each in the one combobox. `WPCPM_UI::narrow()` prints them and `WPCPM_UI::chosen()` says
	 * which hold a choice.
	 *
	 * @param string   $find   The words asked for.
	 * @param string[] $narrow The narrowing asked for.
	 * @return array[] As `WPCPM_UI::field()` takes them, each with its `key`.
	 */
	private static function fields( string $find, array $narrow ): array {
		$all = __( 'All', 'wpcredits-program-manager' );

		$tracks = array( '' => $all );

		foreach ( self::tracks() as $key => $track ) {
			$tracks[ $key ] = $track['name'];
		}

		$tracks[ self::NONE ] = __( 'Not recorded', 'wpcredits-program-manager' );

		$schools = array(
			''         => $all,
			self::NONE => __( 'No institution', 'wpcredits-program-manager' ),
		) + self::sorted( self::schools(), array_unique( array_filter( array_map( array( __CLASS__, 'text' ), array_column( self::read()['enrollments'], 'institution' ) ) ) ) );
		$mentors = array(
			''         => $all,
			self::NONE => __( 'No mentor', 'wpcredits-program-manager' ),
		);
		$named   = array();

		foreach ( self::read()['mentors'] as $row ) {
			$key           = self::text( $row['key'] );
			$name          = self::text( $row['name'] ?? '' );
			$named[ $key ] = '' !== $name ? $name : $key;
		}

		$mentors += self::sorted( $named, array_keys( $named ) );

		// The countries of the institutions that have students, by name; a country the index names with no name is its ID.
		$lands = array();

		foreach ( array_unique( array_filter( array_map( array( __CLASS__, 'text' ), array_column( self::read()['enrollments'], 'institution' ) ) ) ) as $institution ) {
			$land = self::land_of( $institution );

			if ( '' !== $land['id'] ) {
				$lands[ $land['id'] ] = '' !== $land['name'] ? $land['name'] : $land['id'];
			}
		}

		$countries = array( '' => $all ) + self::sorted( $lands, array_keys( $lands ) ) + array( self::NONE => __( 'Not recorded', 'wpcredits-program-manager' ) );

		// The Administrators: the reader first, as You, then the others by name.
		$viewer   = get_current_user_id();
		$accounts = class_exists( 'WPCPM_Settings_Choices' ) ? WPCPM_Settings_Choices::manager_accounts() : array();
		$admins   = array(
			''      => $all,
			$viewer => __( 'You', 'wpcredits-program-manager' ),
		);

		foreach ( $accounts as $account => $name ) {
			if ( (int) $account !== $viewer ) {
				$admins[ (int) $account ] = (string) $name;
			}
		}

		$admins[ self::NONE ] = __( 'Not assigned', 'wpcredits-program-manager' );

		return array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-students-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a student', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
				'attrs' => array( 'placeholder' => __( 'Name, email or username', 'wpcredits-program-manager' ) ),
			),
			array(
				'key'     => 'track',
				'id'      => 'wpcpm-students-track',
				'name'    => self::ARG_TRACK,
				'label'   => __( 'Track', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $tracks,
				'value'   => $narrow['track'],
			),
			array(
				'key'     => 'institution',
				'id'      => 'wpcpm-students-institution',
				'name'    => self::ARG_INSTITUTION,
				'label'   => __( 'Institution', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $schools,
				'value'   => $narrow['institution'],
			),
			array(
				'key'     => 'mentor',
				'id'      => 'wpcpm-students-mentor',
				'name'    => self::ARG_MENTOR_OF,
				'label'   => __( 'Mentor', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $mentors,
				'value'   => $narrow['mentor'],
			),
			array(
				'key'     => 'country',
				'id'      => 'wpcpm-students-country',
				'name'    => self::ARG_COUNTRY,
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $countries,
				'value'   => $narrow['country'],
			),
			array(
				'key'     => 'admin',
				'id'      => 'wpcpm-students-admin',
				'name'    => self::ARG_ADMIN,
				'label'   => __( 'Administrator', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $admins,
				'value'   => $narrow['admin'],
			),
			...WPCPM_Student_Invites::field( $narrow['invite'] ),
			array(
				'key'   => 'from',
				'id'    => 'wpcpm-students-from',
				'name'  => self::ARG_FROM,
				'label' => __( 'Started on or after', 'wpcredits-program-manager' ),
				'type'  => 'date',
				'value' => $narrow['from'],
				'words' => WPCPM_Dates::day( $narrow['from'] ),
			),
			array(
				'key'   => 'to',
				'id'    => 'wpcpm-students-to',
				'name'  => self::ARG_TO,
				'label' => __( 'Started on or before', 'wpcredits-program-manager' ),
				'type'  => 'date',
				'value' => $narrow['to'],
				'words' => WPCPM_Dates::day( $narrow['to'] ),
			),
		);
	}

	/**
	 * Names in the order a reader expects, without regard to accents or letter case, then by key.
	 *
	 * @param string[] $names The names by key.
	 * @param string[] $keys  The keys to keep.
	 * @return string[] The kept names by key, sorted.
	 */
	private static function sorted( array $names, array $keys ): array {
		$have = array();

		foreach ( $keys as $key ) {
			if ( isset( $names[ $key ] ) ) {
				$have[] = array( self::fold( $names[ $key ] ), (string) $key, $names[ $key ] );
			}
		}

		usort(
			$have,
			static function ( array $a, array $b ): int {
				$by = strcmp( $a[0], $b[0] );

				return 0 !== $by ? $by : strcmp( $a[1], $b[1] );
			}
		);

		$out = array();

		foreach ( $have as $one ) {
			$out[ $one[1] ] = $one[2];
		}

		return $out;
	}

	/**
	 * The form that asks for the list as a CSV file, at the end of the line over the list: one GET form to
	 * admin-post.php, with the state shown, the search, the narrowing and the sort, and neither the page nor the rows:
	 * the file holds every page.
	 *
	 * @param string   $show   The state shown.
	 * @param string   $find   The words asked for.
	 * @param string[] $narrow The narrowing asked for.
	 * @param array    $state  `list_state()`.
	 * @param array    $page   `WPCPM_List_State::slice()`: how many rows, on how many pages.
	 * @return string Escaped markup; '' until the site keeps the record.
	 */
	private static function file_form( string $show, string $find, array $narrow, array $state, array $page ): string {
		if ( ! WPCPM_People::on_site() ) {
			return '';
		}

		$fields = array(
			'action'               => self::ACTION_CSV,
			self::ARG_SHOW         => $show,
			self::ARG_FIND         => $find,
			self::ARG_TRACK        => $narrow['track'],
			self::ARG_INSTITUTION  => $narrow['institution'],
			self::ARG_MENTOR_OF    => $narrow['mentor'],
			self::ARG_COUNTRY      => $narrow['country'],
			self::ARG_ADMIN        => $narrow['admin'],
			self::ARG_INVITE       => $narrow['invite'],
			self::ARG_FROM         => $narrow['from'],
			self::ARG_TO           => $narrow['to'],
			self::PREFIX . '_sort' => $state['sort'],
			self::PREFIX . '_dir'  => $state['dir'],
		);

		$out = '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		foreach ( $fields as $name => $value ) {
			$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		return $out . WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button( (int) $page['total'], (int) $page['pages'] ) . '</form>';
	}

	/**
	 * The table, an enrollment a row, each heading a link that sorts the list, and under it the paging line.
	 *
	 * @param array[]  $rows    The page's rows, as `rows()` shapes them, each with its `waits()`.
	 * @param array    $chosen  `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`: the page drawn, the pages and the rows the choices leave.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 * @param string   $invite  The choice of the field Invitation: with one, the day each was invited, a button and a box
	 *                          stand in the place of the mentor and the hours.
	 * @param array[]  $picked  The rows of every page, as the list view holds them, in the order asked.
	 */
	private static function render_list( array $rows, array $chosen, array $page, callable $address, string $invite, array $picked ): void {
		$student = array(
			'key'    => 'student',
			'label'  => __( 'Student', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$track   = array(
			'key'   => 'track',
			'label' => __( 'Track', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$state   = array(
			'key'   => 'state',
			'label' => __( 'State', 'wpcredits-program-manager' ),
			'kind'  => 'short',
			'joins' => true,
		);
		$mentor  = array(
			'key'   => 'mentor',
			'label' => __( 'Mentor', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$started = array(
			'key'   => 'started',
			'label' => __( 'Started', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$hours   = array(
			'key'   => 'hours',
			'label' => __( 'Hours', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$none    = esc_html__( 'Not recorded', 'wpcredits-program-manager' );
		$waiting = array(
			'key'   => self::WAITING,
			'label' => __( 'Waiting since', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$invited = array(
			'key'   => self::INVITED,
			'label' => __( 'Invitation sent', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$action  = array(
			'key'   => 'action',
			'label' => '',
			'kind'  => 'action',
		);
		$invites = '' !== $invite;
		$columns = $invites ? array( $student, $track, $state, $started, $invited ) : array( $student, $track, $state, $mentor, $started, $hours );
		$waits   = isset( self::sort_names()[ self::WAITING ] );

		if ( $waits ) {
			$columns[] = $waiting;
		}

		// Each heading sorts by its column: ascending, and descending on the column the list is sorted by ascending.
		foreach ( $columns as $at => $column ) {
			$columns[ $at ]['sort'] = array(
				'href' => $address(
					WPCPM_List_State::args(
						$chosen,
						array(
							'sort' => $column['key'],
							'dir'  => WPCPM_List_State::heading_dir( $chosen, $column['key'] ),
						)
					)
				),
				'now'  => $chosen['sort'] === $column['key'] ? $chosen['dir'] : '',
			);
		}

		$here  = $address( WPCPM_List_State::args( $chosen ) );
		$site  = WPCPM_People::on_site();
		$facts = $site ? WPCPM_Student_Invites::of_rows( $rows ) : array();
		$cans  = $site ? self::cans( $rows, $facts ) : array();
		$keys  = array_column( $rows, 'key' );
		$on    = $site ? array_flip( WPCPM_Students_Bulk_View::chosen( $keys, array_column( $picked, 'key' ) ) ) : array();

		if ( $invites ) {
			$columns[] = $action;
		}

		$out = WPCPM_UI::table_open( $columns, array( 'caption' => __( 'Students', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $i => $row ) {
			$fact  = $facts[ $i ] ?? array();
			$name  = '' !== $row['name'] ? $row['name'] : $row['key'];
			$link  = '<a href="' . esc_url( WPCPM_List_State::address( $here, array( self::ARG_ENROLLMENT => $row['key'] ) ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>';
			$link .= '' !== $row['institution'] ? WPCPM_UI::cell_sub( $row['institution'] ) : '';
			$link .= $row['unconfirmed'] ? WPCPM_UI::cell_sub( __( 'Address not confirmed', 'wpcredits-program-manager' ) ) : '';
			$day   = WPCPM_Dates::day( $row['start'] );
			$words = self::state_of( $row['state'] );
			$link  = $site ? WPCPM_UI::pick_cell( WPCPM_Students_Bulk_View::box( $row['key'], $name, $cans[ $i ], isset( $on[ $row['key'] ] ) && array() !== $cans[ $i ] ), $link ) : $link;
			$out  .= WPCPM_UI::row_open() . WPCPM_UI::cell( $student, $link );
			$out  .= '' === $row['track'] ? WPCPM_UI::cell( $track, $none, 'empty' ) : WPCPM_UI::cell( $track, esc_html( $row['track'] ) );
			$out  .= WPCPM_UI::cell( $state, WPCPM_UI::tag( $words['words'], $words['tone'] ) );

			if ( ! $invites ) {
				$out .= '' === $row['mentor'] ? WPCPM_UI::cell( $mentor, esc_html__( 'No mentor', 'wpcredits-program-manager' ), 'empty' ) : WPCPM_UI::cell( $mentor, WPCPM_UI::breakable( $row['mentor'] ) );
			}

			$out .= '' === $day ? WPCPM_UI::cell( $started, $none, 'empty' ) : WPCPM_UI::cell( $started, WPCPM_UI::whole( $day ) );

			if ( $invites ) {
				$out .= array() === $fact ? WPCPM_UI::cell( $invited, $none, 'empty' ) : WPCPM_UI::cell( $invited, WPCPM_Invites::words( $fact ) );
				$out .= WPCPM_UI::cell( $action, array() === $fact ? '' : WPCPM_Student_Invites::action( $fact, $here ) );
			} else {
				$out .= '' === $row['hours'] ? WPCPM_UI::cell( $hours, $none, 'empty' ) : WPCPM_UI::cell( $hours, esc_html( $row['hours'] ) );
			}

			if ( $waits ) {
				$since = $row['waits']['at'] > 0 ? WPCPM_UI::whole( WPCPM_Dates::day( wp_date( 'Y-m-d', $row['waits']['at'] ) ) ) : '';
				/* translators: %s: the first day the site saw the student waiting to graduate; they already waited before it. */
				$since = '' !== $since && $row['waits']['before'] ? sprintf( esc_html__( 'Before %s', 'wpcredits-program-manager' ), $since ) : $since;
				$out  .= '' === $since ? WPCPM_UI::cell( $waiting, $none, 'empty' ) : WPCPM_UI::cell( $waiting, $since );
			}

			$out .= WPCPM_UI::row_close();
		}

		$out .= WPCPM_UI::table_close();

		$sizes = array();

		foreach ( WPCPM_List_State::SIZES as $size ) {
			$sizes[] = array(
				'size'    => $size,
				'href'    => $address( WPCPM_List_State::args( $chosen, array( 'size' => $size ) ) ),
				'current' => $size === (int) $chosen['size'],
			);
		}

		$to = static function ( int $number ) use ( $address, $chosen ): string {
			return $address( WPCPM_List_State::args( $chosen, array( 'page' => $number ) ) );
		};

		$paging = WPCPM_UI::paging(
			array(
				'label' => __( 'Students, pages', 'wpcredits-program-manager' ),
				'from'  => $page['from'],
				'to'    => $page['to'],
				'total' => $page['total'],
				'page'  => $page['page'],
				'pages' => $page['pages'],
				'hrefs' => array(
					'first' => $page['page'] > 1 ? $to( 1 ) : '',
					'prev'  => $page['page'] > 1 ? $to( $page['page'] - 1 ) : '',
					'next'  => $page['page'] < $page['pages'] ? $to( $page['page'] + 1 ) : '',
					'last'  => $page['page'] < $page['pages'] ? $to( $page['pages'] ) : '',
				),
				'sizes' => $sizes,
			)
		);

		$out .= $paging;

		$cans  = array() === $cans ? array() : array_combine( $keys, $cans );
		$whole = $site ? count( self::takes( $picked ) ) : 0;
		// The list opens with the current students, and nobody among them waits to be enrolled.
		$also = 'current' === self::shown() ? __( 'To enroll students, open Waiting for a decision above.', 'wpcredits-program-manager' ) : '';
		// The whole list's, whatever page is open: with 20 rows a page the one paused student is often on another.
		$away = $site ? self::elsewhere( $picked, $cans ) : array();
		$bar  = WPCPM_Students_Bulk_View::bar( $cans, count( array_intersect_key( array_filter( $cans ), $on ) ), array_intersect_key( $away, $on ), $here, $whole, (int) $page['pages'], $also, $away );

		echo WPCPM_Students_Bulk_View::around( $bar, $out ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, in WPCPM_UI::paging() and in WPCPM_Students_Bulk_View.
	}

	/**
	 * What the students on the other pages can be selected for.
	 *
	 * @param array[] $picked The rows of every page.
	 * @param array   $here   The rows of this page, by their keys.
	 * @return array[] By the enrollment's key, its actions.
	 */
	private static function elsewhere( array $picked, array $here ): array {
		$rows = array();

		foreach ( self::takes( $picked ) as $row ) {
			if ( ! isset( $here[ $row['key'] ] ) ) {
				$rows[] = array(
					'key'     => $row['key'],
					'state'   => self::text( $row['state'] ?? '' ),
					'account' => (int) ( $row['user_id'] ?? 0 ),
					'post_id' => (int) ( $row['post_id'] ?? 0 ),
				);
			}
		}

		return array() === $rows ? array() : array_combine( array_column( $rows, 'key' ), self::cans( $rows, WPCPM_Student_Invites::of_rows( $rows ) ) );
	}

	/**
	 * Of some rows, those that can be selected, by their state alone.
	 *
	 * @param array[] $picked Rows of the list view.
	 * @return array[]
	 */
	private static function takes( array $picked ): array {
		$takes = array();

		foreach ( array_unique( array_column( $picked, 'state' ) ) as $state ) {
			$takes[ (string) $state ] = WPCPM_Students_Bulk::takes( (string) $state );
		}

		return array_filter(
			$picked,
			static function ( array $row ) use ( $takes ): bool {
				return $takes[ (string) ( $row['state'] ?? '' ) ] ?? false;
			}
		);
	}

	/**
	 * What each row of a page can be selected for: by its state, by whether its welcome email went, and by the invitation
	 * of its account.
	 *
	 * @param array[] $rows  The page's rows.
	 * @param array[] $facts For each row, `WPCPM_Student_Invites::of_rows()`.
	 * @return array[] For each row, in order, its actions.
	 */
	private static function cans( array $rows, array $facts ): array {
		$enrolled = array();
		$out      = array();

		foreach ( $rows as $row ) {
			if ( WPCPM_Enrollment_States::ENROLLED === $row['state'] ) {
				$enrolled[] = $row['post_id'];
			}
		}

		$mailed = array() !== $enrolled ? self::metas( $enrolled, WPCPM_Enrollments::FIELDS['mailed'] ) : array();

		foreach ( $rows as $i => $row ) {
			$stamps = isset( $mailed[ $row['post_id'] ] ) ? maybe_unserialize( $mailed[ $row['post_id'] ] ) : array();
			$went   = 'not_sent' !== WPCPM_Enrollment_Emails::welcome_state( array( 'mailed' => $stamps ) );
			$out[]  = WPCPM_Students_Bulk::can( $row['state'], $went, $facts[ $i ] ?? array() );
		}

		return $out;
	}
}
