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
 * `?wpcpm_view=mentors`, with each mentor's country, current students, start and state, shown by state (Active, Inactive,
 * All), found by name, address or WordPress.org username, narrowed by country, language and whether a mentor has
 * current students, sorted by a column and drawn a page at a time.
 *
 * **The view:** the head says how many mentors are active and how many of them have no current student; the bar holds the
 * filter (each choice with its count, which neither a search nor a narrowing changes) and the search, and under them the
 * fields that narrow the list, always in view; then one table, a mentor a row, the name the row's one link to the mentor's card
 * (`ARG_MENTOR`), three of its headings links that sort, and under it the paging line; or one line when nothing matches.
 * Once the site keeps the record, a foot offers the list as a CSV file (`handle_csv()`): every page of what the choices
 * leave, with no address in it. With the setting off the view reads the same record and says in one muted line that it
 * is read only until the site keeps the record.
 *
 * **Where the rows come from:** the list view (`WPCPM_People_Views::list_view()`), read once a request, never a record at
 * a time. A mentor's current students are counted from the list's enrollments. The address and the profile are matched
 * and never carried into a row. The languages are not in the list view: they are read from the records in one query of
 * their own meta key (`languages()`), so no other value of a record is loaded for them.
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

	/** The list's prefix in the address: its sort, its direction, its page and its rows a page (`WPCPM_List_State`). */
	private const PREFIX = 'wpcpm_mentors';

	/** The columns the list sorts by; it opens sorted by the first. */
	private const SORTS = array( 'mentor', 'country', 'current' );

	/** The action that sends the list as a CSV file, and the action of its nonce. */
	private const ACTION_CSV = 'wpcpm_mentors_csv';

	/** How many records' languages one query reads. */
	private const LOT = 500;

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

		self::render_head( $counts, (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		if ( ! WPCPM_People::on_site() ) {
			echo WPCPM_UI::intro( self::read_only_line(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		// The mentors the choices leave, in the order asked, and of them the page asked.
		$page = WPCPM_List_State::slice( self::ordered( self::picked( $show, $find, $narrow ), $state ), $state );

		// The list's address with some choices: the state shown (left out when it is the one the list opens with), the
		// search and the narrowing, then the sort, the page and the rows.
		$to   = static function ( string $words, array $by, array $list_args ) use ( $show ): string {
			return self::address( 'active' === $show ? '' : $show, $words, $by, $list_args );
		};
		$link = static function ( array $list_args ) use ( $to, $find, $narrow ): string {
			return $to( $find, $narrow, $list_args );
		};
		// One choice taken off, or all of them: the state and the sort stay, and the list starts at its first page.
		$first   = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
		$without = static function ( string $key ) use ( $to, $find, $narrow, $first ): string {
			return 'find' === $key ? $to( '', $narrow, $first ) : $to( $find, array_merge( $narrow, array( $key => '' ) ), $first );
		};
		$fields  = self::fields( $find, $narrow );
		$total   = (int) $page['total'];

		self::render_bar( $show, $find, $narrow, $fields, $counts, $state );
		echo WPCPM_UI::chosen( $fields, $without, $to( '', array_fill_keys( array_keys( $narrow ), '' ), $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( $total > 0 ) {
			/* translators: %s: how many mentors the list holds. */
			$count = sprintf( _n( '%s mentor', '%s mentors', $total, 'wpcredits-program-manager' ), number_format_i18n( $total ) );

			echo WPCPM_UI::list_head( $count, self::file_form( $show, $find, $narrow, $state, $page ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in file_form().
		}

		self::render_list( array_column( $page['rows'], 'row' ), $state, $page, $link );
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
	 * @param string $find   Words, an address or a WordPress.org username; '' for none.
	 * @param array  $narrow `country` (a country's name, or `none`), `language` (a language's name, or `none`) and
	 *                       `students` (`with` or `without`); each '' or left out for none.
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
	 * @return array[] Each: `fold` (the name as two names are compared), `post` (the record's post ID, 0 for none) and
	 *                 `row` (a row of `rows()`).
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
		$tongues  = '' !== $language ? self::languages() : array();
		$current  = self::current_students( $list );
		$out      = array();

		foreach ( $have as $row ) {
			$count = (int) ( $current[ (string) $row['key'] ] ?? 0 );
			$post  = is_numeric( $row['post_id'] ?? null ) ? (int) $row['post_id'] : 0;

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
				'fold' => self::fold( $name ),
				'post' => $post,
				'row'  => array(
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
	 * answer: the six columns below and nothing else. A country not recorded and a start not recorded are empty cells; a
	 * mentor with no name is named by the record's key, as in the list.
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
	 * The languages of every mentor in the list, by the record's post ID: one query of the languages' own meta key for
	 * each lot of records, so no other value of a record (an address, an answer, a sponsorship) is loaded. Read once a
	 * request, and only when a language is asked, the fields are drawn or the file is made.
	 *
	 * @return array<int, string[]> The names each record holds; a record with none is not in the answer.
	 */
	private static function languages(): array {
		if ( null === self::$tongues ) {
			global $wpdb;

			$ids = array_values( array_unique( array_filter( array_map( 'intval', array_column( self::read()['mentors'], 'post_id' ) ) ) ) );
			$out = array();

			foreach ( array_chunk( $ids, self::LOT ) as $chunk ) {
				$marks = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One read of one meta key for a lot of posts; the marks are one %d for each ID.
				$found = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( {$marks} )", array_merge( array( WPCPM_Mentor_Records::META_LANGUAGES ), $chunk ) ), ARRAY_N );

				foreach ( is_array( $found ) ? $found : array() as $one ) {
					$names = self::names( maybe_unserialize( $one[1] ) );

					if ( array() !== $names ) {
						$out[ (int) $one[0] ] = $names;
					}
				}
			}

			self::$tongues = $out;
		}

		return self::$tongues;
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
	 * or whose WordPress.org profile is the username typed. The profiles are read from the mentor posts' meta, primed once.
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
			$hold = false !== strpos( self::fold( (string) ( $row['name'] ?? '' ) ), $words )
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
	 * @return string
	 */
	private static function shown(): string {
		$asked = self::asked( self::ARG_SHOW );

		return in_array( $asked, self::SHOW, true ) ? $asked : 'active';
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
	 * The narrowing asked for.
	 *
	 * @return string[] `country`, `language` and `students`, each '' for none asked; a `students` value that is neither
	 *                  `with` nor `without` is none asked.
	 */
	private static function narrowed(): array {
		$students = self::asked( self::ARG_STUDENTS );

		return array(
			'country'  => self::asked( self::ARG_COUNTRY ),
			'language' => self::asked( self::ARG_LANGUAGE ),
			'students' => in_array( $students, array( 'with', 'without' ), true ) ? $students : '',
		);
	}

	/**
	 * One value of a narrowing: its words, trimmed; '' for none, and for a value that is no word.
	 *
	 * @param array  $narrow The narrowing given to `rows()`.
	 * @param string $name   `country`, `language` or `students`.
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
	 * @param int $user_id The reader whose rows a page are read and kept; 0 for nobody (the file).
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( int $user_id ): array {
		return WPCPM_List_State::read( self::PREFIX, self::SORTS, 'mentor', 'asc', null, $user_id );
	}

	/**
	 * The mentors in the order asked. They come by name, then by key, and mentors the sort holds equal stay so, both
	 * ways; a mentor with no country recorded comes last, both ways. No current student is a number, 0, and sorts as one.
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
				'mentor'  => static function ( array $one ) {
					return $one['fold'];
				},
				'country' => static function ( array $one ) {
					$place = self::place( $one['row']['country'] );

					return '' === $place ? null : self::fold( $place );
				},
				'current' => static function ( array $one ) {
					return (int) $one['row']['current'];
				},
			)
		);
	}

	/**
	 * The columns the list sorts by, each with its heading and what it holds.
	 *
	 * @return array[] A sort's key => the column's name, then 'text', 'date' or 'number'.
	 */
	private static function sort_names(): array {
		return array(
			'mentor'  => array( __( 'Mentor', 'wpcredits-program-manager' ), 'text' ),
			'country' => array( __( 'Country', 'wpcredits-program-manager' ), 'text' ),
			'current' => array( __( 'Current students', 'wpcredits-program-manager' ), 'number' ),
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
				self::ARG_SHOW     => $show,
				self::ARG_FIND     => $find,
				self::ARG_COUNTRY  => $narrow['country'],
				self::ARG_LANGUAGE => $narrow['language'],
				self::ARG_STUDENTS => $narrow['students'],
			) + $list_args
		);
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

		foreach ( array(
			'active'   => __( 'Active', 'wpcredits-program-manager' ),
			'inactive' => __( 'Inactive', 'wpcredits-program-manager' ),
			'all'      => __( 'All', 'wpcredits-program-manager' ),
		) as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				'href'    => self::address( $key, $find, $narrow, $kept ),
				'current' => $show === $key,
			);
		}

		echo '<form method="get" role="search">';
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Administrators_Dashboard::VIEW_ARG ), esc_attr( self::VIEW ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-mentors-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sort_names(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The list's fields, each once: the search, then a country, a language and whether a mentor has current students.
	 * The countries and the languages are the ones the list's mentors hold, whatever state is shown, each in the one
	 * combobox; the third is a short fixed list, a select. `WPCPM_UI::narrow()` prints them and `WPCPM_UI::chosen()`
	 * says which hold a choice.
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

		return array(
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
	 * The table, a mentor a row, three of its headings links that sort the list, and under it the paging line; or the
	 * one line that says none matches.
	 *
	 * @param array[]  $rows    The page's rows, as `rows()` shapes them.
	 * @param array    $chosen  `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`: the page drawn, the pages and the mentors the choices leave.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 */
	private static function render_list( array $rows, array $chosen, array $page, callable $address ): void {
		if ( array() === $rows ) {
			echo WPCPM_UI::list_empty( __( 'No mentor matches.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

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
			'key'   => 'students',
			'label' => __( 'Current students', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$since    = array(
			'key'   => 'since',
			'label' => __( 'Since', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$state    = array(
			'key'   => 'state',
			'label' => __( 'State', 'wpcredits-program-manager' ),
			'kind'  => 'short',
			'joins' => true,
		);
		$columns  = array( $mentor, $country, $students, $since, $state );

		// The first three headings sort by their column: ascending, and descending on the column the list is sorted by
		// ascending. Since and State are plain words.
		foreach ( self::SORTS as $at => $sort ) {
			$columns[ $at ]['sort'] = array(
				'href' => $address(
					WPCPM_List_State::args(
						$chosen,
						array(
							'sort' => $sort,
							'dir'  => WPCPM_List_State::heading_dir( $chosen, $sort ),
						)
					)
				),
				'now'  => $chosen['sort'] === $sort ? $chosen['dir'] : '',
			);
		}

		$out = WPCPM_UI::table_open( $columns, array( 'caption' => __( 'Mentors', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$name  = '' !== trim( $row['name'] ) ? $row['name'] : $row['key'];
			$link  = '<a href="' . esc_url( add_query_arg( self::ARG_MENTOR, $row['key'], WPCPM_Administrators_Dashboard::view_url( self::VIEW ) ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>';
			$place = trim( $row['country'] );
			$out  .= WPCPM_UI::row_open() . WPCPM_UI::cell( $mentor, $link );
			$out  .= '' === $place || WPCPM_Airtable::is_record_id( $place )
				? WPCPM_UI::cell( $country, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' )
				: WPCPM_UI::cell( $country, esc_html( $row['country'] ) );
			$out  .= WPCPM_UI::cell( $students, esc_html( number_format_i18n( $row['current'] ) ) );
			$out  .= $row['since'] > 0
				? WPCPM_UI::cell( $since, WPCPM_UI::whole( WPCPM_Dates::day( (int) $row['since'] ) ) )
				: WPCPM_UI::cell( $since, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' );
			$out  .= WPCPM_UI::cell( $state, WPCPM_Mentor_Records::ACTIVE === $row['state'] ? WPCPM_UI::tag( __( 'Active', 'wpcredits-program-manager' ), 'green' ) : WPCPM_UI::tag( __( 'Inactive', 'wpcredits-program-manager' ) ) );
			$out  .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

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

		echo $paging; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::paging().
	}
}
