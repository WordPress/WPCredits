<?php
/**
 * Students gone quiet on the Administrator Dashboard, at `?wpcpm_view=students-quiet`: one list of the students nobody
 * has heard from, the longest quiet first, narrowed by the Administrator and the country of their school or by the
 * school itself, with the press that says somebody has been in touch.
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
		$asked  = WPCPM_Work_Filter::with_school( WPCPM_Work_Filter::asked() );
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
			echo WPCPM_Work_Filter::fields( $asked, self::url(), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ), '', self::schools( $all, $asked['school'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Work_Filter::fields().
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

		$press = __( 'Press "We\'ve already talked" to take a student off the list until they go quiet again.', 'wpcredits-program-manager' );
		$on    = WPCPM_Student_Flags::MODE_ON === WPCPM_Student_Flags::mode();
		$note  = $on ? $press : __( 'Reminders are off, so nobody on this list gets one.', 'wpcredits-program-manager' ) . ' ' . $press;

		echo WPCPM_UI::list_head( $count, $file, $note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_head() and in file_form().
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
	 * The view's address narrowed to one school, as the school's own pages link to it.
	 *
	 * @param string $school The school's record ID.
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	public static function school_url( string $school ): string {
		$page = self::url();

		return '' === $page ? '' : WPCPM_List_State::address( $page, array( WPCPM_Work_Filter::ARG_SCHOOL => $school ) );
	}

	/**
	 * The schools to choose from: those with a quiet student, by name. The one chosen stays among them when its last
	 * student goes off the list, so the page still says what it is narrowed to.
	 *
	 * @param array  $all    The whole list, as `WPCPM_Student_Flags::snapshot()` gives it.
	 * @param string $chosen The school chosen, '' for none.
	 * @return array<string, string> Names by record ID.
	 */
	private static function schools( array $all, string $chosen ): array {
		$facts = WPCPM_Institution_Talks_View::facts();
		$out   = array();

		foreach ( array_merge( array_keys( WPCPM_Student_Flags::by_school( $all ) ), array( $chosen ) ) as $school ) {
			if ( isset( $facts[ $school ] ) ) {
				$name           = trim( (string) ( $facts[ $school ]['name'] ?? '' ) );
				$out[ $school ] = '' !== $name ? $name : (string) $school;
			}
		}

		uasort(
			$out,
			static function ( string $a, string $b ): int {
				return strcasecmp( remove_accents( $a ), remove_accents( $b ) );
			}
		);

		return $out;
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
			$lede .= ' ' . sprintf( esc_html__( 'The list was made on %s and counts the days up to then.', 'wpcredits-program-manager' ), WPCPM_UI::whole( self::day( $at ) ) );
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
	 * @param bool $chosen Whether an Administrator, a country or a school is chosen.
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
	 * @param array $asked `WPCPM_Work_Filter::with_school()`.
	 */
	private static function render_list( array $page, array $state, array $asked ): void {
		$columns = array(
			'student' => array( __( 'Student', 'wpcredits-program-manager' ), 'text' ),
			'school'  => array( __( 'Institution', 'wpcredits-program-manager' ), 'text' ),
			'seen'    => array( __( 'Last seen', 'wpcredits-program-manager' ), 'text' ),
			'admin'   => array( __( 'Administrator', 'wpcredits-program-manager' ), 'text' ),
			'mentor'  => array( __( 'Mentor', 'wpcredits-program-manager' ), 'text' ),
			'action'  => array( '', 'action' ),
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
		$keep  = WPCPM_List_State::args( $state, array( 'page' => (int) $page['page'] ) );

		// The press brings back the Administrator and the country by itself (`WPCPM_Return`); the school goes with the list's own.
		if ( '' !== $asked['school'] ) {
			$keep[ WPCPM_Work_Filter::ARG_SCHOOL ] = $asked['school'];
		}

		$out = WPCPM_Student_Flags::talked_list_form( self::VIEW, $keep )
			. WPCPM_UI::table_open(
				array_values( $columns ),
				array(
					'caption' => __( 'Students gone quiet', 'wpcredits-program-manager' ),
					// Two names of people and a school's beside the student's: it stacks under 936px.
					'wide'    => 936,
				)
			);

		// The accounts the page names, each once: the students, their Administrators and their mentors.
		$ids = array_merge( array_column( $page['rows'], 'user_id' ), array_column( $page['rows'], 'manager_id' ), array_column( $page['rows'], 'mentor_id' ) );
		cache_users( array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ) );

		foreach ( $page['rows'] as $row ) {
			$id    = (int) $row['user_id'];
			$name  = trim( (string) $row['name'] );
			$cells = array(
				'student' => ( '' === $cards ? WPCPM_UI::breakable( $name ) : '<a href="' . esc_url( add_query_arg( 'wpcpm_student_view', $id, $cards ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>' )
					. ( empty( $row['test'] ) ? '' : WPCPM_Test_Institutions::badge( WPCPM_Test_Institutions::MARK_DASHBOARD ) ) . self::address_line( $id ),
				'school'  => WPCPM_UI::breakable( WPCPM_Quiet_Students::school( $id ) ),
				'seen'    => self::last( $row ) . self::reminder( $row, $on ),
				'admin'   => self::person( (int) ( $row['manager_id'] ?? 0 ) ),
				'mentor'  => self::person( (int) ( $row['mentor_id'] ?? 0 ) ),
				'action'  => WPCPM_UI::button(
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
			// A school or a person nobody has named keeps the cell's words, muted.
			$none = array(
				'school' => __( 'Not recorded', 'wpcredits-program-manager' ),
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
	 * What was last seen of a student, and how many days before the list was made; the day itself is the words' title. One
	 * never seen counts from the day the track started or the account was made, and the cell says which; a row stored
	 * before the list said which reads "Counting from" the date.
	 *
	 * @param array $row A row of the list: `days`, `last_kind`, `last_at`, and `start_from` for kind `start`.
	 * @return string Escaped.
	 */
	private static function last( array $row ): string {
		$date = self::day( (int) ( $row['last_at'] ?? 0 ) );
		$days = (int) $row['days'];
		$what = self::seen( $row );

		if ( '' === $what ) {
			/* translators: %s: a date. */
			return sprintf( esc_html__( 'Counting from %s', 'wpcredits-program-manager' ), WPCPM_UI::whole( $date ) );
		}

		/* translators: 1: what was last seen, such as "Signed in", 2: how many days ago. */
		$words = sprintf( _n( '%1$s, %2$s day ago', '%1$s, %2$s days ago', $days, 'wpcredits-program-manager' ), $what, number_format_i18n( $days ) );

		// The longest of these words may wrap a little before the table stacks (administrator.css).
		return '<span' . ( 'talked' === (string) ( $row['last_kind'] ?? '' ) ? ' class="wpcpm-quiet-seen--long"' : '' ) . ' title="' . esc_attr( $date ) . '">' . WPCPM_UI::whole( $words ) . '</span>';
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
	 * The student's address, on the line under the name, as Registrations has it.
	 *
	 * @param int $student The student's account.
	 * @return string Escaped; '' while the account has none.
	 */
	private static function address_line( int $student ): string {
		$user = get_userdata( $student );
		$mail = $user ? trim( (string) $user->user_email ) : '';

		return '' === $mail ? '' : WPCPM_UI::cell_sub( $mail, '', true );
	}

	/**
	 * The line on the reminder, under when the student was last seen: the day it went, or why none will. While the
	 * reminders are off the line over the list says that nobody gets one, and the row only what went out before.
	 *
	 * @param array $row A row of the list.
	 * @param bool  $on  Whether the reminders are On.
	 * @return string Escaped; '' while there is nothing to say.
	 */
	private static function reminder( array $row, bool $on ): string {
		$words = '';

		if ( ! empty( $row['reminded_at'] ) ) {
			/* translators: %s: a date. */
			$words = sprintf( __( 'Reminded %s', 'wpcredits-program-manager' ), self::day( (int) $row['reminded_at'] ) );
		} elseif ( $on && ! empty( $row['test'] ) ) {
			$words = __( 'Not mailed: test institution', 'wpcredits-program-manager' );
		} elseif ( $on && ! WPCPM_Student_Flags::reached_since_on( (int) $row['last_at'] ) ) {
			/* translators: a student who was quiet already on the day the reminders were switched On: they get none. */
			$words = __( 'Not mailed: already quiet', 'wpcredits-program-manager' );
		}

		return '' === $words ? '' : WPCPM_UI::cell_sub( '', WPCPM_UI::whole( $words ) );
	}
}
