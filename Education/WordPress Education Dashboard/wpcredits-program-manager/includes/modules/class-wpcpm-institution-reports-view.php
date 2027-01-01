<?php
/**
 * The Semester reports view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators see every school's semester report, at `?wpcpm_view=institution-reports`: what the wp-admin
 * Institutions screen's Semester reports tab held.
 *
 * **The list** shows one of three sets, each with its count: the drafts to review (the one it opens with, the one that has
 * waited longest first), the semesters due for drafting, and the approved reports. Under the filter, Find, the
 * Administrator, the country and the semester; then one table a page at a time, and the whole list as a CSV file. The
 * counts are the whole program's, whatever is chosen, and hold no test school; a list shows one, marked, and says it apart.
 *
 * A report is read, edited, approved and reopened on the school's own page of the Institution Dashboard and nowhere else,
 * so a row leads there. **Draft now** is the report screen's own form and handler: a draft that is made opens there, and a
 * refusal comes back here (`WPCPM_Return::view_field()`). **Draft another semester**, under the list of what is due, asks
 * the same handler for any school and semester.
 *
 * **The log**, folded under the list: what happened to a report, when and by whom, as long as the site keeps it.
 *
 * Everything is read once a request: the schools as Partnerships reads them, the reports together
 * (`WPCPM_Semester_Report::all_rows()`). The view changes no record. It is there only once the site keeps the record of
 * institutions.
 */
final class WPCPM_Institution_Reports_View {

	/** The view's name in the dashboard's address. */
	const VIEW = 'institution-reports';

	/** The set shown, one of `SHOW`. */
	const ARG_SHOW = 'wpcpm_reports_show';

	/** Find: words a school's name holds. */
	const ARG_FIND = 'wpcpm_reports_find';

	/** Narrow to an Administrator's schools, by their user ID; `none` for the ones assigned to nobody. */
	const ARG_ADMIN = 'wpcpm_reports_admin';

	/** Narrow to a country, by its name; `none` for the schools with none recorded. */
	const ARG_COUNTRY = 'wpcpm_reports_country';

	/** Narrow to a semester, by its key. */
	const ARG_SEMESTER = 'wpcpm_reports_semester';

	/** The list's prefix in the address: its sort, its direction, its page and its rows a page (`WPCPM_List_State`). */
	const PREFIX = 'wpcpm_reports';

	/** The log's prefix in the address, the same way. */
	const LOG_PREFIX = 'wpcpm_report_log';

	/** The action that sends the list as a CSV file, and the action of its nonce. */
	const ACTION_CSV = 'wpcpm_reports_csv';

	/** The log's fold. */
	const LOG = 'wpcpm-reports-log';

	/** What a field is asked with for the schools that have no value. */
	const NONE = 'none';

	/** Drafts, which wait for an Administrator's review. */
	const REVIEW = 'review';

	/** Semesters that are over and have no report yet, by the nightly job's own rule. */
	const DUE = 'due';

	/** Approved: the school can read them. */
	const APPROVED = 'approved';

	/** The sets, in the filter's order; the first is the one the view opens with. */
	const SHOW = array( self::REVIEW, self::DUE, self::APPROVED );

	/**
	 * Every report and every semester due, read once for the request.
	 *
	 * @var array<string, array[]>|null
	 */
	private static $rows = null;

	/**
	 * Hook the CSV's handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_CSV, array( __CLASS__, 'handle_csv' ) );
	}

	/**
	 * Forget what was read, so the next drawing reads the site again.
	 */
	public static function forget(): void {
		self::$rows = null;
	}

	/**
	 * Whether the view is the page's: only once the site keeps the record of institutions.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return WPCPM_Institution_Talks_View::shown();
	}

	/**
	 * Draw the view.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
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

		$show   = self::show();
		$find   = self::asked( self::ARG_FIND );
		$narrow = self::narrowed();
		$state  = self::list_state( $show, get_current_user_id() );
		$rows   = self::ordered( self::picked( $show, $find, $narrow ), $state );
		$page   = WPCPM_List_State::slice( $rows, $state );

		$to      = static function ( string $words, array $by, array $list_args ) use ( $show ): string {
			return self::address( $show, $words, $by, $list_args );
		};
		$link    = static function ( array $list_args ) use ( $to, $find, $narrow ): string {
			return $to( $find, $narrow, $list_args );
		};
		$first   = WPCPM_List_State::args( $state, array( 'page' => 1 ) );
		$without = static function ( string $key ) use ( $to, $find, $narrow, $first ): string {
			return 'find' === $key ? $to( '', $narrow, $first ) : $to( $find, array_merge( $narrow, array( $key => '' ) ), $first );
		};
		$fields  = self::fields( $show, $find, $narrow );
		$whole   = '' === $find . implode( '', $narrow );

		self::render_head( (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		self::render_bar( $show, $find, $narrow, $fields, $state );
		echo WPCPM_UI::chosen( $fields, $without, $to( '', array_fill_keys( array_keys( $narrow ), '' ), $first ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::chosen().

		if ( array() === $rows ) {
			echo WPCPM_UI::none_found( $whole ? self::nothing( $show ) : __( 'No report matches.', 'wpcredits-program-manager' ), $fields, self::tabs()[ $show ], self::elsewhere( $show, $find, $narrow ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().
		} else {
			echo WPCPM_UI::list_head( self::count_words( $show, $rows ), self::file_form( $show, $find, $narrow, $state, $page ), self::purpose( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part and in file_form().
			self::render_list( $page['rows'], $show, $state, $page, $link );
		}

		if ( self::DUE === $show ) {
			self::render_another();
		}

		self::render_log( $link, $state );
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every report, by the set it is in, and every semester due, read once for the request. Anything that is not approved
	 * is a draft, as the report's own screen reads it.
	 *
	 * @return array<string, array[]> Each row: `key` (the school's record ID, or ''), `one` (the school as Partnerships
	 *                                holds it, or null when it is in the site's list no more), `cohort`, `state`,
	 *                                `drafted`, `edited` and `approved` (Unix times, 0 for none), `origin`, `by` (the
	 *                                account that approved it), `in_progress` and `ended` (the semester's last day).
	 */
	private static function read(): array {
		if ( null !== self::$rows ) {
			return self::$rows;
		}

		self::$rows = array_fill_keys( self::SHOW, array() );
		$schools    = WPCPM_Institution_Talks_View::facts();
		$row        = static function ( array $more ) use ( $schools ): array {
			return $more + array(
				'one'      => $schools[ $more['key'] ] ?? null,
				'state'    => 'none',
				'origin'   => '',
				'drafted'  => 0,
				'edited'   => 0,
				'approved' => 0,
				'by'       => 0,
				'ended'    => WPCPM_Cohort::range( $more['cohort'] )['to'],
			);
		};

		foreach ( WPCPM_Semester_Report::all_rows() as $report ) {
			$set = WPCPM_Semester_Report::STATE_APPROVED === $report['state'] ? self::APPROVED : self::REVIEW;

			self::$rows[ $set ][] = $row(
				array(
					'key'         => (string) $report['institution'],
					'cohort'      => (string) $report['cohort'],
					'state'       => (string) $report['state'],
					'origin'      => (string) $report['origin'],
					'drafted'     => (int) $report['generated'],
					'edited'      => (int) $report['edited'],
					'approved'    => (int) $report['approved_at'],
					'by'          => (int) $report['approved_by'],
					'in_progress' => (int) $report['in_progress'],
				)
			);
		}

		foreach ( WPCPM_Semester_Report::due( wp_date( 'Y-m-d' ) ) as $pair ) {
			self::$rows[ self::DUE ][] = $row(
				array(
					'key'         => (string) $pair['institution'],
					'cohort'      => (string) $pair['cohort'],
					'in_progress' => (int) $pair['in_progress'],
				)
			);
		}

		return self::$rows;
	}

	/**
	 * Whether a row is a test school's, which the lists show and no figure holds.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function is_test( array $row ): bool {
		return WPCPM_Institution_Talks_View::is_test( array( 'key' => $row['key'] ) );
	}

	/**
	 * How many each set holds: none of a test school, whatever the reader chose.
	 *
	 * @return array<string, int>
	 */
	private static function counts(): array {
		return array_map(
			static function ( array $rows ): int {
				return count( $rows ) - count( array_filter( $rows, array( __CLASS__, 'is_test' ) ) );
			},
			self::read()
		);
	}

	/**
	 * The rows of a set that the choices leave, by the school's name. Find, the Administrator and the country narrow the
	 * schools as they do in Partnerships (`WPCPM_Institution_Talks_View::rows()`), so one choice holds the same schools in
	 * both. A report whose school is in the site's list no more has no name, no Administrator and no country to match.
	 *
	 * @param string   $show   One of `SHOW`.
	 * @param string   $find   Words to find, or ''.
	 * @param string[] $narrow `admin`, `country` and `semester`, each '' for none.
	 * @return array[] Rows of `read()`.
	 */
	private static function picked( string $show, string $find, array $narrow ): array {
		$held = self::read()[ $show ];
		$kept = WPCPM_Institution_Talks_View::rows(
			array_column( array_filter( $held, array( __CLASS__, 'is_known' ) ), 'one', 'key' ),
			WPCPM_Institution_Talks_View::ALL,
			0,
			$find,
			array(
				'admin'   => $narrow['admin'],
				'country' => $narrow['country'],
			)
		);
		$kept = array_fill_keys( array_map( 'strval', array_column( $kept, 'key' ) ), true );
		$lost = '' === $find && in_array( $narrow['admin'], array( '', self::NONE ), true ) && in_array( $narrow['country'], array( '', self::NONE ), true );
		$out  = array_values(
			array_filter(
				$held,
				static function ( array $row ) use ( $kept, $lost, $narrow ): bool {
					return ( self::is_known( $row ) ? isset( $kept[ $row['key'] ] ) : $lost ) && ( '' === $narrow['semester'] || $narrow['semester'] === $row['cohort'] );
				}
			)
		);

		usort(
			$out,
			static function ( array $a, array $b ): int {
				$by = strcmp( self::fold( self::name_of( $a ) ), self::fold( self::name_of( $b ) ) );

				return 0 !== $by ? $by : strcmp( $a['key'] . ' ' . $a['cohort'], $b['key'] . ' ' . $b['cohort'] );
			}
		);

		return $out;
	}

	/**
	 * Whether a row's school is in the site's list of institutions.
	 *
	 * @param array $row A row of `read()`.
	 * @return bool
	 */
	private static function is_known( array $row ): bool {
		return is_array( $row['one'] );
	}

	/**
	 * The rows in the order asked. They come by the school's name, and rows the sort holds equal stay so, both ways; a
	 * value not recorded comes last, both ways.
	 *
	 * @param array[] $rows  `picked()`.
	 * @param array   $state `list_state()`.
	 * @return array[]
	 */
	private static function ordered( array $rows, array $state ): array {
		$time = static function ( string $field ): callable {
			return static function ( array $row ) use ( $field ) {
				return $row[ $field ] > 0 ? $row[ $field ] : null;
			};
		};

		return WPCPM_List_State::order(
			$rows,
			$state,
			array(
				'school'   => static function ( array $row ) {
					return self::is_known( $row ) ? self::fold( self::name_of( $row ) ) : null;
				},
				'semester' => static function ( array $row ) {
					return '' === $row['cohort'] ? null : $row['cohort'];
				},
				'progress' => static function ( array $row ) {
					return (int) $row['in_progress'];
				},
				'drafted'  => $time( 'drafted' ),
				'edited'   => $time( 'edited' ),
				'approved' => $time( 'approved' ),
			)
		);
	}

	/**
	 * A school's name; its record ID when it has none, and words for one that is in the site's list no more.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function name_of( array $row ): string {
		if ( ! self::is_known( $row ) ) {
			return __( 'Not in the site\'s list of institutions', 'wpcredits-program-manager' );
		}

		$name = trim( (string) $row['one']['name'] );

		return '' !== $name ? $name : $row['key'];
	}

	/**
	 * A school's name as a cell prints it: a link to all its reports, and the mark of a test school.
	 *
	 * @param array $row A row of `read()`, or one with its `key` and `one`.
	 * @return string Escaped markup.
	 */
	private static function school_cell( array $row ): string {
		$name = WPCPM_UI::breakable( self::name_of( $row ) );
		$href = self::is_known( $row ) ? (string) WPCPM_Institutions_Dashboard::card_url( 'report', $row['key'] ) : '';
		$mark = self::is_known( $row ) ? WPCPM_Test_Institutions::mark( trim( (string) $row['one']['name'] ), WPCPM_Test_Institutions::MARK_DASHBOARD ) : '';

		return ( '' !== $href ? '<a href="' . esc_url( $href ) . '">' . $name . '</a>' : $name ) . $mark;
	}

	/**
	 * A semester in words.
	 *
	 * @param string $cohort Its key.
	 * @return string '' for none recorded.
	 */
	private static function semester( string $cohort ): string {
		return '' === $cohort ? '' : (string) WPCPM_Cohort::label( $cohort );
	}

	/**
	 * Who looks after a school, by name; '' for nobody.
	 *
	 * @param array $row A row of `read()`.
	 * @return string
	 */
	private static function administrator( array $row ): string {
		return self::is_known( $row ) ? (string) WPCPM_Institution_Assignment::label( WPCPM_Institution_Talks_View::assignee_of( $row['one'] ) ) : '';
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

	/*
	 * The reader's choices
	 * --------------------------------------------------------------------
	 */

	/**
	 * The set asked for; the first when none or an unknown one is.
	 *
	 * @return string
	 */
	private static function show(): string {
		$asked = self::asked( self::ARG_SHOW );

		return in_array( $asked, self::SHOW, true ) ? $asked : self::REVIEW;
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
	 * @return string[] `admin`, `country` and `semester`, each '' for none asked.
	 */
	private static function narrowed(): array {
		return array(
			'admin'    => self::asked( self::ARG_ADMIN ),
			'country'  => self::asked( self::ARG_COUNTRY ),
			'semester' => self::asked( self::ARG_SEMESTER ),
		);
	}

	/**
	 * What a set sorts by, each with its heading and what it holds.
	 *
	 * @param string $show The set.
	 * @return array[] A sort's key => the column's name, then 'text', 'date' or 'number'.
	 */
	private static function sorts( string $show ): array {
		$out = array(
			'school'   => array( __( 'School', 'wpcredits-program-manager' ), 'text' ),
			'semester' => array( __( 'Semester', 'wpcredits-program-manager' ), 'date' ),
		);

		if ( self::DUE === $show ) {
			return $out + array( 'progress' => array( __( 'Students in progress', 'wpcredits-program-manager' ), 'number' ) );
		}

		$out += self::REVIEW === $show
			? array( 'drafted' => array( __( 'Drafted', 'wpcredits-program-manager' ), 'date' ) )
			: array( 'approved' => array( __( 'Approved', 'wpcredits-program-manager' ), 'date' ) );

		return $out + array( 'edited' => array( __( 'Last edited', 'wpcredits-program-manager' ), 'date' ) );
	}

	/**
	 * What the list is sorted by, its page and its rows a page, from the address. The drafts open with the one that has
	 * waited longest, what is due with the oldest semester, and the approved reports with the newest.
	 *
	 * @param string $show    The set shown.
	 * @param int    $user_id The reader whose rows a page are read and kept; 0 for nobody (the file).
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function list_state( string $show, int $user_id ): array {
		$opens = array(
			self::REVIEW   => array( 'drafted', 'asc' ),
			self::DUE      => array( 'semester', 'asc' ),
			self::APPROVED => array( 'approved', 'desc' ),
		)[ $show ];

		return WPCPM_List_State::read( self::PREFIX, array_keys( self::sorts( $show ) ), $opens[0], $opens[1], null, $user_id );
	}

	/**
	 * The address of the list with a reader's choices, in one order everywhere: the set (left out when it is the first),
	 * the search, the narrowing, then the sort, the page and the rows.
	 *
	 * @param string   $show      The set shown.
	 * @param string   $find      Words to find.
	 * @param string[] $narrow    `narrowed()`.
	 * @param array    $list_args `WPCPM_List_State::args()`.
	 * @return string Not escaped.
	 */
	private static function address( string $show, string $find, array $narrow, array $list_args = array() ): string {
		return WPCPM_List_State::address(
			(string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ),
			array(
				self::ARG_SHOW     => self::REVIEW === $show ? '' : $show,
				self::ARG_FIND     => $find,
				self::ARG_ADMIN    => $narrow['admin'],
				self::ARG_COUNTRY  => $narrow['country'],
				self::ARG_SEMESTER => $narrow['semester'],
			) + $list_args
		);
	}

	/*
	 * The file
	 * --------------------------------------------------------------------
	 */

	/**
	 * Send the list as a CSV file: the rows the address's choices leave, in its order, every page.
	 *
	 * In this order, before anything is read: the nonce, the capability, then the mode.
	 */
	public static function handle_csv(): void {
		check_admin_referer( self::ACTION_CSV );

		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! self::shown() ) {
			wp_die( esc_html__( 'Semester reports are listed here only once the site keeps the record of institutions.', 'wpcredits-program-manager' ), 403 );
		}

		$show = self::show();
		$body = WPCPM_Institution_Export::csv( self::matrix( self::ordered( self::picked( $show, self::asked( self::ARG_FIND ), self::narrowed() ), self::list_state( $show, 0 ) ) ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="semester-reports-' . wp_date( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $body ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV itself, sent as the body of an attachment under its own Content-Type; escaping it as HTML would corrupt every cell holding an ampersand or a quotation mark.
		echo $body;
		exit;
	}

	/**
	 * The file's cells: the headings, then a row for each report or semester. No word of a report and no student: the nine
	 * columns below and nothing else. What is not recorded is an empty cell; a test school says it is one.
	 *
	 * @param array[] $rows Rows of `read()`, in the order to write them.
	 * @return array[] Rows of cells.
	 */
	private static function matrix( array $rows ): array {
		$out = array(
			array(
				__( 'School', 'wpcredits-program-manager' ),
				__( 'Country', 'wpcredits-program-manager' ),
				__( 'Administrator', 'wpcredits-program-manager' ),
				__( 'Semester', 'wpcredits-program-manager' ),
				__( 'Report', 'wpcredits-program-manager' ),
				__( 'Drafted', 'wpcredits-program-manager' ),
				__( 'Last edited', 'wpcredits-program-manager' ),
				__( 'Approved', 'wpcredits-program-manager' ),
				__( 'Students in progress', 'wpcredits-program-manager' ),
			),
		);
		$day = static function ( int $time ): string {
			return $time > 0 ? (string) wp_date( 'Y-m-d', $time ) : '';
		};

		foreach ( $rows as $row ) {
			$name  = self::name_of( $row );
			$out[] = array(
				self::is_test( $row ) ? WPCPM_Test_Institutions::labeled( $name ) : $name,
				self::is_known( $row ) ? trim( (string) $row['one']['country_name'] ) : '',
				self::administrator( $row ),
				self::semester( $row['cohort'] ),
				WPCPM_Semester_Report::state_label( $row['state'] ),
				$day( $row['drafted'] ),
				$day( $row['edited'] ),
				$day( $row['approved'] ),
				(string) $row['in_progress'],
			);
		}

		return $out;
	}

	/**
	 * The form that asks for the list as a CSV file: one GET form to admin-post.php with the list's choices, and neither
	 * the page nor the rows, for the file holds every page.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @param array    $state  `list_state()`.
	 * @param array    $page   `WPCPM_List_State::slice()`.
	 * @return string Escaped markup.
	 */
	private static function file_form( string $show, string $find, array $narrow, array $state, array $page ): string {
		$out = '<form method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		foreach ( array(
			'action'               => self::ACTION_CSV,
			self::ARG_SHOW         => $show,
			self::ARG_FIND         => $find,
			self::ARG_ADMIN        => $narrow['admin'],
			self::ARG_COUNTRY      => $narrow['country'],
			self::ARG_SEMESTER     => $narrow['semester'],
			self::PREFIX . '_sort' => $state['sort'],
			self::PREFIX . '_dir'  => $state['dir'],
		) as $name => $value ) {
			$out .= '' === (string) $value ? '' : sprintf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $name ), esc_attr( $value ) );
		}

		return $out . WPCPM_UI::nonce( self::ACTION_CSV, '_wpnonce', false ) . WPCPM_UI::file_button( (int) $page['total'], (int) $page['pages'] ) . '</form>';
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title, and what waits: how many drafts to review, how many semesters due.
	 *
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( string $page_name ): void {
		$counts = self::counts();
		$waits  = number_format_i18n( $counts[ self::REVIEW ] );
		$ended  = number_format_i18n( $counts[ self::DUE ] );
		$drafts = __( 'No draft waits for review.', 'wpcredits-program-manager' );
		$due    = __( 'No semester is due for drafting.', 'wpcredits-program-manager' );

		if ( $counts[ self::REVIEW ] > 0 ) {
			/* translators: %s: how many draft reports wait for an Administrator's review. */
			$drafts = sprintf( _n( '%s draft waits for review.', '%s drafts wait for review.', $counts[ self::REVIEW ], 'wpcredits-program-manager' ), $waits );
		}

		if ( $counts[ self::DUE ] > 0 ) {
			/* translators: %s: how many semesters of schools are over and have no report yet. */
			$due = sprintf( _n( '%s semester is due for drafting.', '%s semesters are due for drafting.', $counts[ self::DUE ], 'wpcredits-program-manager' ), $ended );
		}

		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%1$s</p><p class="wpcpm-head__lede">%2$s %3$s</p>', esc_html__( 'Semester reports', 'wpcredits-program-manager' ), esc_html( $drafts . ' ' . $due ), WPCPM_Settings_View::link( 'agreements-reports', __( 'Change when reports are drafted', 'wpcredits-program-manager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in link().
		echo '</div></header>';
	}

	/**
	 * How many rows a list holds, in words: a test school's are said apart, since no figure of the program holds them.
	 *
	 * @param string  $show The set.
	 * @param array[] $rows Its rows.
	 * @return string As "3 drafts", or "3 drafts and 1 of a test school".
	 */
	private static function count_words( string $show, array $rows ): string {
		$tests  = count( array_filter( $rows, array( __CLASS__, 'is_test' ) ) );
		$real   = count( $rows ) - $tests;
		$number = number_format_i18n( $real );

		if ( self::REVIEW === $show ) {
			/* translators: %s: how many draft reports. */
			$words = sprintf( _n( '%s draft', '%s drafts', $real, 'wpcredits-program-manager' ), $number );
		} elseif ( self::DUE === $show ) {
			/* translators: %s: how many semesters. */
			$words = sprintf( _n( '%s semester', '%s semesters', $real, 'wpcredits-program-manager' ), $number );
		} else {
			/* translators: %s: how many reports. */
			$words = sprintf( _n( '%s report', '%s reports', $real, 'wpcredits-program-manager' ), $number );
		}

		if ( $tests < 1 ) {
			return $words;
		}

		/* translators: 1: how many, as "3 drafts", 2: how many more are a test school's, which no figure of the program counts. */
		return sprintf( _n( '%1$s and %2$s of a test school', '%1$s and %2$s of test schools', $tests, 'wpcredits-program-manager' ), $words, number_format_i18n( $tests ) );
	}

	/**
	 * What a set is for, in one line beside its count.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function purpose( string $show ): string {
		if ( self::REVIEW === $show ) {
			return __( 'A school sees its report only after an Administrator approves it.', 'wpcredits-program-manager' );
		}

		if ( self::APPROVED === $show ) {
			return __( 'The school can read and download these.', 'wpcredits-program-manager' );
		}

		if ( ! WPCPM_Settings::get_value( 'report_autodraft', true ) ) {
			return __( 'Drafting every night is switched off, so each one is drafted here.', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: %s: how many reports the site drafts in one night. */
			__( 'The site drafts up to %s of these every night. Draft one now if you need it today.', 'wpcredits-program-manager' ),
			number_format_i18n( WPCPM_Semester_Report_Screen::AUTODRAFT_PER_RUN )
		);
	}

	/**
	 * Where a search that finds nothing here finds something. There is no set of every report, so it is the first other
	 * set that holds one.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @return array `WPCPM_UI::wider()`; empty when no set holds any.
	 */
	private static function elsewhere( string $show, string $find, array $narrow ): array {
		foreach ( array_diff_key( self::tabs(), array( $show => '' ) ) as $set => $name ) {
			$count = count( self::picked( $set, $find, $narrow ) );

			if ( $count > 0 ) {
				return WPCPM_UI::wider( $count, $name, self::address( $set, $find, $narrow ) );
			}
		}

		return array();
	}

	/**
	 * What a set with nothing in it says.
	 *
	 * @param string $show The set.
	 * @return string
	 */
	private static function nothing( string $show ): string {
		if ( self::REVIEW === $show ) {
			return __( 'No draft is waiting for review.', 'wpcredits-program-manager' );
		}

		return self::DUE === $show
			? __( 'Nothing is waiting: every finished semester has a report, or is not finished yet.', 'wpcredits-program-manager' )
			: __( 'No report is approved yet.', 'wpcredits-program-manager' );
	}

	/**
	 * The filter's tabs, in their order, each with its name.
	 *
	 * @return string[]
	 */
	private static function tabs(): array {
		return array(
			self::REVIEW   => __( 'To review', 'wpcredits-program-manager' ),
			self::DUE      => __( 'Due for drafting', 'wpcredits-program-manager' ),
			self::APPROVED => __( 'Approved', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The filter and, under it, the fields that narrow, in one GET form with one button.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @param array[]  $fields `fields()`.
	 * @param array    $state  `list_state()`.
	 */
	private static function render_bar( string $show, string $find, array $narrow, array $fields, array $state ): void {
		$counts = self::counts();
		$items  = array();

		foreach ( self::tabs() as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				// Another set starts at its first page, sorted as it opens: the sets do not have the same columns.
				'href'    => self::address( $key, $find, $narrow ),
				'current' => $show === $key,
			);
		}

		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::hidden_fields().
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">' . WPCPM_UI::filter( array( 'items' => $items ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().

		$sort_by = WPCPM_UI::sort_by(
			array(
				'id'      => 'wpcpm-reports-sort',
				'name'    => self::PREFIX . '_sort',
				'options' => self::sorts( $show ),
				'value'   => $state['sort'],
				'dir'     => $state['dir'],
			)
		);

		echo WPCPM_UI::narrow( $fields, $sort_by ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The list's fields, each once: the search, an Administrator, a country and a semester. The countries and the
	 * semesters are the ones the set's rows hold.
	 *
	 * @param string   $show   The set shown.
	 * @param string   $find   Words to find.
	 * @param string[] $narrow `narrowed()`.
	 * @return array[] As `WPCPM_UI::field()` takes them, each with its `key`.
	 */
	private static function fields( string $show, string $find, array $narrow ): array {
		$all       = array( '' => __( 'All', 'wpcredits-program-manager' ) );
		$lands     = array();
		$semesters = array();

		foreach ( self::read()[ $show ] as $row ) {
			$land = self::is_known( $row ) ? trim( (string) $row['one']['country_name'] ) : '';

			if ( '' !== $land ) {
				$lands[ $land ] = $land;
			}

			if ( '' !== $row['cohort'] ) {
				$semesters[ $row['cohort'] ] = self::semester( $row['cohort'] );
			}
		}

		uasort(
			$lands,
			static function ( string $a, string $b ): int {
				$by = strcmp( self::fold( $a ), self::fold( $b ) );

				return 0 !== $by ? $by : strcmp( $a, $b );
			}
		);
		krsort( $semesters, SORT_STRING );

		return array(
			array(
				'key'   => 'find',
				'id'    => 'wpcpm-reports-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a school', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $find,
			),
			array(
				'key'     => 'admin',
				'id'      => 'wpcpm-reports-admin',
				'name'    => self::ARG_ADMIN,
				'label'   => __( 'Administrator', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => WPCPM_Institution_Talks_View::administrators( $all[''], get_current_user_id() ),
				'value'   => $narrow['admin'],
			),
			array(
				'key'     => 'country',
				'id'      => 'wpcpm-reports-country',
				'name'    => self::ARG_COUNTRY,
				'label'   => __( 'Country', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'options' => $all + $lands + array( self::NONE => __( 'Not recorded', 'wpcredits-program-manager' ) ),
				'value'   => $narrow['country'],
			),
			array(
				'key'     => 'semester',
				'id'      => 'wpcpm-reports-semester',
				'name'    => self::ARG_SEMESTER,
				'label'   => __( 'Semester', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $all + $semesters,
				'value'   => $narrow['semester'],
			),
		);
	}

	/**
	 * The columns of a set's table.
	 *
	 * @param string $show The set.
	 * @return array[] As `WPCPM_List_State::columns()` takes them, by key.
	 */
	private static function columns( string $show ): array {
		$column = static function ( string $key, string $label, string $kind = 'text', bool $sorts = true ): array {
			return array(
				'key'   => $key,
				'label' => $label,
				'kind'  => $kind,
				'sorts' => $sorts ? $key : '',
			);
		};
		$out    = array(
			'school'   => array( 'header' => 'row' ) + $column( 'school', __( 'School', 'wpcredits-program-manager' ) ),
			'semester' => $column( 'semester', __( 'Semester', 'wpcredits-program-manager' ) ),
			'admin'    => $column( 'admin', __( 'Administrator', 'wpcredits-program-manager' ), 'text', false ),
		);

		if ( self::DUE === $show ) {
			$out['ended']    = $column( 'ended', __( 'Ended on', 'wpcredits-program-manager' ), 'date', false );
			$out['progress'] = $column( 'progress', __( 'Students in progress', 'wpcredits-program-manager' ), 'num' );
		} else {
			$key           = self::REVIEW === $show ? 'drafted' : 'approved';
			$out[ $key ]   = $column( $key, self::REVIEW === $show ? __( 'Drafted', 'wpcredits-program-manager' ) : __( 'Approved', 'wpcredits-program-manager' ), 'date' );
			$out['edited'] = $column( 'edited', __( 'Last edited', 'wpcredits-program-manager' ), 'date' );
		}

		$out['action'] = $column( 'action', '', 'action', false );

		return $out;
	}

	/**
	 * The table, a report or a semester a row, and under it the paging line.
	 *
	 * @param array[]  $rows    The page's rows.
	 * @param string   $show    The set shown.
	 * @param array    $state   `list_state()`.
	 * @param array    $page    `WPCPM_List_State::slice()`.
	 * @param callable $address The list's address for some `WPCPM_List_State::args()`, not escaped.
	 */
	private static function render_list( array $rows, string $show, array $state, array $page, callable $address ): void {
		$columns = WPCPM_List_State::columns( self::columns( $show ), $state, $address );
		$table   = self::table( $columns, array_map( array( __CLASS__, 'cells' ), $rows ), __( 'Semester reports', 'wpcredits-program-manager' ) );

		echo $table . WPCPM_List_State::paging( __( 'Semester reports, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in cells().
	}

	/**
	 * A table of the parts.
	 *
	 * @param array[] $columns Its columns, by key.
	 * @param array[] $rows    Each: a column's key => escaped markup, null for a value not recorded.
	 * @param string  $caption The table's name for a screen reader.
	 * @return string Escaped markup.
	 */
	private static function table( array $columns, array $rows, string $caption ): string {
		$out = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => $caption ) );

		foreach ( $rows as $cells ) {
			$out .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$out .= null === $cells[ $key ] ? WPCPM_UI::cell( $column, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' ) : WPCPM_UI::cell( $column, $cells[ $key ] );
			}

			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * One row's cells.
	 *
	 * @param array $row A row of `read()`.
	 * @return array<string, string|null> A column's key => escaped markup, null for a value not recorded.
	 */
	private static function cells( array $row ): array {
		$admin    = self::administrator( $row );
		$semester = self::semester( $row['cohort'] );
		$day      = static function ( $time, string $sub = '' ): ?string {
			$words = WPCPM_Dates::day( $time );

			return '' !== $words ? WPCPM_UI::whole( $words ) . ( '' !== $sub ? WPCPM_UI::cell_sub( $sub ) : '' ) : null;
		};
		$origin   = WPCPM_Semester_Report::ORIGIN_AUTO === $row['origin'] ? __( 'by the site', 'wpcredits-program-manager' ) : __( 'by an Administrator', 'wpcredits-program-manager' );
		/* translators: %s: the name of the Administrator who approved a report. */
		$by = $row['by'] > 0 ? sprintf( __( 'by %s', 'wpcredits-program-manager' ), self::account( $row['by'] ) ) : '';

		return array(
			'school'   => self::school_cell( $row ),
			'semester' => '' !== $semester ? WPCPM_UI::whole( $semester ) : null,
			'admin'    => WPCPM_UI::breakable( '' !== $admin ? $admin : __( 'Not assigned', 'wpcredits-program-manager' ) ),
			'ended'    => $day( $row['ended'] ),
			'progress' => esc_html( number_format_i18n( $row['in_progress'] ) ),
			'drafted'  => $day( $row['drafted'], $origin ),
			'approved' => $day( $row['approved'], $by ),
			'edited'   => $day( $row['edited'] ),
			'action'   => self::action( $row, $semester ),
		);
	}

	/**
	 * An account's name.
	 *
	 * @param int $id The account.
	 * @return string
	 */
	private static function account( int $id ): string {
		$user = get_user_by( 'id', $id );

		return $user instanceof WP_User ? (string) $user->display_name : __( 'A former Administrator', 'wpcredits-program-manager' );
	}

	/**
	 * What to do about a row: read the draft, open the approved report, draft the semester.
	 *
	 * @param array  $row      A row of `read()`.
	 * @param string $semester Its semester in words.
	 * @return string Escaped markup; '' for nothing.
	 */
	private static function action( array $row, string $semester ): string {
		if ( 'none' === $row['state'] ) {
			ob_start();
			WPCPM_Semester_Report_Screen::render_draft_form( $row['key'], $row['cohort'], '', WPCPM_Return::DASHBOARD, array( __CLASS__, 'render_way_back' ) );

			return (string) ob_get_clean();
		}

		$href = '' !== $row['cohort'] ? (string) WPCPM_Institutions_Dashboard::card_url( 'report', $row['key'], '', array( WPCPM_Semester_Report_Screen::ARG => $row['cohort'] ) ) : '';

		if ( '' === $href ) {
			return '';
		}

		return WPCPM_UI::button(
			array(
				'label'   => WPCPM_Semester_Report::STATE_APPROVED === $row['state'] ? __( 'Open', 'wpcredits-program-manager' ) : __( 'Review', 'wpcredits-program-manager' ),
				'kind'    => 'quiet',
				'href'    => $href,
				'context' => self::name_of( $row ) . ', ' . $semester,
				'side'    => 'front',
			)
		);
	}

	/**
	 * Print the fields that bring a refused draft back to the list of what is due, as it was narrowed and sorted.
	 */
	public static function render_way_back(): void {
		$narrow = self::narrowed();
		$chosen = array(
			self::ARG_FIND     => self::asked( self::ARG_FIND ),
			self::ARG_ADMIN    => $narrow['admin'],
			self::ARG_COUNTRY  => $narrow['country'],
			self::ARG_SEMESTER => $narrow['semester'],
		) + WPCPM_List_State::args( self::list_state( self::DUE, get_current_user_id() ) );

		WPCPM_Return::view_field( self::VIEW, '', self::DUE, $chosen );
	}

	/*
	 * Any other semester
	 * --------------------------------------------------------------------
	 */

	/**
	 * Draft any school's semester, whatever is due: a school and a semester, two lists of their own, for the handler
	 * decides whether the two have anything to report on, and says why not.
	 */
	private static function render_another(): void {
		$choices = WPCPM_Semester_Report_Screen::draft_choices();

		echo '<section id="wpcpm-reports-another">';
		echo WPCPM_UI::heading( __( 'Draft another semester', 'wpcredits-program-manager' ), 'h2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().

		if ( array() === $choices['institutions'] ) {
			echo WPCPM_UI::intro( __( 'No school has students in the site\'s list yet.', 'wpcredits-program-manager' ), 'muted' ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			return;
		}

		echo WPCPM_UI::intro( __( 'For a semester that is not due yet, or that you need before the site drafts it. The draft opens for you to review.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		printf( '<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Reading the program records', 'wpcredits-program-manager' ) );
		echo WPCPM_UI::nonce( WPCPM_Semester_Report_Screen::ACTION_DRAFT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( WPCPM_Semester_Report_Screen::ACTION_DRAFT ) );
		self::render_way_back();

		$school   = WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-reports-another-school',
				'name'    => 'institution',
				'label'   => __( 'School', 'wpcredits-program-manager' ),
				'type'    => 'combo',
				'need'    => 'required',
				'options' => array( '' => __( 'Choose a school', 'wpcredits-program-manager' ) ) + $choices['institutions'],
				'value'   => '',
			)
		);
		$semester = WPCPM_UI::field(
			array(
				'id'      => 'wpcpm-reports-another-semester',
				'name'    => 'cohort',
				'label'   => __( 'Semester', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $choices['cohorts'],
				'value'   => (string) array_key_first( $choices['cohorts'] ),
			)
		);
		$button   = WPCPM_UI::button(
			array(
				'label' => __( 'Draft this semester', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'side'  => 'front',
			)
		);

		echo '<div class="wpcpm-ui-fields wpcpm-ui-fields--act">' . $school . $semester . $button . '</div></form></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/*
	 * The log
	 * --------------------------------------------------------------------
	 */

	/**
	 * What happened to a report, newest first and a page at a time, folded until a page of it is asked for.
	 *
	 * @param callable $address The list's address for some arguments, not escaped.
	 * @param array    $above   `list_state()`: the list above keeps its own page beside the log's.
	 */
	private static function render_log( callable $address, array $above ): void {
		$entries = WPCPM_Semester_Report::log_entries();
		$state   = WPCPM_List_State::read( self::LOG_PREFIX, array( 'newest' ), 'newest', 'desc', null, get_current_user_id() );
		$page    = WPCPM_List_State::slice( $entries, $state );
		$open    = '' !== self::asked( self::LOG_PREFIX . '_page' ) || '' !== self::asked( self::LOG_PREFIX . '_rows' );
		$to      = static function ( array $list_args ) use ( $address, $above ): string {
			return $address( WPCPM_List_State::args( $above ) + $list_args ) . '#' . self::LOG;
		};
		/* translators: %s: how many entries the log of the reports holds. */
		$phrase = sprintf( _n( '%s entry', '%s entries', $page['total'], 'wpcredits-program-manager' ), number_format_i18n( $page['total'] ) );

		printf( '<section class="wpcpm-ui-fold-card" id="%1$s"><details class="wpcpm-ui-fold"%2$s><summary class="wpcpm-ui-fold__head">', esc_attr( self::LOG ), $open ? ' open' : '' );
		$head = WPCPM_UI::fold_head(
			array(
				'size'   => 'card',
				'title'  => __( 'Report log', 'wpcredits-program-manager' ),
				'phrase' => $page['total'] > 0 ? $phrase : '',
			)
		);
		echo $head . '</summary><div class="wpcpm-ui-fold__body">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::fold_head().

		if ( array() === $entries ) {
			echo WPCPM_UI::list_empty( __( 'Nothing has happened to a report yet.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().
		} else {
			$column  = static function ( string $key, string $label ): array {
				return array(
					'key'   => $key,
					'label' => $label,
					'kind'  => 'text',
				);
			};
			$columns = array(
				'when'     => $column( 'when', __( 'When', 'wpcredits-program-manager' ) ),
				'what'     => $column( 'what', __( 'What happened', 'wpcredits-program-manager' ) ),
				'school'   => $column( 'school', __( 'School', 'wpcredits-program-manager' ) ),
				'semester' => $column( 'semester', __( 'Semester', 'wpcredits-program-manager' ) ),
				'who'      => $column( 'who', __( 'Who', 'wpcredits-program-manager' ) ),
			);

			echo self::table( $columns, array_map( array( __CLASS__, 'log_cells' ), $page['rows'] ), __( 'Report log', 'wpcredits-program-manager' ) ) . WPCPM_List_State::paging( __( 'Report log, pages', 'wpcredits-program-manager' ), $state, $page, $to ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in log_cells().
		}

		echo '</div></details></section>';
	}

	/**
	 * One entry's cells.
	 *
	 * @param mixed $entry One of `WPCPM_Semester_Report::log_entries()`.
	 * @return array<string, string|null> As `cells()`.
	 */
	private static function log_cells( $entry ): array {
		$entry    = (array) $entry;
		$event    = (string) ( $entry['event'] ?? '' );
		$record   = (string) ( $entry['institution'] ?? '' );
		$actor    = (int) ( $entry['actor'] ?? 0 );
		$why      = trim( (string) ( $entry['why'] ?? '' ) );
		$when     = WPCPM_Dates::moment( $entry['at'] ?? 0 );
		$semester = self::semester( (string) ( $entry['cohort'] ?? '' ) );
		$words    = array(
			WPCPM_Semester_Report::LOG_DRAFTED      => __( 'Drafted', 'wpcredits-program-manager' ),
			WPCPM_Semester_Report::LOG_DRAFT_FAILED => __( 'Not drafted', 'wpcredits-program-manager' ),
			WPCPM_Semester_Report::LOG_APPROVED     => __( 'Approved', 'wpcredits-program-manager' ),
			WPCPM_Semester_Report::LOG_REOPENED     => __( 'Reopened', 'wpcredits-program-manager' ),
		);

		return array(
			'when'     => '' !== $when ? esc_html( $when ) : null,
			'what'     => esc_html( $words[ $event ] ?? str_replace( '_', ' ', $event ) ) . ( '' !== $why ? WPCPM_UI::cell_sub( $why ) : '' ),
			'school'   => self::school_cell(
				array(
					'key' => $record,
					'one' => WPCPM_Institution_Talks_View::facts()[ $record ] ?? null,
				)
			),
			'semester' => '' !== $semester ? WPCPM_UI::whole( $semester ) : null,
			'who'      => WPCPM_UI::breakable( $actor > 0 ? self::account( $actor ) : __( 'The site', 'wpcredits-program-manager' ) ),
		);
	}
}
