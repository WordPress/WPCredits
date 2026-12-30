<?php
/**
 * The Mentor impact view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the people who manage the program see what the mentoring adds up to: a view of the Administrator Dashboard's
 * frame, at `?wpcpm_view=mentor-impact`, with the totals the public Mentor impact page is counted from, a row per live
 * mentor record and every contribution area.
 *
 * **The view:** the head says how many mentors are active and how many students have a mentor now; then the totals, a
 * figure a row; one muted line on who counts and how the count differs from the Mentors view's, and one on the
 * students To date holds who are still to start; the bar with the filter (each choice
 * with its count, which a search never narrows) and the search by name; one table, a mentor a row, in the order the
 * report gives (the most students in the program first, then by name), the name the row's one link, to the mentor's
 * card in the Mentors view; and the contribution areas, the ones the public page leaves out marked. When the figures
 * could not be counted the view says so in one line and draws no table.
 *
 * **Where it comes from:** `WPCPM_Mentor_Impact::report()`, counted afresh for each drawing and kept nowhere, because it
 * names people. Calls, group sessions and notes are the Engagement tab's own figures for the mentor's account
 * (`WPCPM_Mentor_Engagement::report()`); a record with no account, or an account the tab has no row for, leaves the
 * three cells blank, and a muted line above the table says what a blank means. A cell never holds a hyphen alone:
 * WordPress's texturizer would draw it as a dash on the page.
 *
 * **What the table leaves out:** the day a mentor started. Ten columns fit the dashboard's main area from 880px, where
 * a wide table stops stacking; with an eleventh for the day the table needs about 980px and would run out of the page
 * at a 1200px window. The Mentors view and the mentor's card show the day. For the same reason no column says how many
 * of a mentor's students are still to start: To date less the other three columns does (design, section 14).
 *
 * The dashboard draws the view only while the site keeps the record (`shown()`). The view writes nothing, asks
 * Airtable nothing and hooks nothing.
 */
final class WPCPM_Mentor_Impact_View {

	/** The view's name in the dashboard's address. */
	const VIEW = 'mentor-impact';

	/** The mentors shown. */
	const ARG_SHOW = 'wpcpm_impact_show';

	/** Find: a name. */
	const ARG_FIND = 'wpcpm_impact_find';

	/** The list's prefix for its sort, direction, page and rows (`WPCPM_List_State`). */
	private const PREFIX = 'wpcpm_impact';

	/** The list's own place on the page, under the totals: every address of the list leads there. */
	private const LIST_ID = 'wpcpm-mentor-impact-list';

	/** The CSV's action on admin-post.php, and the key its nonce is made with. */
	private const ACTION_CSV = 'wpcpm_mentor_impact_csv';

	/** The choices of the filter, the first the default. */
	private const SHOW = array( 'all', 'with', 'without', 'over', 'graduate', 'inactive' );

	/**
	 * Whether the dashboard has the view: only while the site keeps the record, since the figures are counted from it.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return class_exists( 'WPCPM_Mentor_Impact' ) && class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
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
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! class_exists( 'WPCPM_Mentor_Impact' ) ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		$report  = WPCPM_Mentor_Impact::report();
		$report  = is_array( $report ) ? $report : array();
		$source  = isset( $report['source'] ) && is_string( $report['source'] ) ? $report['source'] : '';
		$counted = 'record' === $source;

		// The copies in charge: there are no figures, and the dashboard draws its Overview at this address.
		if ( ! $counted && 'unavailable' !== $source ) {
			return;
		}

		$totals    = $counted && isset( $report['totals'] ) && is_array( $report['totals'] ) ? $report['totals'] : array();
		$mentoring = $counted && isset( $report['mentoring'] ) && is_array( $report['mentoring'] ) ? $report['mentoring'] : array();

		self::render_head( $counted ? array( self::whole( $totals, 'active' ), self::whole( $mentoring, 'now' ) ) : array(), (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		if ( ! $counted ) {
			echo WPCPM_UI::intro( __( 'The mentor impact figures could not be counted just now. PHP\'s error log says where.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			return;
		}

		$rows = self::clean( isset( $report['rows'] ) && is_array( $report['rows'] ) ? $report['rows'] : array() );
		$show = self::asked_show();
		$find = self::asked( self::ARG_FIND );

		self::render_totals( $totals, $mentoring );
		echo WPCPM_UI::intro( __( 'A student counts here once, from Enrolled on and from their start day, and test schools are left out. The Mentors view also counts registered students and students at test schools, so its count of mentors with no current student can differ.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		echo WPCPM_UI::intro( __( 'To date also counts a mentor\'s students who have not started yet. Until their start day they are in no other column, except Left when they have already left.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		echo WPCPM_UI::intro( __( 'Calls, Group sessions and Notes are counted from the mentor\'s account, so they are blank for a record with no account.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		$state   = self::list_state( get_current_user_id() );
		$engaged = self::engagement();
		$page    = WPCPM_List_State::slice( self::ordered( self::matching( $rows, $show, $find ), $state, $engaged ), $state );
		$link    = static function ( array $list_args ) use ( $show, $find ): string {
			return self::address( $show, $find, $list_args );
		};

		echo '<div id="' . esc_attr( self::LIST_ID ) . '">';
		self::render_bar( $show, $find, self::counted( $rows ), $state );

		if ( $page['total'] > 0 ) {
			/* translators: %s: how many mentors the list holds. */
			$count = sprintf( _n( '%s mentor', '%s mentors', (int) $page['total'], 'wpcredits-program-manager' ), number_format_i18n( $page['total'] ) );

			echo WPCPM_UI::list_head( $count, self::file_form( $show, $find, $state, $page ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part and in file_form().
		}

		self::render_list( $page['rows'], $engaged, $state, $page, $link );
		echo '</div>';
		self::render_areas( isset( $report['areas'] ) && is_array( $report['areas'] ) ? $report['areas'] : array() );
	}

	/**
	 * What the filter counts, which a search never narrows.
	 *
	 * @param array[] $rows The report's rows.
	 * @return array<string, int> By the filter's keys, in its order.
	 */
	public static function counts( array $rows ): array {
		return self::counted( self::clean( $rows ) );
	}

	/**
	 * The rows shown: those of a choice of the filter, then those whose name holds the words asked for, in the order
	 * given.
	 *
	 * @param array[] $rows The report's rows.
	 * @param string  $show A key of the filter; anything else is `all`.
	 * @param string  $find Words of a name; '' for none.
	 * @return array[] Each: key, user_id, name, state, now, to_date, graduated, left, schools.
	 */
	public static function rows( array $rows, string $show, string $find ): array {
		return self::matching( self::clean( $rows ), $show, $find );
	}

	/*
	 * The rows
	 * --------------------------------------------------------------------
	 */

	/**
	 * The report's rows as the view draws them: an entry with no key is passed over, every count is a whole number, a
	 * state that is not active is inactive, and a name that is not text is none.
	 *
	 * @param array $rows The report's rows, as they came.
	 * @return array[]
	 */
	private static function clean( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$key = is_array( $row ) && isset( $row['key'] ) && is_scalar( $row['key'] ) ? trim( (string) $row['key'] ) : '';

			if ( '' === $key ) {
				continue;
			}

			$out[] = array(
				'key'       => $key,
				'user_id'   => self::whole( $row, 'user_id' ),
				'name'      => isset( $row['name'] ) && is_string( $row['name'] ) ? trim( $row['name'] ) : '',
				'state'     => isset( $row['state'] ) && WPCPM_Mentor_Records::ACTIVE === $row['state'] ? WPCPM_Mentor_Records::ACTIVE : WPCPM_Mentor_Records::INACTIVE,
				'now'       => self::whole( $row, 'now' ),
				'to_date'   => self::whole( $row, 'to_date' ),
				'graduated' => self::whole( $row, 'graduated' ),
				'left'      => self::whole( $row, 'left' ),
				'schools'   => self::whole( $row, 'schools' ),
			);
		}

		return $out;
	}

	/**
	 * A count out of what a report holds: a whole number, never under zero; zero when it is missing or not a number.
	 *
	 * @param array  $from The row or the totals.
	 * @param string $key  The count's key.
	 * @return int
	 */
	private static function whole( array $from, string $key ): int {
		return isset( $from[ $key ] ) && is_numeric( $from[ $key ] ) ? max( 0, (int) $from[ $key ] ) : 0;
	}

	/**
	 * Whether a row belongs to a choice of the filter.
	 *
	 * @param array  $row  A row of `clean()`.
	 * @param string $show A key of the filter.
	 * @return bool
	 */
	private static function belongs( array $row, string $show ): bool {
		$active = WPCPM_Mentor_Records::ACTIVE === $row['state'];

		switch ( $show ) {
			case 'with':
				return $active && $row['now'] > 0;
			case 'without':
				return $active && 0 === $row['now'];
			case 'over':
				return $active && $row['now'] > WPCPM_Mentor_Impact::MANY;
			case 'graduate':
				return $row['graduated'] > 0;
			case 'inactive':
				return ! $active;
			default:
				return true;
		}
	}

	/**
	 * How many rows each choice of the filter holds.
	 *
	 * @param array[] $rows Rows of `clean()`.
	 * @return array<string, int>
	 */
	private static function counted( array $rows ): array {
		$counts = array_fill_keys( self::SHOW, 0 );

		foreach ( $rows as $row ) {
			foreach ( self::SHOW as $show ) {
				$counts[ $show ] += self::belongs( $row, $show ) ? 1 : 0;
			}
		}

		return $counts;
	}

	/**
	 * The rows of a choice whose name holds the words asked for. A key is never matched: a record with no name is drawn
	 * as its key, and is found by no words.
	 *
	 * @param array[] $rows Rows of `clean()`.
	 * @param string  $show A key of the filter; anything else is `all`.
	 * @param string  $find Words of a name; '' for none.
	 * @return array[]
	 */
	private static function matching( array $rows, string $show, string $find ): array {
		$show  = in_array( $show, self::SHOW, true ) ? $show : self::SHOW[0];
		$words = self::fold( $find );
		$out   = array();

		foreach ( $rows as $row ) {
			if ( ! self::belongs( $row, $show ) ) {
				continue;
			}

			if ( '' !== $words && ( '' === $row['name'] || false === strpos( self::fold( $row['name'] ), $words ) ) ) {
				continue;
			}

			$out[] = $row;
		}

		return $out;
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
	 * The columns, each with its name and what it holds; every one sorts the list.
	 *
	 * @return array[] A column's key => its name, then 'text' or 'number'.
	 */
	private static function columns(): array {
		return array(
			'mentor'    => array( __( 'Mentor', 'wpcredits-program-manager' ), 'text' ),
			'state'     => array( __( 'State', 'wpcredits-program-manager' ), 'text' ),
			'now'       => array( __( 'In the program', 'wpcredits-program-manager' ), 'number' ),
			'to_date'   => array( __( 'To date', 'wpcredits-program-manager' ), 'number' ),
			'graduated' => array( __( 'Graduated', 'wpcredits-program-manager' ), 'number' ),
			'left'      => array( __( 'Left', 'wpcredits-program-manager' ), 'number' ),
			'schools'   => array( __( 'Schools', 'wpcredits-program-manager' ), 'number' ),
			'calls'     => array( __( 'Calls', 'wpcredits-program-manager' ), 'number' ),
			'sessions'  => array( __( 'Group sessions', 'wpcredits-program-manager' ), 'number' ),
			'notes'     => array( __( 'Notes', 'wpcredits-program-manager' ), 'number' ),
		);
	}

	/**
	 * A figure of a mentor's row: the report's own, else the Engagement tab's; null for a record with no account, or an
	 * account the tab has no row for.
	 *
	 * @param array  $row     A row of `clean()`.
	 * @param string $key     The column's key.
	 * @param array  $engaged `engagement()`.
	 * @return int|null
	 */
	private static function figure( array $row, string $key, array $engaged ): ?int {
		return $row[ $key ] ?? ( $row['user_id'] > 0 ? ( $engaged[ $row['user_id'] ][ $key ] ?? null ) : null );
	}

	/**
	 * A state in words.
	 *
	 * @param array $row A row of `clean()`.
	 * @return string
	 */
	private static function state_words( array $row ): string {
		return WPCPM_Mentor_Records::ACTIVE === $row['state'] ? __( 'Active', 'wpcredits-program-manager' ) : __( 'Inactive', 'wpcredits-program-manager' );
	}

	/**
	 * What the list is sorted by, its page and its rows a page, from the address. It opens as the report gives it: the
	 * most students in the program first.
	 *
	 * @param int $user_id The reader whose rows a page are read and kept; 0 for nobody (the file).
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( int $user_id ): array {
		return WPCPM_List_State::read( self::PREFIX, array_keys( self::columns() ), 'now', 'desc', null, $user_id );
	}

	/**
	 * The rows in the order asked; a blank comes last both ways, and rows the sort holds equal keep the report's order.
	 *
	 * @param array[] $rows    `matching()`.
	 * @param array   $state   `list_state()`.
	 * @param array   $engaged `engagement()`.
	 * @return array[]
	 */
	private static function ordered( array $rows, array $state, array $engaged ): array {
		if ( 'now' === $state['sort'] && 'desc' === $state['dir'] ) {
			return $rows;
		}

		$values = array();

		foreach ( array_keys( self::columns() ) as $key ) {
			$values[ $key ] = static function ( array $row ) use ( $key, $engaged ) {
				return self::figure( $row, $key, $engaged );
			};
		}

		$values['mentor'] = static function ( array $row ) {
			return self::fold( '' !== $row['name'] ? $row['name'] : $row['key'] );
		};
		$values['state']  = static function ( array $row ) {
			return self::fold( self::state_words( $row ) );
		};

		return WPCPM_List_State::order( $rows, $state, $values );
	}

	/*
	 * The CSV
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
		header( 'Content-Disposition: attachment; filename="mentor-impact-' . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; each cell is quoted in csv().
		echo $body;
		exit;
	}

	/**
	 * The file's cells: the table's headings, then a row for each mentor the address's choices leave, in its order. A
	 * figure is a number, and a blank one an empty cell.
	 *
	 * @return array[]
	 */
	public static function matrix(): array {
		$report  = WPCPM_Mentor_Impact::report();
		$rows    = self::clean( isset( $report['rows'] ) && is_array( $report['rows'] ) ? $report['rows'] : array() );
		$engaged = self::engagement();
		$out     = array( array_column( self::columns(), 0 ) );

		foreach ( self::ordered( self::matching( $rows, self::asked_show(), self::asked( self::ARG_FIND ) ), self::list_state( 0 ), $engaged ) as $row ) {
			$cells = array( '' !== $row['name'] ? $row['name'] : $row['key'], self::state_words( $row ) );

			foreach ( array_slice( array_keys( self::columns() ), 2 ) as $key ) {
				$cells[] = (string) self::figure( $row, $key, $engaged );
			}

			$out[] = $cells;
		}

		return $out;
	}

	/**
	 * The form that asks for the file, with what the list holds.
	 *
	 * @param string $show  The choice shown.
	 * @param string $find  The words asked for.
	 * @param array  $state `list_state()`.
	 * @param array  $page  `WPCPM_List_State::slice()`.
	 * @return string Escaped markup.
	 */
	private static function file_form( string $show, string $find, array $state, array $page ): string {
		$out = '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		foreach ( array(
			'action'               => self::ACTION_CSV,
			self::ARG_SHOW         => $show,
			self::ARG_FIND         => $find,
			self::PREFIX . '_sort' => $state['sort'],
			self::PREFIX . '_dir'  => $state['dir'],
		) as $name => $value ) {
			$out .= sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		return $out . WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button( (int) $page['total'], (int) $page['pages'] ) . '</form>';
	}

	/*
	 * The reader's choices
	 * --------------------------------------------------------------------
	 */

	/**
	 * The choice of the filter asked for, `all` when none or an unknown one is.
	 *
	 * @return string
	 */
	private static function asked_show(): string {
		$asked = self::asked( self::ARG_SHOW );

		return in_array( $asked, self::SHOW, true ) ? $asked : self::SHOW[0];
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
		return WPCPM_List_State::address( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), $args );
	}

	/**
	 * The list's address with the filter, the words, then the sort, the page and the rows.
	 *
	 * @param string $show      The choice shown.
	 * @param string $find      The words asked for.
	 * @param array  $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find, array $list_args = array() ): string {
		return self::url(
			array(
				self::ARG_SHOW => $show,
				self::ARG_FIND => $find,
			) + $list_args
		) . '#' . self::LIST_ID;
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title and how many mentors are active and how many students have a mentor
	 * now.
	 *
	 * @param int[]  $counts    The active mentors, then the students with a mentor now; none when the figures could not
	 *                          be counted, and the head then says no count.
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( array $counts, string $page_name ): void {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'Mentor impact', 'wpcredits-program-manager' ) );

		if ( 2 === count( $counts ) ) {
			printf(
				'<p class="wpcpm-head__lede">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: how many mentors are active, 2: how many students in the program have an active mentor. */
						_n( '%1$s active mentor; %2$s students with a mentor now.', '%1$s active mentors; %2$s students with a mentor now.', $counts[0], 'wpcredits-program-manager' ),
						number_format_i18n( $counts[0] ),
						number_format_i18n( $counts[1] )
					)
				)
			);
		}

		echo '</div></header>';
	}

	/**
	 * The totals, a figure a row, as the reader counted them.
	 *
	 * @param array $totals    The report's `totals`.
	 * @param array $mentoring The report's `mentoring`.
	 */
	private static function render_totals( array $totals, array $mentoring ): void {
		$median = isset( $totals['median'] ) && is_numeric( $totals['median'] ) ? (float) $totals['median'] : null;

		// One decimal only when the median is not whole; with no mentor holding a student there is none, said in a word.
		$median = null === $median ? __( 'None', 'wpcredits-program-manager' ) : number_format_i18n( $median, floor( $median ) === $median ? 0 : 1 );

		$figures = array(
			array( __( 'Active mentors', 'wpcredits-program-manager' ), self::whole( $totals, 'active' ) ),
			array( __( 'Active and not on the Mentors page', 'wpcredits-program-manager' ), self::whole( $totals, 'active_not_listed' ) ),
			array( __( 'Inactive mentors', 'wpcredits-program-manager' ), self::whole( $totals, 'inactive' ) ),
			array( __( 'With students now', 'wpcredits-program-manager' ), self::whole( $totals, 'with_students' ) ),
			array( __( 'Without a student in the program', 'wpcredits-program-manager' ), self::whole( $totals, 'without_students' ) ),
			array( __( 'With more than five students', 'wpcredits-program-manager' ), self::whole( $totals, 'over_five' ) ),
			array( __( 'The longest list', 'wpcredits-program-manager' ), self::whole( $totals, 'largest' ) ),
			array( __( 'Students per mentor (median)', 'wpcredits-program-manager' ), $median ),
			array( __( 'With a graduate', 'wpcredits-program-manager' ), self::whole( $totals, 'with_a_graduate' ) ),
			array( __( 'Students mentored to date', 'wpcredits-program-manager' ), self::whole( $mentoring, 'mentored' ) ),
			array( __( 'Students with a mentor now', 'wpcredits-program-manager' ), self::whole( $mentoring, 'now' ) ),
			array( __( 'Graduates who had a mentor', 'wpcredits-program-manager' ), self::whole( $mentoring, 'graduates' ) ),
			array( __( 'Students with no active mentor', 'wpcredits-program-manager' ), self::whole( $totals, 'no_active_mentor' ) ),
			array( __( 'of them, naming no mentor', 'wpcredits-program-manager' ), self::whole( $totals, 'naming_none' ) ),
			array( __( 'of them, naming an inactive mentor', 'wpcredits-program-manager' ), self::whole( $totals, 'naming_inactive' ) ),
			array( __( 'of them, naming a mentor with no record', 'wpcredits-program-manager' ), self::whole( $totals, 'naming_no_record' ) ),
			array( __( 'Not started yet', 'wpcredits-program-manager' ), self::whole( $totals, 'not_started' ) ),
			array( __( 'Students of no record', 'wpcredits-program-manager' ), self::whole( $totals, 'of_no_record' ) ),
		);

		$figure = array(
			'key'    => 'figure',
			'label'  => __( 'Figure', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$count  = array(
			'key'   => 'count',
			'label' => __( 'Count', 'wpcredits-program-manager' ),
			'kind'  => 'num',
			'joins' => true,
		);
		$out    = WPCPM_UI::table_open( array( $figure, $count ), array( 'caption' => __( 'Totals', 'wpcredits-program-manager' ) ) );

		foreach ( $figures as $one ) {
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $figure, esc_html( $one[0] ) );
			$out .= WPCPM_UI::cell( $count, esc_html( is_int( $one[1] ) ? number_format_i18n( $one[1] ) : $one[1] ) );
			$out .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The bar: the filter and the search, in one GET form that keeps the choice shown.
	 *
	 * @param string $show   The choice shown.
	 * @param string $find   The words asked for.
	 * @param array  $counts `counted()`.
	 * @param array  $state  `list_state()`.
	 */
	private static function render_bar( string $show, string $find, array $counts, array $state ): void {
		$items = array();

		foreach ( array(
			'all'      => __( 'All', 'wpcredits-program-manager' ),
			'with'     => __( 'With students', 'wpcredits-program-manager' ),
			'without'  => __( 'Without a student', 'wpcredits-program-manager' ),
			// Five is WPCPM_Mentor_Impact::MANY.
			'over'     => __( 'More than five students', 'wpcredits-program-manager' ),
			'graduate' => __( 'With a graduate', 'wpcredits-program-manager' ),
			'inactive' => __( 'Inactive', 'wpcredits-program-manager' ),
		) as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				'href'    => self::address( $key, $find, WPCPM_List_State::args( $state, array( 'page' => 1 ) ) ),
				'current' => $show === $key,
			);
		}

		$fields = self::fields( $find );

		// The list is far down its page: the form, like each of the list's addresses, comes back to it.
		echo '<form method="get" action="' . esc_url( '#' . self::LIST_ID ) . '" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-mentor-impact-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::columns(),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
				'wide'    => true,
			)
		);

		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		$clear = self::address( $show, '', WPCPM_List_State::args( $state, array( 'page' => 1 ) ) );

		echo WPCPM_UI::chosen( $fields, static fn(): string => $clear, $clear ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().
	}

	/**
	 * The fields that narrow the list: the search alone.
	 *
	 * @param string $find The words asked for.
	 * @return array[] As `WPCPM_UI::narrow()` takes them.
	 */
	private static function fields( string $find ): array {
		return array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-mentor-impact-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a mentor by name', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
			),
		);
	}

	/**
	 * The table, a mentor a row, each heading a link that sorts, and under it the paging line; or the one line that says
	 * none matches.
	 *
	 * @param array[]  $rows    The page's rows.
	 * @param array    $engaged `engagement()`.
	 * @param array    $state   `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 */
	private static function render_list( array $rows, array $engaged, array $state, array $page, callable $address ): void {
		if ( array() === $rows ) {
			echo WPCPM_UI::list_empty( __( 'No mentor matches.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$columns = array();

		foreach ( self::columns() as $key => $of ) {
			$columns[ $key ] = array(
				'key'   => $key,
				'label' => $of[0],
				'kind'  => 'number' === $of[1] ? 'num' : 'text',
				'sort'  => array(
					'href' => $address(
						WPCPM_List_State::args(
							$state,
							array(
								'sort' => $key,
								'dir'  => WPCPM_List_State::heading_dir( $state, $key ),
							)
						)
					),
					'now'  => $state['sort'] === $key ? $state['dir'] : '',
				),
			);
		}

		$columns['mentor']['header'] = 'row';
		$columns['state']['kind']    = 'short';
		$columns['state']['joins']   = true;

		$card = (string) WPCPM_Administrators_Dashboard::view_url( 'mentors' );
		$out  = WPCPM_UI::table_open(
			array_values( $columns ),
			array(
				'caption' => __( 'Mentors', 'wpcredits-program-manager' ),
				'wide'    => true,
			)
		);

		foreach ( $rows as $row ) {
			$name = '' !== $row['name'] ? $row['name'] : $row['key'];
			$link = '<a href="' . esc_url( add_query_arg( WPCPM_Administrators_Dashboard::ARG_MENTOR, $row['key'], $card ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>';
			$out .= WPCPM_UI::row_open() . WPCPM_UI::cell( $columns['mentor'], $link );
			$out .= WPCPM_UI::cell( $columns['state'], WPCPM_UI::tag( self::state_words( $row ), WPCPM_Mentor_Records::ACTIVE === $row['state'] ? 'green' : '' ) );

			foreach ( array_slice( $columns, 2 ) as $key => $column ) {
				$figure = self::figure( $row, $key, $engaged );
				$out   .= WPCPM_UI::cell( $column, null === $figure ? '' : esc_html( number_format_i18n( $figure ) ) );
			}

			$out .= WPCPM_UI::row_close();
		}

		$sizes = array();

		foreach ( WPCPM_List_State::SIZES as $size ) {
			$sizes[] = array(
				'size'    => $size,
				'href'    => $address( WPCPM_List_State::args( $state, array( 'size' => $size ) ) ),
				'current' => $size === (int) $state['size'],
			);
		}

		$to = static function ( int $number ) use ( $address, $state ): string {
			return $address( WPCPM_List_State::args( $state, array( 'page' => $number ) ) );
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

		echo $out . WPCPM_UI::table_close() . $paging; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The Engagement tab's figures by account: calls held, group sessions held and notes. Read once a drawing.
	 *
	 * @return array<int, array{calls: int, sessions: int, notes: int}>
	 */
	private static function engagement(): array {
		if ( ! class_exists( 'WPCPM_Mentor_Engagement' ) ) {
			return array();
		}

		$report = WPCPM_Mentor_Engagement::report();
		$by     = array();

		foreach ( ( is_array( $report ) && isset( $report['rows'] ) && is_array( $report['rows'] ) ? $report['rows'] : array() ) as $row ) {
			$id = is_array( $row ) ? self::whole( $row, 'id' ) : 0;

			if ( $id > 0 ) {
				$by[ $id ] = array(
					'calls'    => self::whole( $row, 'calls_held' ),
					'sessions' => self::whole( $row, 'sessions_held' ),
					'notes'    => self::whole( $row, 'notes' ),
				);
			}
		}

		return $by;
	}

	/**
	 * The contribution areas, each with the public mentors who name it, the ones the public page leaves out marked, so
	 * that a slip in a mentor's record can be seen. No table when the report holds no area.
	 *
	 * @param array $areas The report's `areas`, as they came.
	 */
	private static function render_areas( array $areas ): void {
		$area    = array(
			'key'    => 'area',
			'label'  => __( 'Area', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$mentors = array(
			'key'   => 'mentors',
			'label' => __( 'Mentors', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$public  = array(
			'key'   => 'public',
			'label' => __( 'On the public page', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$body    = '';

		foreach ( $areas as $one ) {
			$name = is_array( $one ) && isset( $one['name'] ) && is_string( $one['name'] ) ? trim( $one['name'] ) : '';

			if ( '' === $name ) {
				continue;
			}

			$body .= WPCPM_UI::row_open() . WPCPM_UI::cell( $area, WPCPM_UI::breakable( $name ) );
			$body .= WPCPM_UI::cell( $mentors, esc_html( number_format_i18n( self::whole( $one, 'mentors' ) ) ) );
			// Five is WPCPM_Mentor_Impact::SMALL_AREA.
			$body .= WPCPM_UI::cell( $public, isset( $one['public'] ) && true === $one['public'] ? esc_html__( 'Yes', 'wpcredits-program-manager' ) : esc_html__( 'No: fewer than five mentors', 'wpcredits-program-manager' ) );
			$body .= WPCPM_UI::row_close();
		}

		if ( '' === $body ) {
			return;
		}

		echo WPCPM_UI::table_open( array( $area, $mentors, $public ), array( 'caption' => __( 'Contribution areas', 'wpcredits-program-manager' ) ) ) . $body . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}
}
