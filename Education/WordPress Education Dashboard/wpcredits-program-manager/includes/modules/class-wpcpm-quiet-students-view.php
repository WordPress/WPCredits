<?php
/**
 * Students gone quiet on the Administrator Dashboard, at `?wpcpm_view=students-quiet`: one list of the students nobody
 * has heard from, the longest quiet first, narrowed by the Administrator and the country of their school, with the press
 * that says somebody has been in touch.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Students gone quiet view.
 *
 * The list itself is `WPCPM_Student_Flags`' and is made once a night: this class draws what it kept. A press goes back to
 * the page of the list it was made on, with whose students it showed.
 */
final class WPCPM_Quiet_Students_View {

	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'students-quiet';

	/** The list's address arguments start with it. */
	const PREFIX = 'wpcpm_quiet';

	/** The name a press's way back knows the list's arguments by. The view has one list, so no address ever holds it. */
	const ARG_SHOW = 'wpcpm_quiet_show';

	/** The key a link to the list is made with (`WPCPM_Administrators_Dashboard::card_url()`), and with `wpcpm-` its anchor. */
	const CARD = 'quiet-students';

	/**
	 * Whether the view is the page's: only while the site looks for quiet students.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return class_exists( 'WPCPM_Student_Flags' ) && WPCPM_Student_Flags::MODE_OFF !== WPCPM_Student_Flags::mode();
	}

	/**
	 * Draw the view.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or ''),
	 *                     `messages` (a callable that prints the page's outcomes, after the head) and `quiet_students`
	 *                     (the snapshot it has read for its counts; read here when it is not given).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) || ! self::shown() ) {
			return;
		}

		$all    = $frame['quiet_students'] ?? WPCPM_Student_Flags::snapshot();
		$asked  = WPCPM_Work_Filter::asked();
		$chosen = WPCPM_Work_Filter::chosen( $asked );
		$rows   = array_values( (array) ( WPCPM_Work_Filter::narrow( array( 'quiet_students' => $all ), $asked )['quiet_students']['rows'] ?? array() ) );
		$at     = (int) ( $all['at'] ?? 0 );

		self::render_head( (string) ( $frame['page_name'] ?? '' ), $at );

		if ( is_callable( $frame['messages'] ?? null ) ) {
			call_user_func( $frame['messages'] );
		}

		$said = WPCPM_Student_Flags::said();

		if ( null !== $said ) {
			echo WPCPM_Dashboard_Card::message( 'success', WPCPM_Student_Flags::said_sentence( $said['name'], false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}

		if ( WPCPM_Work_Filter::shown() ) {
			echo WPCPM_Work_Filter::fields( $asked, self::url(), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Work_Filter::fields().
		}

		if ( array() === $rows ) {
			echo WPCPM_UI::list_empty( self::nothing( $at, $chosen ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$state = WPCPM_List_State::read( self::PREFIX, array(), '', 'asc', null, get_current_user_id() );
		$page  = WPCPM_List_State::slice( $rows, $state );
		$real  = WPCPM_Administrators_Cards::quiet_real( array( 'rows' => $rows ) );
		$file  = WPCPM_Quiet_Students::file_form( WPCPM_Work_Filter::args( $asked ), count( $rows ), (int) $page['pages'] );
		$count = self::count_words( $real, count( $rows ) - $real, $chosen ? WPCPM_Administrators_Cards::quiet_real( $all ) : null );

		echo WPCPM_UI::list_head( $count, $file, __( 'Press "We\'ve already talked" to take a student off the list until they go quiet again.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head() and in file_form().
		self::render_list( $page, $state, $asked );
	}

	/**
	 * The view's address with nothing chosen.
	 *
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	private static function url(): string {
		return (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW );
	}

	/**
	 * The head: what the list is and when it was made. It holds the anchor a link in an email lands on.
	 *
	 * @param string $page_name The page's H1, escaped, or ''.
	 * @param int    $at        When the list was made, Unix time; 0 for not yet.
	 */
	private static function render_head( string $page_name, int $at ): void {
		$days = WPCPM_Student_Flags::threshold();
		$lede = sprintf(
			/* translators: %s: a number of days. */
			_n( 'Students on a track who, for %s day or more, have not signed in, visited, had a call or group session, or saved or edited their report.', 'Students on a track who, for %s days or more, have not signed in, visited, had a call or group session, or saved or edited their report.', $days, 'wpcredits-program-manager' ),
			number_format_i18n( $days )
		);
		$lede = esc_html( $lede );

		if ( $at > 0 ) {
			/* translators: %s: a date. The list is of the students gone quiet, made once a night. */
			$lede .= ' ' . sprintf( esc_html__( 'The list was made on %s.', 'wpcredits-program-manager' ), WPCPM_UI::whole( self::day( $at ) ) );
		}

		echo '<header class="wpcpm-head" id="wpcpm-' . esc_attr( self::CARD ) . '"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		echo '<p class="wpcpm-head__title">' . esc_html__( 'Students gone quiet', 'wpcredits-program-manager' ) . '</p>';
		echo '<p class="wpcpm-head__lede">' . trim( $lede . ' ' . WPCPM_Guide_Jobs::link( 'quiet-students', __( 'Students gone quiet', 'wpcredits-program-manager' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and in WPCPM_Guide_Jobs::link().
		echo '</div></header>';
	}

	/**
	 * What an empty list says.
	 *
	 * @param int  $at     When the list was made; 0 for not yet.
	 * @param bool $chosen Whether an Administrator or a country is chosen.
	 * @return string
	 */
	private static function nothing( int $at, bool $chosen ): string {
		if ( $at <= 0 ) {
			return __( 'Not checked yet, the first check runs overnight', 'wpcredits-program-manager' ) . '.';
		}

		return $chosen ? __( 'No student in what you chose has been quiet that long.', 'wpcredits-program-manager' ) : __( 'No student has been quiet that long.', 'wpcredits-program-manager' );
	}

	/**
	 * How many students, a test school's named apart: no figure of the program counts them, and the pages do.
	 *
	 * @param int      $real  Real students on the list.
	 * @param int      $tests Students of test schools on it.
	 * @param int|null $of    How many real students there are with nothing chosen; null while nothing is.
	 * @return string
	 */
	private static function count_words( int $real, int $tests, ?int $of ): string {
		if ( null === $of ) {
			/* translators: %s: how many students. */
			$words = sprintf( _n( '%s student', '%s students', $real, 'wpcredits-program-manager' ), number_format_i18n( $real ) );
		} else {
			/* translators: 1: how many of the quiet students are shown, 2: how many there are. */
			$words = sprintf( _n( '%1$s of %2$s student', '%1$s of %2$s students', $of, 'wpcredits-program-manager' ), number_format_i18n( $real ), number_format_i18n( $of ) );
		}

		if ( $tests < 1 ) {
			return $words;
		}

		/* translators: 1: how many, as "3 drafts", 2: how many more are a test school's, which no figure of the program counts. */
		return sprintf( _n( '%1$s and %2$s of a test school', '%1$s and %2$s of test schools', $tests, 'wpcredits-program-manager' ), $words, number_format_i18n( $tests ) );
	}

	/**
	 * The table, a student a row, in the one form every press posts, and under it the paging line.
	 *
	 * A press records that somebody has been in touch and ends nothing, so it is the quiet action of its row. It posts the
	 * student as its value to the address that carries that student's own nonce (`WPCPM_Student_Flags::talked_url()`).
	 *
	 * @param array $page  `WPCPM_List_State::slice()`.
	 * @param array $state `WPCPM_List_State::read()`.
	 * @param array $asked `WPCPM_Work_Filter::asked()`.
	 */
	private static function render_list( array $page, array $state, array $asked ): void {
		$columns = array(
			'student'  => array( __( 'Student', 'wpcredits-program-manager' ), 'text' ),
			'days'     => array( __( 'Days quiet', 'wpcredits-program-manager' ), 'num' ),
			'seen'     => array( __( 'Last seen', 'wpcredits-program-manager' ), 'text' ),
			'admin'    => array( __( 'Administrator', 'wpcredits-program-manager' ), 'text' ),
			'mentor'   => array( __( 'Mentor', 'wpcredits-program-manager' ), 'text' ),
			'reminder' => array( __( 'Reminder', 'wpcredits-program-manager' ), 'text' ),
			'action'   => array( '', 'action' ),
		);

		foreach ( $columns as $key => $column ) {
			$columns[ $key ] = array(
				'key'    => $key,
				'label'  => $column[0],
				'kind'   => $column[1],
				'header' => 'student' === $key ? 'row' : false,
			);
		}

		$cards = (string) WPCPM_Students_Dashboard::page_url();
		$on    = WPCPM_Student_Flags::MODE_ON === WPCPM_Student_Flags::mode();
		$out   = WPCPM_Student_Flags::talked_list_form( self::VIEW, WPCPM_List_State::args( $state, array( 'page' => (int) $page['page'] ) ) )
			. WPCPM_UI::table_open(
				array_values( $columns ),
				array(
					'caption' => __( 'Students gone quiet', 'wpcredits-program-manager' ),
					// Seven columns with two names of people beside the student's: it stacks under 936px.
					'wide'    => 936,
				)
			);

		foreach ( $page['rows'] as $row ) {
			$id    = (int) $row['user_id'];
			$name  = trim( (string) $row['name'] );
			$cells = array(
				'student'  => ( '' === $cards ? WPCPM_UI::breakable( $name ) : '<a href="' . esc_url( add_query_arg( 'wpcpm_student_view', $id, $cards ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>' )
					. ( empty( $row['test'] ) ? '' : WPCPM_Test_Institutions::badge( WPCPM_Test_Institutions::MARK_DASHBOARD ) ),
				'days'     => esc_html( number_format_i18n( (int) $row['days'] ) ),
				'seen'     => self::last( $row ),
				'admin'    => self::person( (int) ( $row['manager_id'] ?? 0 ) ),
				'mentor'   => self::person( (int) ( $row['mentor_id'] ?? 0 ) ),
				'reminder' => self::reminder( $row, $on ),
				'action'   => WPCPM_UI::button(
					array(
						'label'      => __( 'We\'ve already talked', 'wpcredits-program-manager' ),
						'kind'       => 'quiet',
						'name'       => 'student',
						'value'      => (string) $id,
						'formaction' => WPCPM_Student_Flags::talked_url( $id ),
						/* translators: %s: a student's name. */
						'context'    => '' !== $name ? sprintf( __( 'for %s', 'wpcredits-program-manager' ), $name ) : '',
						'side'       => 'front',
					)
				),
			);
			// A person nobody has named keeps the cell's words, muted.
			$none = array(
				'admin'  => __( 'Not assigned', 'wpcredits-program-manager' ),
				'mentor' => __( 'No mentor', 'wpcredits-program-manager' ),
			);
			$out .= WPCPM_UI::row_open();

			foreach ( $columns as $key => $column ) {
				$out .= '' === $cells[ $key ] && isset( $none[ $key ] ) ? WPCPM_UI::cell( $column, esc_html( $none[ $key ] ), 'empty' ) : WPCPM_UI::cell( $column, $cells[ $key ] );
			}

			$out .= WPCPM_UI::row_close();
		}

		$address = static function ( array $args ) use ( $asked ): string {
			return WPCPM_List_State::address( self::url(), $args + WPCPM_Work_Filter::args( $asked ) );
		};

		echo $out . WPCPM_UI::table_close() . '</form>' . WPCPM_List_State::paging( __( 'Students gone quiet, pages', 'wpcredits-program-manager' ), $state, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, in talked_list_form() and in each cell above.
	}

	/*
	 * A row in words
	 * --------------------------------------------------------------------
	 */

	/**
	 * A date in the site's format.
	 *
	 * @param int $at Unix time.
	 * @return string
	 */
	private static function day( int $at ): string {
		return (string) wp_date( (string) get_option( 'date_format' ), $at );
	}

	/**
	 * A person of the program by their account.
	 *
	 * @param int $account The account; 0 for nobody.
	 * @return string Escaped; '' for nobody, and the account's number for one the site no longer has.
	 */
	private static function person( int $account ): string {
		$user = $account > 0 ? get_userdata( $account ) : false;

		if ( $user ) {
			return WPCPM_UI::breakable( (string) $user->display_name );
		}

		return $account > 0 ? esc_html( '#' . $account ) : '';
	}

	/**
	 * What was last seen of a student and when. One never seen counts from the day the track started or the account was
	 * made, and the cell says which; a row stored before the list said which reads "Counting from" the date.
	 *
	 * @param array $row A row of the list: `last_kind`, `last_at`, and `start_from` for kind `start`.
	 * @return string Escaped.
	 */
	private static function last( array $row ): string {
		$date = WPCPM_UI::whole( self::day( (int) ( $row['last_at'] ?? 0 ) ) );
		$what = self::seen( $row );

		if ( '' === $what ) {
			/* translators: %s: a date. */
			return sprintf( esc_html__( 'Counting from %s', 'wpcredits-program-manager' ), $date );
		}

		/* translators: 1: what was last seen, such as "Signed in", 2: the date. */
		return sprintf( esc_html__( '%1$s, %2$s', 'wpcredits-program-manager' ), esc_html( $what ), $date );
	}

	/**
	 * What was last seen of a quiet student, in words with no date, as the list's file says it too.
	 *
	 * @param array $row A row of the list: `last_kind`, and `start_from` for kind `start`.
	 * @return string '' for a start the row does not explain.
	 */
	public static function seen( array $row ): string {
		$kind  = (string) ( $row['last_kind'] ?? '' );
		$from  = (string) ( $row['start_from'] ?? '' );
		$words = array(
			'sign_in' => __( 'Signed in', 'wpcredits-program-manager' ),
			'visit'   => __( 'Visited the site', 'wpcredits-program-manager' ),
			'call'    => __( 'Mentor call', 'wpcredits-program-manager' ),
			'report'  => __( 'Saved the report', 'wpcredits-program-manager' ),
			'edited'  => __( 'Edited the report', 'wpcredits-program-manager' ),
			'talked'  => __( 'Talked with the program', 'wpcredits-program-manager' ),
			'track'   => __( 'Track started', 'wpcredits-program-manager' ),
			'account' => __( 'Account made', 'wpcredits-program-manager' ),
		);

		if ( 'start' === $kind ) {
			return in_array( $from, array( 'track', 'account' ), true ) ? $words[ $from ] : '';
		}

		return $words[ $kind ] ?? __( 'Unknown', 'wpcredits-program-manager' );
	}

	/**
	 * A row's Reminder cell. A student who will never be mailed is said to be one, and why, rather than left blank. Preview
	 * does not read when the switch went On, so only On says "quiet before the switch went On".
	 *
	 * @param array $row A row of the list.
	 * @param bool  $on  Whether the reminders are On.
	 * @return string Escaped.
	 */
	private static function reminder( array $row, bool $on ): string {
		if ( ! empty( $row['reminded_at'] ) ) {
			return sprintf( /* translators: %s: a date. */ esc_html__( 'Reminded %s, no reply', 'wpcredits-program-manager' ), WPCPM_UI::whole( self::day( (int) $row['reminded_at'] ) ) );
		}

		if ( ! empty( $row['test'] ) ) {
			return esc_html__( 'Not mailed: test institution', 'wpcredits-program-manager' );
		}

		if ( ! $on && ! empty( $row['would_remind'] ) ) {
			return WPCPM_UI::whole( __( 'Would remind', 'wpcredits-program-manager' ) );
		}

		return $on && ! WPCPM_Student_Flags::reached_since_on( (int) $row['last_at'] ) ? esc_html__( 'Not mailed: quiet before the switch went On', 'wpcredits-program-manager' ) : '';
	}
}
