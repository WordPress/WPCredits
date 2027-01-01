<?php
/**
 * The Mentors view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators see every live mentor record: a view of the Administrator Dashboard's frame, at
 * `?wpcpm_view=mentors`, with each mentor's country, current students, start, when they were last seen and state, shown by
 * state (Active, Inactive, All), found by name, address or WordPress.org username, narrowed by country, language, whether
 * a mentor has current students, the invitation (`WPCPM_Mentor_Invites`) and what to follow up (`FOLLOW`), sorted by a
 * column and drawn a page at a time.
 *
 * **Several at once:** once the site keeps the record each row has a box, and the bar over the list has every action a
 * mentor can take (`WPCPM_Mentors_Bulk_View`). A press opens a page to check, in the list's place.
 *
 * **The view:** the head says how many mentors are active and how many of them have no current student; the bar holds the
 * filter (each choice with its count, which neither a search nor a narrowing changes) and the search, and under them the
 * fields that narrow the list, always in view; then one table, a mentor a row, the name the row's one link to the mentor's card
 * (`ARG_MENTOR`), its headings but two links that sort, and under it the paging line; or one line when nothing matches.
 * Once the site keeps the record, a foot offers the list as a CSV file (`handle_csv()`): every page of what the choices
 * leave, with no address in it. With the setting off the view reads the same record and says in one muted line that it
 * is read only until the site keeps the record.
 *
 * **Where the rows come from:** the list view (`WPCPM_People_Views::list_view()`), read once a request, never a record at
 * a time. A mentor's current students are counted from the list's enrollments. The address and the profile are matched
 * and never carried into a row. The languages are not in the list view: they are read from the records in one query of
 * their own meta key (`languages()`), so no other value of a record is loaded for them.
 *
 * **To follow up** are the mentors a figure of the card Mentor engagement counts, by the card's own rule
 * (`WPCPM_Mentor_Engagement::in_view()`), so the card and the list name the same people.
 *
 * The view changes no record and asks Airtable nothing. It keeps one thing, the rows a page a reader chose
 * (`WPCPM_List_State`), and hooks one action, the file's.
 */
final class WPCPM_Mentors_View {

	/** The view's name in the dashboard's address. */
	private const VIEW = 'mentors';

	/** The mentor's card, by the mentor's key. */
	private const ARG_MENTOR = 'wpcpm_mentor';

	/** The state shown. */
	private const ARG_SHOW = 'wpcpm_mentors_show';

	/** Find: words, an address or a WordPress.org username. */
	private const ARG_FIND = 'wpcpm_mentors_find';

	/** Narrow to a country, by its name; `none` for the mentors with no country recorded. */
	private const ARG_COUNTRY = 'wpcpm_mentors_country';

	/** Narrow to a language, by its name; `none` for the mentors with no language recorded. */
	private const ARG_LANGUAGE = 'wpcpm_mentors_language';

	/** Narrow to the mentors `with` current students, or `without`. */
	private const ARG_STUDENTS = 'wpcpm_mentors_students';

	/** Narrow to the mentors never invited, or to the invited. */
	private const ARG_INVITE = WPCPM_Mentor_Invites::ARG;

	/** Narrow to the mentors of one of `FOLLOW`. */
	private const ARG_FOLLOW = 'wpcpm_mentors_follow';

	/** What there is to follow up, each a view of `WPCPM_Mentor_Engagement`. */
	private const FOLLOW = array(
		WPCPM_Mentor_Engagement::VIEW_NO_HOURS,
		WPCPM_Mentor_Engagement::VIEW_QUIET,
		WPCPM_Mentor_Engagement::VIEW_NEVER,
		WPCPM_Mentor_Engagement::VIEW_IDLE,
	);

	/** The list's prefix in the address: its sort, its direction, its page and its rows a page (`WPCPM_List_State`). */
	private const PREFIX = 'wpcpm_mentors';

	/** The sort, and the column, that the list has while the field Invitation holds a choice: the day each was invited. */
	private const INVITED = 'invited';

	/** The action that sends the list as a CSV file, and the action of its nonce. */
	private const ACTION_CSV = 'wpcpm_mentors_csv';

	/** How many records' languages one query reads. */
	private const LOT = 500;

	/** How many characters of languages fit on the one line under a mentor's name. */
	private const SPOKEN = 44;

	/** What a narrowing is asked with for the mentors that have none recorded. */
	private const NONE = 'none';

	/** The states the filter shows, the first the default. */
	private const SHOW = array( 'active', 'inactive', 'all' );

	/**
	 * The list view, read once for the request.
	 *
	 * @var array|null
	 */
	private static $list = null;

	/**
	 * Whether the mentor posts' meta was primed in this request.
	 *
	 * @var bool
	 */
	private static $primed = false;

	/**
	 * The languages of the list's mentors, by the records' post IDs, read once for the request; null until read.
	 *
	 * @var array|null
	 */
	private static $tongues = null;

	/**
	 * The hours a week of the list's mentors, as stored, by the records' post IDs, read once for the request; null until read.
	 *
	 * @var array<int, string>|null
	 */
	private static $hours = null;

	/**
	 * When each mentor's account was last seen, by the account, read once for the request; null until read.
	 *
	 * @var array<int, int>|null
	 */
	private static $seen = null;

	/**
	 * The accounts of each of `FOLLOW`, read once for the request; null until read.
	 *
	 * @var array<string, array<int, true>>|null
	 */
	private static $follows = null;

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
		self::$primed  = false;
		self::$tongues = null;
		self::$hours   = null;
		self::$seen    = null;
		self::$follows = null;
	}

	/**
	 * Draw the view, or a mentor's card when one is asked for.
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

		$key = self::asked( self::ARG_MENTOR );

		if ( '' !== $key && class_exists( 'WPCPM_Mentor_Card' ) ) {
			WPCPM_Mentor_Card::render( $key, $frame );

			return;
		}

		$show   = self::shown();
		$find   = self::asked( self::ARG_FIND );
		$narrow = self::narrowed();
		$counts = self::counts();
		$state  = self::list_state( get_current_user_id() );

		// The list's address with some choices: the state shown (left out when it is the one the list opens with), the
		// search and the narrowing, then the sort, the page and the rows.
		$to   = static function ( string $words, array $by, array $list_args ) use ( $show ): string {
			return self::address( 'active' === $show ? '' : $show, $words, $by, $list_args );
		};
		$link = static function ( array $list_args ) use ( $to, $find, $narrow ): string {
			return $to( $find, $narrow, $list_args );
		};
		$here = $link( WPCPM_List_State::args( $state ) );

		// A press for several mentors opens its own page in the list's place, to check before it is done.
		if ( WPCPM_People::on_site() && WPCPM_Mentors_Bulk_View::render_check( $here, (string) $frame['page_name'] ) ) {
			return;
		}

		self::render_head( $counts, (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		WPCPM_Mentors_Bulk_View::render_outcome( WPCPM_Mentors_Bulk_View::is_asked() );
		WPCPM_Mentor_Invites::messages( $narrow['invite'], $here );

		if ( ! WPCPM_People::on_site() ) {
			echo WPCPM_UI::intro( self::read_only_line(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		// The mentors the choices leave, in the order asked, and of them the page asked.
		$picked = self::ordered( self::picked( $show, $find, $narrow ), $state );
		$page   = WPCPM_List_State::slice( $picked, $state );

		// One choice taken off, or all of them: the state and the sort stay, and the list starts at its first page.
		$first   = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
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

			echo WPCPM_UI::none_found( __( 'No mentor matches.', 'wpcredits-program-manager' ), $fields, self::tabs()[ $show ], $more ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		/* translators: %s: how many mentors the list holds. */
		$count = sprintf( _n( '%s mentor', '%s mentors', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) );
		$note  = WPCPM_People::on_site() ? __( 'Press a name to open one mentor and change their details, or to write a note.', 'wpcredits-program-manager' ) : '';

		echo WPCPM_UI::list_head( $count, self::file_form( $show, $find, $narrow, $state, $page ), $note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in file_form().
		self::render_list( $page['rows'], $state, $page, $link, $narrow['invite'], $picked );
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
	 * The mentors shown: those of a state, then those that match the words asked for, then those a narrowing keeps, by
	 * name. The address's sort, page and rows a page are the drawing's and the file's, never this answer's.
	 *
	 * @param string $show   `active`, `inactive` or `all`; anything else is `active`.
	 * @param string $find   Words, an address, a WordPress.org username or a record's ID; '' for none.
	 * @param array  $narrow `country` (a country's name, or `none`), `language` (a language's name, or `none`),
	 *                       `students` (`with` or `without`), `invite` (`WPCPM_Mentor_Invites::choice()`) and `follow` (one
	 *                       of `FOLLOW`); each '' or left out for none.
	 * @return array[] Each: key, name, state, country, since (a Unix time, 0 for none), current (the current students).
	 */
	public static function rows( $show = 'active', $find = '', array $narrow = array() ): array {
		return array_column( self::picked( $show, $find, $narrow ), 'row' );
	}

	/**
	 * The mentors the choices leave, by name and then by key.
	 *
	 * A country is compared by its name as the record keeps it, trimmed; `none` keeps the mentors with no country, or
	 * with one kept as a Countries record ID, which is never drawn. A language is compared by its name; `none` keeps the
	 * mentors with no language recorded. The languages are read only when one is asked. A value that is no word, or a
	 * `students` value that is neither `with` nor `without`, narrows nothing.
	 *
	 * @param mixed $show   See `rows()`.
	 * @param mixed $find   See `rows()`.
	 * @param array $narrow See `rows()`.
	 * @return array[] Each: `fold` (the name as two names are compared), `post` (the record's post ID, 0 for none),
	 *                 `account` (the mentor's account, 0 for none) and `row` (a row of `rows()`).
	 */
	private static function picked( $show, $find, array $narrow ): array {
		$show = in_array( $show, self::SHOW, true ) ? $show : 'active';
		$find = trim( (string) $find );
		$list = self::read();
		$have = array();

		foreach ( $list['mentors'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) ) {
				continue;
			}

			$state = (string) ( $row['state'] ?? '' );

			if ( 'all' !== $show && $state !== $show ) {
				continue;
			}

			$have[] = $row;
		}

		if ( '' !== $find ) {
			$have = self::found( $have, $find );
		}

		$country  = self::narrow_value( $narrow, 'country' );
		$language = self::narrow_value( $narrow, 'language' );
		$students = self::narrow_value( $narrow, 'students' );
		$invite   = WPCPM_Mentor_Invites::choice( self::narrow_value( $narrow, 'invite' ) );
		$follow   = self::follow( self::narrow_value( $narrow, 'follow' ) );
		$tongues  = '' !== $language ? self::languages() : array();
		$current  = self::current_students( $list );
		// The accounts a choice of the last two fields holds; one with no account is in none.
		$among = array();
		$out   = array();

		if ( '' !== $invite ) {
			$among[] = WPCPM_Mentor_Invites::holds( $invite );
		}

		if ( '' !== $follow ) {
			$among[] = self::follows()[ $follow ];
		}

		foreach ( $have as $row ) {
			$count   = (int) ( $current[ (string) $row['key'] ] ?? 0 );
			$post    = is_numeric( $row['post_id'] ?? null ) ? (int) $row['post_id'] : 0;
			$account = is_numeric( $row['user_id'] ?? null ) ? (int) $row['user_id'] : 0;

			foreach ( $among as $accounts ) {
				if ( ! isset( $accounts[ $account ] ) ) {
					continue 2;
				}
			}

			if ( ! self::narrows( $country, self::place( $row['country'] ?? '' ) ) ) {
				continue;
			}

			if ( ( 'with' === $students && 0 === $count ) || ( 'without' === $students && $count > 0 ) ) {
				continue;
			}

			if ( '' !== $language ) {
				$held = $tongues[ $post ] ?? array();

				if ( self::NONE === $language ? array() !== $held : ! in_array( $language, $held, true ) ) {
					continue;
				}
			}

			$name = (string) ( $row['name'] ?? '' );

			// The name is folded once here, beside the row, and the sort compares the folded values.
			$out[] = array(
				'fold'    => self::fold( $name ),
				'post'    => $post,
				'account' => $account,
				'state'   => (string) ( $row['state'] ?? '' ),
				'row'     => array(
					'key'     => (string) $row['key'],
					'name'    => $name,
					'state'   => (string) ( $row['state'] ?? '' ),
					'country' => (string) ( $row['country'] ?? '' ),
					'since'   => is_numeric( $row['since'] ?? null ) ? (int) $row['since'] : 0,
					'current' => $count,
				),
			);
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				$by = strcmp( $a['fold'], $b['fold'] );

				return 0 !== $by ? $by : strcmp( $a['row']['key'], $b['row']['key'] );
			}
		);

		return $out;
	}

	/**
	 * What the filter counts, which a search never narrows.
	 *
	 * @return array{active: int, inactive: int, all: int, idle: int} The active and the inactive mentors, all of them, and
	 *                                                              the active ones with no current student.
	 */
	public static function counts(): array {
		$list    = self::read();
		$current = self::current_students( $list );
		$counts  = array(
			'active'   => 0,
			'inactive' => 0,
			'all'      => 0,
			'idle'     => 0,
		);

		foreach ( $list['mentors'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) ) {
				continue;
			}

			++$counts['all'];

			$state = (string) ( $row['state'] ?? '' );

			if ( WPCPM_Mentor_Records::ACTIVE === $state ) {
				++$counts['active'];
				$counts['idle'] += 0 === (int) ( $current[ (string) $row['key'] ] ?? 0 ) ? 1 : 0;
			} elseif ( WPCPM_Mentor_Records::INACTIVE === $state ) {
				++$counts['inactive'];
			}
		}

		return $counts;
	}

	/*
	 * The file
	 * --------------------------------------------------------------------
	 */

	/**
	 * Send the list as a CSV file: the mentors the address's state, search and narrowing leave, in its order, every page.
	 *
	 * In this order, before any row is read: the nonce, the capability, then the mode (with the setting off the record is
	 * read only and nothing is exported). It is a read, so the freeze of the record does not hold it. No reader is named
	 * to the list's state, so the rows a page are neither read nor kept.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! WPCPM_People::on_site() ) {
			wp_die( esc_html( self::read_only_line() ), 403 );
		}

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
		return 'mentors-' . wp_date( 'Y-m-d' ) . '.csv';
	}

	/**
	 * The file's cells: the headings, then a row for each mentor of the list. No address, no profile, no note and no
	 * answer: the seven columns below and nothing else. A country, a start or the hours a week not recorded are empty cells; a
	 * mentor with no name is named by the record's key, as in the list. A new column goes last, so the formulas of somebody
	 * who works with the file keep their columns.
	 *
	 * @param array[] $picked `picked()`, in the order shown.
	 * @return array[] Rows of cells.
	 */
	private static function matrix( array $picked ): array {
		$tongues = self::languages();
		$out     = array(
			array(
				__( 'Mentor', 'wpcredits-program-manager' ),
				__( 'State', 'wpcredits-program-manager' ),
				__( 'Country', 'wpcredits-program-manager' ),
				__( 'Languages', 'wpcredits-program-manager' ),
				__( 'Mentor since', 'wpcredits-program-manager' ),
				__( 'Current students', 'wpcredits-program-manager' ),
				__( 'Hours a week', 'wpcredits-program-manager' ),
			),
		);

		foreach ( $picked as $one ) {
			$row   = $one['row'];
			$name  = trim( $row['name'] );
			$out[] = array(
				'' !== $name ? $name : $row['key'],
				WPCPM_Mentor_Records::ACTIVE === $row['state'] ? __( 'Active', 'wpcredits-program-manager' ) : __( 'Inactive', 'wpcredits-program-manager' ),
				self::place( $row['country'] ),
				implode( ', ', $tongues[ $one['post'] ] ?? array() ),
				$row['since'] > 0 ? wp_date( 'Y-m-d', $row['since'] ) : '',
				(string) $row['current'],
				self::weekly( (int) $one['post'] ),
			);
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
	 * @return array `mentors` and `enrollments`, each a list of rows keyed by the record's key.
	 */
	private static function read(): array {
		if ( null === self::$list ) {
			$list = WPCPM_People_Views::list_view();

			self::$list = array(
				'mentors'     => isset( $list['mentors'] ) && is_array( $list['mentors'] ) ? $list['mentors'] : array(),
				'enrollments' => isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? $list['enrollments'] : array(),
			);
		}

		return self::$list;
	}

	/**
	 * How many current students each mentor has: the list's enrollments at a current state whose mentor is the key, compared
	 * exactly once trimmed.
	 *
	 * @param array $record `read()`.
	 * @return int[] Mentor key => the count.
	 */
	private static function current_students( array $record ): array {
		$current = array();

		foreach ( $record['enrollments'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['mentor'], $row['state'] ) || ! WPCPM_Enrollment_States::is_current( $row['state'] ) ) {
				continue;
			}

			$mentor = trim( (string) $row['mentor'] );

			if ( '' !== $mentor ) {
				$current[ $mentor ] = ( $current[ $mentor ] ?? 0 ) + 1;
			}
		}

		return $current;
	}

	/**
	 * How many current students each mentor has, by the mentor's key; a mentor with none is not in the answer.
	 *
	 * @return array<string, int>
	 */
	public static function current(): array {
		return self::current_students( self::read() );
	}

	/**
	 * When each mentor's account was last seen: a sign-in or a visit, whichever is later. Read once a request.
	 *
	 * @return array<int, int> Account => a Unix time, 0 for one with neither on record.
	 */
	private static function seen(): array {
		if ( null === self::$seen ) {
			self::$seen = WPCPM_Mentor_Engagement::last_seen( array_column( self::read()['mentors'], 'user_id' ) );
		}

		return self::$seen;
	}

	/**
	 * The accounts of each of `FOLLOW`, by the rule of the card Mentor engagement. Read once a request, and only when one
	 * is asked: it reads the mentors' notes and calls.
	 *
	 * @return array<string, array<int, true>>
	 */
	private static function follows(): array {
		if ( null === self::$follows ) {
			self::$follows = array_fill_keys( self::FOLLOW, array() );

			foreach ( WPCPM_Mentor_Engagement::report()['rows'] as $row ) {
				foreach ( self::FOLLOW as $view ) {
					if ( WPCPM_Mentor_Engagement::in_view( $row, $view ) ) {
						self::$follows[ $view ][ (int) $row['id'] ] = true;
					}
				}
			}
		}

		return self::$follows;
	}

	/**
	 * A choice of the field Follow up, '' for none and for one it does not have.
	 *
	 * @param string $value What was asked.
	 * @return string
	 */
	private static function follow( string $value ): string {
		return in_array( $value, self::FOLLOW, true ) ? $value : '';
	}

	/**
	 * What every mentor in the list holds under one meta key, by the record's post ID: one query of that key for each lot
	 * of records, so no other value of a record (an address, an answer, a sponsorship) is loaded.
	 *
	 * @param string $key The meta key.
	 * @return array<int, mixed> The value as stored; a record without the key is not in the answer.
	 */
	private static function held( string $key ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', array_column( self::read()['mentors'], 'post_id' ) ) ) ) );
		$out = array();

		foreach ( array_chunk( $ids, self::LOT ) as $chunk ) {
			$marks = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One read of one meta key for a lot of posts; the marks are one %d for each ID.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( {$marks} )", array_merge( array( $key ), $chunk ) ), ARRAY_N );

			foreach ( is_array( $found ) ? $found : array() as $one ) {
				$out[ (int) $one[0] ] = maybe_unserialize( $one[1] );
			}
		}

		return $out;
	}

	/**
	 * The languages of every mentor in the list, by the record's post ID. Read once a request, and only when a language is
	 * asked, the list is drawn or the file is made.
	 *
	 * @return array<int, string[]> The names each record holds; a record with none is not in the answer.
	 */
	private static function languages(): array {
		if ( null === self::$tongues ) {
			self::$tongues = array_filter( array_map( array( __CLASS__, 'names' ), self::held( WPCPM_Mentor_Records::META_LANGUAGES ) ) );
		}

		return self::$tongues;
	}

	/**
	 * A mentor's languages on one line, for under their name: all of them while they fit in `SPOKEN` characters, else
	 * those that fit, one at the least, and how many more.
	 *
	 * @param int $post_id The record's post ID.
	 * @return string Plain text; '' for a mentor with none recorded.
	 */
	public static function spoken( int $post_id ): string {
		$names = self::languages()[ $post_id ] ?? array();
		$line  = implode( ', ', $names );

		if ( mb_strlen( $line, 'UTF-8' ) <= self::SPOKEN ) {
			return $line;
		}

		$fits = array_slice( $names, 0, 1 );

		// The words for the others take a dozen characters.
		foreach ( array_slice( $names, 1 ) as $name ) {
			if ( mb_strlen( implode( ', ', $fits ) . ', ' . $name, 'UTF-8' ) > self::SPOKEN - 12 ) {
				break;
			}

			$fits[] = $name;
		}

		$more = count( $names ) - count( $fits );

		if ( $more > 0 ) {
			/* translators: %s: how many more there are than the names before it. */
			$fits[] = sprintf( _n( 'and %s more', 'and %s more', $more, 'wpcredits-program-manager' ), number_format_i18n( $more ) );
		}

		return implode( ', ', $fits );
	}

	/**
	 * How many hours a week a mentor said they have, as the record keeps it. No answer is no number, never 0, and so is a
	 * 0: nobody offers to mentor for no time.
	 *
	 * @param int $post_id The record's post ID.
	 * @return string As stored; '' for a mentor who gave none.
	 */
	private static function weekly( int $post_id ): string {
		if ( null === self::$hours ) {
			self::$hours = array();

			foreach ( self::held( WPCPM_Mentor_Records::META_HOURS ) as $id => $value ) {
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';

				if ( '' !== $value && ( ! is_numeric( $value ) || (float) $value > 0 ) ) {
					self::$hours[ $id ] = $value;
				}
			}
		}

		return self::$hours[ $post_id ] ?? '';
	}

	/**
	 * The column of the hours a week, for the list and for the page to check.
	 *
	 * @return array As `WPCPM_UI::table_open()` takes one.
	 */
	public static function hours_column(): array {
		return array(
			'key'   => 'hours',
			'label' => __( 'Hours a week', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
	}

	/**
	 * A mentor's cell in that column.
	 *
	 * @param int $post_id The record's post ID.
	 * @return string Escaped markup.
	 */
	public static function hours_cell( int $post_id ): string {
		$hours = self::weekly( $post_id );
		$hours = is_numeric( $hours ) ? number_format_i18n( (float) $hours, floor( (float) $hours ) === (float) $hours ? 0 : 1 ) : $hours;

		return '' === $hours
			? WPCPM_UI::cell( self::hours_column(), esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' )
			: WPCPM_UI::cell( self::hours_column(), esc_html( $hours ) );
	}

	/**
	 * The names a record's languages hold: a list, or a text with commas; each trimmed and kept once, in the record's
	 * order, a Languages record ID left out, as the public mentor list leaves it out.
	 *
	 * @param mixed $value The value as stored.
	 * @return string[]
	 */
	private static function names( $value ): array {
		$names = array();

		foreach ( is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $item ) {
			$item = is_scalar( $item ) ? trim( (string) $item ) : '';

			if ( '' !== $item && ! WPCPM_Airtable::is_record_id( $item ) && ! in_array( $item, $names, true ) ) {
				$names[] = $item;
			}
		}

		return $names;
	}

	/**
	 * A country as the list compares and writes it: its name, trimmed; '' for none, and for a Countries record ID,
	 * which is never drawn.
	 *
	 * @param mixed $country The country as the record keeps it.
	 * @return string
	 */
	private static function place( $country ): string {
		$place = is_scalar( $country ) ? trim( (string) $country ) : '';

		return '' === $place || WPCPM_Airtable::is_record_id( $place ) ? '' : $place;
	}

	/**
	 * The rows whose name holds the words (accents and letter case aside), or whose address holds them (letter case aside),
	 * or whose WordPress.org profile is the username typed, or whose record has the ID typed. The profiles are read from the mentor posts' meta, primed once.
	 *
	 * @param array[] $rows The list view's mentor rows.
	 * @param string  $find The words, trimmed and not empty.
	 * @return array[] The rows kept.
	 */
	private static function found( array $rows, string $find ): array {
		$words    = self::fold( $find );
		$address  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $find, 'UTF-8' ) : strtolower( $find );
		$username = WPCPM_Mentors_Sync::typed_username( $find );

		if ( '' !== $username && ! self::$primed ) {
			update_meta_cache( 'post', array_values( array_filter( array_map( 'intval', array_column( self::read()['mentors'], 'post_id' ) ) ) ) );
			self::$primed = true;
		}

		$kept = array();

		foreach ( $rows as $row ) {
			// A record's ID finds its mentor too: an answer to an Administrator's question gives the ID and never the name.
			$hold = (string) $row['key'] === $find
				|| false !== strpos( self::fold( (string) ( $row['name'] ?? '' ) ), $words )
				|| false !== strpos( self::fold_case( (string) ( $row['email'] ?? '' ) ), $address );

			if ( ! $hold && '' !== $username ) {
				$profile = get_post_meta( (int) ( $row['post_id'] ?? 0 ), WPCPM_Mentor_Records::META_PROFILE, true );
				$hold    = WPCPM_Mentors_Sync::wporg_username( $profile ) === $username;
			}

			if ( $hold ) {
				$kept[] = $row;
			}
		}

		return $kept;
	}

	/**
	 * Words as two are compared: accents taken off, lowercase, trimmed.
	 *
	 * @param mixed $text Words.
	 * @return string
	 */
	private static function fold( $text ): string {
		return self::fold_case( remove_accents( is_scalar( $text ) ? trim( (string) $text ) : '' ) );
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
	 * The state asked for, `active` when none or an unknown one is.
	 *
	 * @param array|null $from Where the choices are: the address, or the fields a press carried them in.
	 * @return string
	 */
	private static function shown( ?array $from = null ): string {
		$asked = self::asked( self::ARG_SHOW, $from );

		return in_array( $asked, self::SHOW, true ) ? $asked : 'active';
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
	 * The narrowing asked for.
	 *
	 * @param array|null $from Where the choices are.
	 * @return string[] `country`, `language`, `students`, `invite` and `follow`, each '' for none asked, and for a value
	 *                  its field does not have.
	 */
	private static function narrowed( ?array $from = null ): array {
		$students = self::asked( self::ARG_STUDENTS, $from );

		return array(
			'country'  => self::asked( self::ARG_COUNTRY, $from ),
			'language' => self::asked( self::ARG_LANGUAGE, $from ),
			'students' => in_array( $students, array( 'with', 'without' ), true ) ? $students : '',
			'invite'   => WPCPM_Mentor_Invites::choice( self::asked( self::ARG_INVITE, $from ) ),
			'follow'   => self::follow( self::asked( self::ARG_FOLLOW, $from ) ),
		);
	}

	/**
	 * One value of a narrowing: its words, trimmed; '' for none, and for a value that is no word.
	 *
	 * @param array  $narrow The narrowing given to `rows()`.
	 * @param string $name   `country`, `language`, `students`, `invite` or `follow`.
	 * @return string
	 */
	private static function narrow_value( array $narrow, string $name ): string {
		return isset( $narrow[ $name ] ) && is_scalar( $narrow[ $name ] ) ? trim( (string) $narrow[ $name ] ) : '';
	}

	/**
	 * Whether a mentor's value passes one narrowing: exactly the value asked, or none recorded when `none` is asked.
	 *
	 * @param string $asked The narrowing's value, '' for no narrowing.
	 * @param string $value The mentor's value, trimmed; '' for none recorded.
	 * @return bool
	 */
	private static function narrows( string $asked, string $value ): bool {
		if ( '' === $asked ) {
			return true;
		}

		return self::NONE === $asked ? '' === $value : $asked === $value;
	}

	/**
	 * What the list is sorted by, its page and its rows a page, from the address.
	 *
	 * @param int        $user_id The reader whose rows a page are read and kept; 0 for nobody (the file, a press).
	 * @param array|null $from    Where the choices are.
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( int $user_id, ?array $from = null ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sort_names( self::narrowed( $from )['invite'] ) ), 'mentor', 'asc', $from, $user_id );
	}

	/**
	 * The mentors in the order asked. They come by name, then by key, and mentors the sort holds equal stay so, both
	 * ways; a mentor with no country or no hours recorded, never seen or never invited comes last, both ways. No current student is a
	 * number, 0, and sorts as one.
	 *
	 * @param array[] $picked `picked()`.
	 * @param array   $state  `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $picked, array $state ): array {
		if ( 'mentor' === $state['sort'] && 'asc' === $state['dir'] ) {
			return $picked;
		}

		return WPCPM_List_State::order(
			$picked,
			$state,
			array(
				'mentor'      => static function ( array $one ) {
					return $one['fold'];
				},
				'country'     => static function ( array $one ) {
					$place = self::place( $one['row']['country'] );

					return '' === $place ? null : self::fold( $place );
				},
				'hours'       => static function ( array $one ) {
					$hours = self::weekly( (int) $one['post'] );

					return is_numeric( $hours ) ? (float) $hours : null;
				},
				'current'     => static function ( array $one ) {
					return (int) $one['row']['current'];
				},
				'seen'        => static function ( array $one ) {
					$at = self::seen()[ $one['account'] ] ?? 0;

					return $at > 0 ? $at : null;
				},
				self::INVITED => static function ( array $one ) {
					$at = WPCPM_Invites::last( $one['account'] );

					return $at > 0 ? $at : null;
				},
			)
		);
	}

	/**
	 * The columns the list sorts by, each with its heading and what it holds.
	 *
	 * @param string $invite The choice of the field Invitation: with one, the day each was invited is a column, and the
	 *                       country and the hours are none.
	 * @return array[] A sort's key => the column's name, then 'text', 'date' or 'number'.
	 */
	private static function sort_names( string $invite ): array {
		$names = array(
			'mentor'  => array( __( 'Mentor', 'wpcredits-program-manager' ), 'text' ),
			'country' => array( __( 'Country', 'wpcredits-program-manager' ), 'text' ),
			'hours'   => array( self::hours_column()['label'], 'number' ),
			'current' => array( __( 'Current students', 'wpcredits-program-manager' ), 'number' ),
			'seen'    => array( __( 'Last seen', 'wpcredits-program-manager' ), 'date' ),
		);

		if ( '' !== $invite ) {
			unset( $names['country'], $names['hours'] );
			$names[ self::INVITED ] = array( __( 'Invitation sent', 'wpcredits-program-manager' ), 'date' );
		}

		return $names;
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
				self::ARG_SHOW     => $show,
				self::ARG_FIND     => $find,
				self::ARG_COUNTRY  => $narrow['country'],
				self::ARG_LANGUAGE => $narrow['language'],
				self::ARG_STUDENTS => $narrow['students'],
				self::ARG_INVITE   => $narrow['invite'],
				self::ARG_FOLLOW   => $narrow['follow'],
			) + $list_args
		);
	}

	/**
	 * The list's address with some choices, as other places link to it: a card, an old address, an email.
	 *
	 * @param array $choices `show`, `find`, and any of `rows()`'s narrowing; each left out for none.
	 * @return string Not escaped.
	 */
	public static function list_url( array $choices = array() ): string {
		$choices += array_fill_keys( array( 'show', 'find', 'country', 'language', 'students', 'invite', 'follow' ), '' );

		return self::address( (string) $choices['show'], (string) $choices['find'], $choices );
	}

	/**
	 * The address of everybody invited, the ones an invitation went to last first.
	 *
	 * @return string Not escaped.
	 */
	public static function invited_last(): string {
		return WPCPM_List_State::address(
			self::list_url(
				array(
					'show'   => 'all',
					'invite' => WPCPM_Mentor_Invites::SENT,
				)
			),
			array(
				self::PREFIX . '_sort' => self::INVITED,
				self::PREFIX . '_dir'  => 'desc',
			)
		);
	}

	/**
	 * The list a press was made on, as it stood, or the mentor's card it was made on, whose way back keeps the list's
	 * choices: built from the choices its form
	 * carried, never from an address.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string Not escaped.
	 */
	public static function address_from( array $from ): string {
		$key  = self::asked( self::ARG_MENTOR, $from );
		$show = self::shown( $from );

		if ( '' !== $key ) {
			return self::url( array( self::ARG_MENTOR => $key ) + WPCPM_List_State::carried( self::PREFIX, $from ) );
		}

		return self::address( 'active' === $show ? '' : $show, self::asked( self::ARG_FIND, $from ), self::narrowed( $from ), WPCPM_List_State::args( self::list_state( 0, $from ) ) );
	}

	/**
	 * Everybody the filters of a press leave, on every page of its list, who can be selected.
	 *
	 * @param array $from The fields posted, whose nonce the handler has checked.
	 * @return string[] Mentor keys, in the list's order.
	 */
	public static function keys( array $from ): array {
		return array_column( array_column( self::takes( self::ordered( self::picked( self::shown( $from ), self::asked( self::ARG_FIND, $from ), self::narrowed( $from ) ), self::list_state( 0, $from ) ) ), 'row' ), 'key' );
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title and how many mentors are active and how many have no current student.
	 *
	 * @param array  $counts    `counts()`.
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( array $counts, string $page_name ): void {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'Mentors', 'wpcredits-program-manager' ) );
		printf(
			'<p class="wpcpm-head__lede">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: how many mentors are active, 2: how many of them have no current student. */
					_n( '%1$s active mentor; %2$s with no current student.', '%1$s active mentors; %2$s with no current student.', $counts['active'], 'wpcredits-program-manager' ),
					number_format_i18n( $counts['active'] ),
					number_format_i18n( $counts['idle'] )
				)
			)
		);
		echo '</div></header>';
	}

	/**
	 * The filter's tabs, in their order, each with its name.
	 *
	 * @return string[]
	 */
	private static function tabs(): array {
		return array(
			'active'   => __( 'Active', 'wpcredits-program-manager' ),
			'inactive' => __( 'Inactive', 'wpcredits-program-manager' ),
			'all'      => __( 'All', 'wpcredits-program-manager' ),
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
				'id'      => 'wpcpm-mentors-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sort_names( $narrow['invite'] ),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The list's fields, each once: the search, then a country, a language, whether a mentor has current students, the
	 * invitation and what to follow up. The countries and the languages are the ones the list's mentors hold, whatever
	 * state is shown, each in the one combobox; the others are short fixed lists, selects. `WPCPM_UI::narrow()` prints
	 * them and `WPCPM_UI::chosen()` says which hold a choice.
	 *
	 * @param string   $find   The words asked for.
	 * @param string[] $narrow The narrowing asked for.
	 * @return array[] As `WPCPM_UI::field()` takes them, each with its `key`.
	 */
	private static function fields( string $find, array $narrow ): array {
		$all   = __( 'All', 'wpcredits-program-manager' );
		$none  = __( 'Not recorded', 'wpcredits-program-manager' );
		$lands = array();
		$held  = array();
		$views = WPCPM_Mentor_Engagement::views();

		foreach ( self::read()['mentors'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) ) {
				continue;
			}

			$place = self::place( $row['country'] ?? '' );

			if ( '' !== $place ) {
				$lands[ $place ] = $place;
			}
		}

		foreach ( self::languages() as $names ) {
			foreach ( $names as $name ) {
				$held[ $name ] = $name;
			}
		}

		$fields = array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-mentors-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a mentor', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
				'attrs' => array( 'placeholder' => __( 'Name, email or username', 'wpcredits-program-manager' ) ),
			),
			array(
				'key'     => 'country',
				'id'      => 'wpcpm-mentors-country',
				'name'    => self::ARG_COUNTRY,
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => array( '' => $all ) + self::sorted( $lands ) + array( self::NONE => $none ),
				'value'   => $narrow['country'],
			),
			array(
				'key'     => 'language',
				'id'      => 'wpcpm-mentors-language',
				'name'    => self::ARG_LANGUAGE,
				'label'   => __( 'Language', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => array( '' => $all ) + self::sorted( $held ) + array( self::NONE => $none ),
				'value'   => $narrow['language'],
			),
			array(
				'key'     => 'students',
				'id'      => 'wpcpm-mentors-students',
				'name'    => self::ARG_STUDENTS,
				'label'   => __( 'Students', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => array(
					''        => $all,
					'with'    => __( 'With current students', 'wpcredits-program-manager' ),
					'without' => __( 'With no current student', 'wpcredits-program-manager' ),
				),
				'value'   => $narrow['students'],
			),
		);

		return array_merge(
			$fields,
			WPCPM_Mentor_Invites::field( $narrow['invite'] ),
			array(
				array(
					'key'     => 'follow',
					'id'      => 'wpcpm-mentors-follow',
					'name'    => self::ARG_FOLLOW,
					'label'   => __( 'Follow up', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'options' => array( '' => $all ) + array_intersect_key( array_replace( array_fill_keys( self::FOLLOW, '' ), $views ), array_flip( self::FOLLOW ) ),
					'value'   => $narrow['follow'],
				),
			)
		);
	}

	/**
	 * Names in the order a reader expects, without regard to accents or letter case, then as they are written.
	 *
	 * @param string[] $names The names.
	 * @return string[] Each name by itself, sorted.
	 */
	private static function sorted( array $names ): array {
		$have = array();

		foreach ( $names as $name ) {
			$have[] = array( self::fold( $name ), (string) $name );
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
			$out[ $one[1] ] = $one[1];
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
			self::ARG_COUNTRY      => $narrow['country'],
			self::ARG_LANGUAGE     => $narrow['language'],
			self::ARG_STUDENTS     => $narrow['students'],
			self::ARG_INVITE       => $narrow['invite'],
			self::ARG_FOLLOW       => $narrow['follow'],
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
	 * The state as the list and the page to check draw it.
	 *
	 * @param string $state The record's state.
	 * @return string Escaped markup.
	 */
	public static function state_tag( string $state ): string {
		return WPCPM_Mentor_Records::ACTIVE === $state ? WPCPM_UI::tag( __( 'Active', 'wpcredits-program-manager' ), 'green' ) : WPCPM_UI::tag( __( 'Inactive', 'wpcredits-program-manager' ) );
	}

	/**
	 * The table, a mentor a row, its headings links that sort the list but for State, and under it the paging line.
	 * Once the site keeps the record each row has its box, and the bar with every action
	 * is over the table. The day a mentor started is on their own page and in the file: a row's width goes to what finds a
	 * mentor who has time.
	 *
	 * @param array[]  $rows    The page's mentors, as `picked()` shapes them.
	 * @param array    $chosen  `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`: the page drawn, the pages and the mentors the choices leave.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 * @param string   $invite  The choice of the field Invitation: with one, the day each was invited and a button stand in
	 *                          the place of the country and the hours.
	 * @param array[]  $picked  The mentors of every page, in the order asked.
	 */
	private static function render_list( array $rows, array $chosen, array $page, callable $address, string $invite, array $picked ): void {
		$mentor   = array(
			'key'    => 'mentor',
			'label'  => __( 'Mentor', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$country  = array(
			'key'   => 'country',
			'label' => __( 'Country', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$students = array(
			'key'   => 'current',
			'label' => __( 'Current students', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$seen     = array(
			'key'   => 'seen',
			'label' => __( 'Last seen', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$invited  = array(
			'key'   => self::INVITED,
			'label' => __( 'Invitation sent', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$state    = array(
			'key'   => 'state',
			'label' => __( 'State', 'wpcredits-program-manager' ),
			'kind'  => 'short',
			'joins' => true,
		);
		$action   = array(
			'key'   => 'action',
			'label' => '',
			'kind'  => 'action',
		);
		$invites  = '' !== $invite;
		$columns  = $invites ? array( $mentor, $students, $seen, $invited, $state, $action ) : array( $mentor, $country, self::hours_column(), $students, $seen, $state );
		$sorts    = self::sort_names( $invite );

		// A heading sorts by its column: ascending, and descending on the column the list is sorted by ascending.
		foreach ( $columns as $at => $column ) {
			if ( isset( $sorts[ $column['key'] ] ) ) {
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
		}

		$here  = $address( WPCPM_List_State::args( $chosen ) );
		$site  = WPCPM_People::on_site();
		$facts = $site ? WPCPM_Mentor_Invites::of_rows( $rows ) : array();
		$cans  = $site ? self::cans( $rows, $facts ) : array();
		$on    = $site ? array_flip( WPCPM_Mentors_Bulk_View::chosen( array_keys( $cans ), array_column( array_column( $picked, 'row' ), 'key' ) ) ) : array();
		$times = self::seen();
		$out   = WPCPM_UI::table_open( $columns, array( 'caption' => __( 'Mentors', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $i => $one ) {
			$row    = $one['row'];
			$fact   = $facts[ $i ] ?? array();
			$name   = '' !== trim( $row['name'] ) ? $row['name'] : $row['key'];
			$link   = '<a href="' . esc_url( WPCPM_List_State::address( $here, array( self::ARG_MENTOR => $row['key'] ) ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>';
			$speaks = self::spoken( (int) $one['post'] );
			$link  .= '' !== $speaks ? WPCPM_UI::cell_sub( $speaks ) : '';
			$link   = $site ? WPCPM_UI::pick_cell( WPCPM_Mentors_Bulk_View::box( $row['key'], $name, $cans[ $row['key'] ], isset( $on[ $row['key'] ] ) ), $link ) : $link;
			$place  = trim( $row['country'] );
			$out   .= WPCPM_UI::row_open() . WPCPM_UI::cell( $mentor, $link );

			if ( ! $invites ) {
				$out .= '' === $place || WPCPM_Airtable::is_record_id( $place )
					? WPCPM_UI::cell( $country, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' )
					: WPCPM_UI::cell( $country, esc_html( $row['country'] ) );
				$out .= self::hours_cell( (int) $one['post'] );
			}

			$out .= WPCPM_UI::cell( $students, esc_html( number_format_i18n( $row['current'] ) ) );

			$out .= self::seen_cell( $seen, $times, $one['account'] );

			if ( $invites ) {
				$out .= array() === $fact ? WPCPM_UI::cell( $invited, esc_html__( 'No account', 'wpcredits-program-manager' ), 'empty' ) : WPCPM_UI::cell( $invited, WPCPM_Mentor_Invites::cell( $fact ) );
			}

			$out .= WPCPM_UI::cell( $state, self::state_tag( $row['state'] ) );
			$out .= $invites ? WPCPM_UI::cell( $action, array() === $fact ? '' : WPCPM_Mentor_Invites::action( $fact, $here ) ) : '';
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
				'label' => __( 'Mentors, pages', 'wpcredits-program-manager' ),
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

		$whole = $site ? count( self::takes( $picked ) ) : 0;
		$bar   = WPCPM_Mentors_Bulk_View::bar( $cans, count( array_intersect_key( array_filter( $cans ), $on ) ), self::elsewhere( $picked, array_diff_key( $on, $cans ) ), $here, $whole, (int) $page['pages'] );

		echo WPCPM_Mentors_Bulk_View::around( $bar, $out . $paging ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, in WPCPM_UI::paging() and in WPCPM_Mentors_Bulk_View.
	}

	/**
	 * The day a mentor was last seen, or why there is none.
	 *
	 * @param array $column  The column.
	 * @param int[] $times   `seen()`.
	 * @param int   $account The mentor's account, 0 for none.
	 * @return string Escaped markup.
	 */
	private static function seen_cell( array $column, array $times, int $account ): string {
		if ( ( $times[ $account ] ?? 0 ) > 0 ) {
			return WPCPM_UI::cell( $column, WPCPM_UI::whole( WPCPM_Dates::day( $times[ $account ] ) ) );
		}

		return WPCPM_UI::cell( $column, $account > 0 ? esc_html__( 'Not on record', 'wpcredits-program-manager' ) : esc_html__( 'No account', 'wpcredits-program-manager' ), 'empty' );
	}

	/**
	 * What the mentors selected on other pages can be selected for.
	 *
	 * @param array[] $picked The mentors of every page.
	 * @param array   $on     The keys of those selected on other pages, as keys.
	 * @return array[] By the mentor's key, their actions.
	 */
	private static function elsewhere( array $picked, array $on ): array {
		$rows = array();

		foreach ( array() === $on ? array() : self::takes( $picked ) as $one ) {
			if ( isset( $on[ $one['row']['key'] ] ) ) {
				$rows[] = $one;
			}
		}

		return self::cans( $rows, WPCPM_Mentor_Invites::of_rows( $rows ) );
	}

	/**
	 * Of some mentors, those that can be selected.
	 *
	 * @param array[] $picked As `picked()` shapes them.
	 * @return array[]
	 */
	private static function takes( array $picked ): array {
		return array_filter(
			$picked,
			static function ( array $one ): bool {
				return WPCPM_Mentors_Bulk::takes( $one['row']['state'] );
			}
		);
	}

	/**
	 * What each of some mentors can be selected for.
	 *
	 * @param array[] $rows  As `picked()` shapes them.
	 * @param array[] $facts For each, in order, `WPCPM_Mentor_Invites::of_rows()`.
	 * @return array[] By the mentor's key, their actions.
	 */
	private static function cans( array $rows, array $facts ): array {
		$out = array();

		foreach ( $rows as $i => $one ) {
			$out[ $one['row']['key'] ] = WPCPM_Mentors_Bulk::can( $one['row']['state'], $facts[ $i ] ?? array() );
		}

		return $out;
	}
}
