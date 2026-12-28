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
 * narrowed by track, institution and mentor, and found by name, address or WordPress.org username. Each row's name opens
 * the enrollment's card (`ARG_ENROLLMENT`).
 *
 * The view is the Mentors view's twin and is drawn from the same shared parts in the same order: the head, the frame's
 * messages, the muted line that says the record is read only (with the setting off), the bar in one GET form (the filter,
 * then the search, then the fold "Narrow the list"), the table, or one line when nothing matches. It has no CSS of its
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
 * the find and the narrowing it was asked with: reference, student, track, state, institution, mentor, start date and end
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

		self::render_head( $counts, (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		if ( ! WPCPM_People::on_site() ) {
			echo WPCPM_UI::intro( self::read_only_line(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		self::render_bar( $show, $find, $narrow, $counts );
		self::render_list( self::rows( $show, $find, $narrow ) );

		if ( WPCPM_People::on_site() ) {
			self::render_foot( $show, $find, $narrow );
		}
	}

	/**
	 * The line that says the record is read only until the switch.
	 *
	 * @return string
	 */
	private static function read_only_line(): string {
		return __( 'Read only until the site keeps the record on 28 December. Until then, change students and mentors in Airtable.', 'wpcredits-program-manager' );
	}

	/**
	 * The enrollments shown: those of a filter, then those the narrowing keeps, then those that match the words asked
	 * for, by name.
	 *
	 * @param string $show   A filter's key; anything else is `current`.
	 * @param string $find   Words, an address or a WordPress.org username; '' for none.
	 * @param array  $narrow `track` (a track's key), `institution` (a record ID) and `mentor` (a mentor's key), each
	 *                       compared trimmed and exactly; `none` for the enrollments with none; '' or missing for no
	 *                       narrowing.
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
		$words  = '' !== $find ? self::fold( $find ) : '';
		$mail   = '' !== $find ? self::fold_case( $find ) : '';
		$login  = '' !== $find ? WPCPM_Mentors_Sync::typed_username( $find ) : '';
		$kept   = array();

		foreach ( self::read()['enrollments'] as $row ) {
			if ( null !== $states && ! in_array( self::text( $row['state'] ?? '' ), $states, true ) ) {
				continue;
			}

			if ( ! self::narrows( $track, self::text( $row['track'] ?? '' ) ) || ! self::narrows( $school, self::text( $row['institution'] ?? '' ) ) || ! self::narrows( $mentor, self::text( $row['mentor'] ?? '' ) ) ) {
				continue;
			}

			$name = self::text( $row['name'] ?? '' );
			$fold = self::fold( $name );

			if ( '' !== $find ) {
				$hold = false !== strpos( $fold, $words )
					|| false !== strpos( self::fold_case( self::text( $row['email'] ?? '' ) ), $mail )
					|| ( '' !== $login && self::fold_case( self::text( $row['username'] ?? '' ) ) === $login );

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
	 * read only and nothing is exported). It is a read, so the freeze of the record does not hold it. The filter, the find
	 * and the narrowing are the ones the foot's form carried.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			wp_die( esc_html( self::read_only_line() ), 403 );
		}

		$body = WPCPM_Institution_Export::csv( self::matrix( self::picked( self::shown(), self::asked( self::ARG_FIND ), self::narrowed() ) ) );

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
	 * The end dates of some enrollments, as stored, by the posts' IDs: one query of the end date's own meta key for each
	 * lot of posts, so no other meta of a post (an answer, an accessibility need) is ever loaded.
	 *
	 * @param array $ids The posts' IDs.
	 * @return string[] The end date of each post that holds one, by post ID.
	 */
	private static function end_dates( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$out = array();

		foreach ( array_chunk( $ids, self::END_LOT ) as $chunk ) {
			$marks = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One read of one meta key for a lot of posts; the marks are one %d for each ID.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( {$marks} )", array_merge( array( WPCPM_Enrollments::META_END ), $chunk ) ), ARRAY_N );

			foreach ( is_array( $found ) ? $found : array() as $one ) {
				$out[ (int) $one[0] ] = self::text( $one[1] );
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
	 * One enrollment as the view draws it.
	 *
	 * @param array $row  A row of the list view.
	 * @param bool  $full False for the file, which holds neither the hours nor the address note: neither is worked out.
	 * @return array See `rows()`.
	 */
	private static function shaped( array $row, bool $full = true ): array {
		$key    = (string) $row['key'];
		$track  = self::text( $row['track'] ?? '' );
		$state  = self::text( $row['state'] ?? '' );
		$tracks = self::tracks();
		$mentor = self::text( $row['mentor'] ?? '' );
		$hours  = self::text( $row['hours'] ?? '' );

		return array(
			'key'         => $key,
			'name'        => self::text( $row['name'] ?? '' ),
			'track'       => isset( $tracks[ $track ] ) ? $tracks[ $track ]['name'] : $track,
			'state'       => $state,
			'institution' => self::school_name( self::text( $row['institution'] ?? '' ) ),
			'mentor'      => self::mentor_name( $mentor ),
			'start'       => self::text( $row['start'] ?? '' ),
			'hours'       => $full && '' !== $hours ? WPCPM_Program::hours_text( $hours, isset( $tracks[ $track ] ) ? $tracks[ $track ]['status'] : '' ) : '',
			'unconfirmed' => $full && WPCPM_Enrollment_States::REGISTERED === $state && self::address_unconfirmed( $key ),
		);
	}

	/**
	 * Whether the history says an enrollment came from a registration, sent since the site keeps the record or before,
	 * and does not say the person confirmed the address (`WPCPM_Student_Registration::confirm()`): only a link that was
	 * followed is proof, never who made the enrollment or when. Read for a waiting enrollment alone.
	 *
	 * @param string $key An enrollment's key.
	 * @return bool
	 */
	private static function address_unconfirmed( string $key ): bool {
		if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
			return false;
		}

		$unconfirmed = false;

		foreach ( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) as $entry ) {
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

			foreach ( WPCPM_Institutions_Index::rows() as $record_id => $row ) {
				$name = is_array( $row ) ? self::text( $row['name'] ?? '' ) : '';

				if ( '' !== $name ) {
					$names[ trim( (string) $record_id ) ] = $name;
				}
			}

			self::$schools = $names;
		}

		return self::$schools;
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
	 * @return string
	 */
	private static function shown(): string {
		$asked = self::asked( self::ARG_SHOW );

		return in_array( $asked, self::SHOW, true ) ? $asked : 'current';
	}

	/**
	 * The narrowing asked for.
	 *
	 * @return string[] `track`, `institution` and `mentor`, each '' for none asked.
	 */
	private static function narrowed(): array {
		return array(
			'track'       => self::asked( self::ARG_TRACK ),
			'institution' => self::asked( self::ARG_INSTITUTION ),
			'mentor'      => self::asked( self::ARG_MENTOR_OF ),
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
	 * The view's address with the reader's choices.
	 *
	 * @param array $args Arguments to set; '' leaves one out.
	 * @return string Not escaped.
	 */
	private static function url( array $args = array() ): string {
		$url = (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW );

		foreach ( $args as $name => $value ) {
			if ( '' !== (string) $value ) {
				$url = (string) add_query_arg( $name, (string) $value, $url );
			}
		}

		return $url;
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
	 * The bar and the fold under it, in one GET form that keeps the filter shown: the filter, the search, and "Narrow the
	 * list".
	 *
	 * @param string   $show   The filter shown.
	 * @param string   $find   The words asked for.
	 * @param string[] $narrow The narrowing asked for.
	 * @param int[]    $counts `counts()`.
	 */
	private static function render_bar( string $show, string $find, array $narrow, array $counts ): void {
		$items = array();

		foreach ( array(
			'current'    => __( 'Current', 'wpcredits-program-manager' ),
			'registered' => __( 'Waiting for a decision', 'wpcredits-program-manager' ),
			'paused'     => __( 'Paused', 'wpcredits-program-manager' ),
			'pending'    => __( 'Pending graduation', 'wpcredits-program-manager' ),
			'graduated'  => __( 'Graduated', 'wpcredits-program-manager' ),
			'left'       => __( 'Left', 'wpcredits-program-manager' ),
			'all'        => __( 'All', 'wpcredits-program-manager' ),
		) as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				'href'    => self::url(
					array(
						self::ARG_SHOW        => $key,
						self::ARG_FIND        => $find,
						self::ARG_TRACK       => $narrow['track'],
						self::ARG_INSTITUTION => $narrow['institution'],
						self::ARG_MENTOR_OF   => $narrow['mentor'],
					)
				),
				'current' => $show === $key,
			);
		}

		echo '<form method="get" role="search">';
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Administrators_Dashboard::VIEW_ARG ), esc_attr( self::VIEW ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">';
		echo WPCPM_UI::filter( array( 'items' => $items ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().
		$search = WPCPM_UI::search(
			array(
				'id'     => 'wpcpm-students-find',
				'name'   => self::ARG_FIND,
				'label'  => __( 'Find a student', 'wpcredits-program-manager' ),
				'hint'   => __( 'A name, an email address or a WordPress.org username.', 'wpcredits-program-manager' ),
				'value'  => $find,
				'button' => __( 'Find', 'wpcredits-program-manager' ),
			)
		);

		echo $search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::search().
		echo '</div>';
		self::render_narrow( $narrow );
		echo '</form>';
	}

	/**
	 * The fold "Narrow the list": a track, an institution and a mentor, and one secondary Show. Open only when a narrowing is
	 * asked. A short fixed list (the tracks) is a select, a long one (the schools, the mentors) the one combobox.
	 *
	 * @param string[] $narrow The narrowing asked for.
	 */
	private static function render_narrow( array $narrow ): void {
		$all = __( 'All', 'wpcredits-program-manager' );

		$tracks = array( '' => $all );

		foreach ( self::tracks() as $key => $track ) {
			$tracks[ $key ] = $track['name'];
		}

		$tracks[ self::NONE ] = __( 'Not recorded', 'wpcredits-program-manager' );

		$schools = array( '' => $all ) + self::sorted( self::schools(), array_unique( array_filter( array_map( array( __CLASS__, 'text' ), array_column( self::read()['enrollments'], 'institution' ) ) ) ) );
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

		$open = '' !== $narrow['track'] || '' !== $narrow['institution'] || '' !== $narrow['mentor'];
		$out  = WPCPM_UI::inner_open(
			array(
				'title' => __( 'Narrow the list', 'wpcredits-program-manager' ),
				'open'  => $open,
			)
		);
		$out .= WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-students-track',
				'name'    => self::ARG_TRACK,
				'label'   => __( 'Track', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $tracks,
				'value'   => $narrow['track'],
			)
		);
		$out .= WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-students-institution',
				'name'    => self::ARG_INSTITUTION,
				'label'   => __( 'Institution', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $schools,
				'value'   => $narrow['institution'],
			)
		);
		$out .= WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-students-mentor',
				'name'    => self::ARG_MENTOR_OF,
				'label'   => __( 'Mentor', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $mentors,
				'value'   => $narrow['mentor'],
			)
		);
		$show = WPCPM_UI::button(
			array(
				'label' => __( 'Show', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'type'  => 'submit',
			)
		);
		$out .= WPCPM_UI::actions( array( $show ) );
		$out .= WPCPM_UI::inner_close();

		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by the parts.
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
	 * The foot: the list as a CSV, in one GET form to admin-post.php that carries the view's arguments, with the one quiet
	 * button and what it does. Drawn once the site keeps the record.
	 *
	 * @param string   $show   The filter shown.
	 * @param string   $find   The words asked for.
	 * @param string[] $narrow The narrowing asked for.
	 */
	private static function render_foot( string $show, string $find, array $narrow ): void {
		$fields = array(
			'action'              => self::ACTION_CSV,
			self::ARG_SHOW        => $show,
			self::ARG_FIND        => $find,
			self::ARG_TRACK       => $narrow['track'],
			self::ARG_INSTITUTION => $narrow['institution'],
			self::ARG_MENTOR_OF   => $narrow['mentor'],
		);

		printf( '<form method="get" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );

		foreach ( $fields as $name => $value ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		echo WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().

		$button = WPCPM_UI::button(
			array(
				'label' => __( 'Download as CSV', 'wpcredits-program-manager' ),
				'kind'  => 'quiet',
				'type'  => 'submit',
			)
		);

		echo WPCPM_UI::actions( array( $button ), __( 'The students this list shows, with their track, state, institution, mentor and dates. No answers, notes or accessibility needs.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::actions().
		echo '</form>';
	}

	/**
	 * The table, an enrollment a row, or the one line that says none matches.
	 *
	 * @param array[] $rows `rows()`.
	 */
	private static function render_list( array $rows ): void {
		if ( array() === $rows ) {
			echo WPCPM_UI::list_empty( __( 'No student matches.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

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
		$out     = WPCPM_UI::table_open( array( $student, $track, $state, $mentor, $started, $hours ), array( 'caption' => __( 'Students', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$name  = '' !== $row['name'] ? $row['name'] : $row['key'];
			$link  = '<a href="' . esc_url( add_query_arg( self::ARG_ENROLLMENT, $row['key'], WPCPM_Administrators_Dashboard::view_url( self::VIEW ) ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>';
			$link .= '' !== $row['institution'] ? WPCPM_UI::cell_sub( $row['institution'] ) : '';
			$link .= $row['unconfirmed'] ? WPCPM_UI::cell_sub( __( 'Address not confirmed', 'wpcredits-program-manager' ) ) : '';
			$day   = WPCPM_Dates::day( $row['start'] );
			$words = self::state_of( $row['state'] );
			$out  .= WPCPM_UI::row_open() . WPCPM_UI::cell( $student, $link );
			$out  .= '' === $row['track'] ? WPCPM_UI::cell( $track, $none, 'empty' ) : WPCPM_UI::cell( $track, esc_html( $row['track'] ) );
			$out  .= WPCPM_UI::cell( $state, WPCPM_UI::tag( $words['words'], $words['tone'] ) );
			$out  .= '' === $row['mentor'] ? WPCPM_UI::cell( $mentor, esc_html__( 'No mentor', 'wpcredits-program-manager' ), 'empty' ) : WPCPM_UI::cell( $mentor, WPCPM_UI::breakable( $row['mentor'] ) );
			$out  .= '' === $day ? WPCPM_UI::cell( $started, $none, 'empty' ) : WPCPM_UI::cell( $started, WPCPM_UI::whole( $day ) );
			$out  .= '' === $row['hours'] ? WPCPM_UI::cell( $hours, $none, 'empty' ) : WPCPM_UI::cell( $hours, esc_html( $row['hours'] ) );
			$out  .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}
}
