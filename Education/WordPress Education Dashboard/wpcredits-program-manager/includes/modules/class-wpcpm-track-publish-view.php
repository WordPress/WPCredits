<?php
/**
 * A track's Preview, Publish and History on the Administrator Dashboard's Track Builder.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What students have of a track, what they would have, and what they had.
 *
 * It only prints: `WPCPM_Track_Builder` and the preflight read the track and the handlers publish it, as for the old
 * screen in wp-admin. The words of a change, a save and a line of the log are `WPCPM_Track_History_Screen`'s.
 */
final class WPCPM_Track_Publish_View {
	/** The publish log's place in the address, and its card. */
	const PREFIX = 'wpcpm_log';
	const LOG    = 'wpcpm-track-log';

	/** Which of its two forms Preview shows: `live` for the one students have now, the draft's without it. */
	const ARG_COPY = 'wpcpm_track_form';

	/**
	 * The form a student has: the rows of the Report form, closed and with nothing answered, and what stands on My programs.
	 * The draft's, and for a live track whose draft would draw another form, the one students have now as well.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param int   $track The track.
	 * @param array $flash What the last press left.
	 */
	public static function render_preview( array $frame, int $track, array $flash ): void {
		$draft = WPCPM_Track_Builder::preview( $track );
		$out   = WPCPM_Track_Store::left_out( $track );
		$live  = 'changed' === $draft['state'] && ! $out ? WPCPM_Track_Builder::preview( $track, true ) : array( 'fields' => array() );
		$form  = self::form( $draft );
		$has   = array() !== $live['fields'];
		$same  = $has && self::form( $live ) === $form;
		$two   = $has && ! $same;
		$now   = $two && 'live' === WPCPM_Request::key( self::ARG_COPY );

		WPCPM_Tracks_View::render_track_head( $frame, $track, 'preview' );
		WPCPM_Tracks_View::render_message( $flash );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped here, in form() and in the parts.
		echo WPCPM_UI::intro(
			'',
			'',
			'',
			esc_html( self::which_copy( $draft['state'], $out, $same, $now ) ) . ' '
				. sprintf( esc_html( WPCPM_Tracks_View::go_to() ), '<a href="' . esc_url( WPCPM_Tracks_View::page( $track, 'publish' ) ) . '">' . esc_html__( 'Publish', 'wpcredits-program-manager' ) . '</a>' )
		);
		echo $two ? self::two_forms( $track, count( $draft['fields'] ), count( $live['fields'] ), $now ) : '';

		if ( array() === $draft['fields'] && ! $now ) {
			echo WPCPM_UI::intro( __( 'This track has no questions yet, so there is nothing to draw.', 'wpcredits-program-manager' ) );

			return;
		}

		// The sheets that dress the form on the student's page, asked for here so that no other page of the
		// dashboard has them.
		WPCPM_Call_Calendar::register_assets();
		wp_enqueue_style( WPCPM_Students_Dashboard::STYLE );
		wp_enqueue_style( WPCPM_Call_Calendar::STYLE );

		echo $now ? self::form( $live ) : $form;
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Which copy of the track Preview draws, and whether students have it.
	 *
	 * @param string $state The track's state.
	 * @param bool   $out   Whether the last compile left the track out of the live site.
	 * @param bool   $same  Whether a draft with changes draws the form students have.
	 * @param bool   $now   Whether the form drawn is the one students have, and not the draft's.
	 * @return string
	 */
	private static function which_copy( string $state, bool $out, bool $same, bool $now ): string {
		if ( $out ) {
			return __( 'This is the draft. The site left this track out, so its students see the 150-hour form.', 'wpcredits-program-manager' );
		}

		if ( $now ) {
			return __( 'This is the form students on this track have now, as it was last published. The draft has changes that are not on the live site yet.', 'wpcredits-program-manager' );
		}

		if ( $same ) {
			return __( 'The draft has changes that are not on the live site yet, but the form is the same in both.', 'wpcredits-program-manager' );
		}

		if ( 'published' === $state ) {
			return __( 'This is the form on the live site, the one students on this track have.', 'wpcredits-program-manager' );
		}

		return 'changed' === $state
			? __( 'This is the draft, with changes that are not on the live site yet. Students on this track still have the form as it was last published.', 'wpcredits-program-manager' )
			: __( 'This is the draft. Students do not see it until the track is published.', 'wpcredits-program-manager' );
	}

	/**
	 * The two forms of a live track whose draft would draw another one, each a link with how many questions it has.
	 *
	 * @param int  $track The track.
	 * @param int  $draft How many questions the draft has.
	 * @param int  $live  How many the form students have now has.
	 * @param bool $now   Whether that one is drawn.
	 * @return string Escaped markup.
	 */
	private static function two_forms( int $track, int $draft, int $live, bool $now ): string {
		$page = WPCPM_Tracks_View::page( $track, 'preview' );

		return WPCPM_UI::filter(
			array(
				'label' => __( 'Which form to show', 'wpcredits-program-manager' ),
				'items' => array(
					array(
						'key'     => 'draft',
						'label'   => __( 'The draft', 'wpcredits-program-manager' ),
						'count'   => $draft,
						'href'    => $page,
						'current' => ! $now,
					),
					array(
						'key'     => 'live',
						'label'   => __( 'What students see now', 'wpcredits-program-manager' ),
						'count'   => $live,
						'href'    => add_query_arg( self::ARG_COPY, 'live', $page ),
						'current' => $now,
					),
				),
			)
		);
	}

	/**
	 * One copy's form in two cards, named as the two pages of the Student Report Card it is on.
	 *
	 * @param array $preview `WPCPM_Track_Builder::preview()`.
	 * @return string Escaped markup.
	 */
	private static function form( array $preview ): string {
		$fields = $preview['fields'];
		$form   = array(
			'id'    => 'wpcpm-track-form',
			'title' => __( 'Report form', 'wpcredits-program-manager' ),
		);
		$mine   = array(
			'id'    => 'wpcpm-track-program',
			'title' => __( 'My programs', 'wpcredits-program-manager' ),
		);
		$hours  = isset( $fields['Hours'] )
			? __( 'Students log their hours on My programs, not on the Report form.', 'wpcredits-program-manager' )
			: __( 'This track has no hours box, so its students log no hours.', 'wpcredits-program-manager' );
		$rows   = array() === WPCPM_Student_Report_Form::proof_runs( $fields, false )
			? WPCPM_UI::intro( __( 'This form has no questions yet, so students see no rows.', 'wpcredits-program-manager' ) )
			: WPCPM_UI::intro( self::done_sentences( $fields ) ) . self::as_student( array( 'WPCPM_Student_Report_Form', 'render_rows_preview' ), array( $fields ) );

		return WPCPM_UI::card_open( $form ) . $rows . WPCPM_UI::card_close()
			. WPCPM_UI::card_open( $mine ) . WPCPM_UI::intro( $hours )
			. self::as_student( array( 'WPCPM_Student_Report_Form', 'render_program_preview' ), array( $fields, $preview['course'], $preview['partners'] ) )
			. WPCPM_UI::card_close();
	}

	/**
	 * What makes a row done, under which headings one answer does, and that nothing typed here is kept.
	 *
	 * @param array $fields The form's fields, column name => spec.
	 * @return string
	 */
	private static function done_sentences( array $fields ): string {
		$says = array( __( 'A row is done once its questions are answered. One that says Optional can stay empty.', 'wpcredits-program-manager' ) );

		foreach ( WPCPM_Student_Report_Form::one_answer_rows( $fields ) as $row ) {
			if ( count( $row['names'] ) > 1 ) {
				/* translators: %s: the heading of a row of the form. */
				$says[] = sprintf( __( 'One answer is enough under "%s".', 'wpcredits-program-manager' ), $row['title'] );
			}
		}

		$says[] = __( 'Nothing you type here is kept.', 'wpcredits-program-manager' );

		return implode( ' ', $says );
	}

	/**
	 * A piece of the Student Report Card in the names its sheets dress it by, which stand nowhere else on the page.
	 *
	 * @param callable $draw What prints it.
	 * @param array    $args What it takes.
	 * @return string Escaped markup; '' when it prints nothing.
	 */
	private static function as_student( callable $draw, array $args ): string {
		ob_start();
		$draw( ...$args );
		$html = (string) ob_get_clean();

		return '' === $html ? '' : '<div class="wpcpm-tracks-preview wpcpm-frame--student"><div class="wpcpm-student' . WPCPM_UI::root_class() . '">' . $html . '</div></div>';
	}

	/**
	 * What publishing would change, what stops it, the press itself, and what a track needs after it.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param int   $track The track.
	 * @param array $flash What the last press left.
	 */
	public static function render_publish( array $frame, int $track, array $flash ): void {
		$state   = WPCPM_Track_Store::state( $track );
		$flight  = WPCPM_Track_Publish::preflight( $track );
		$pending = WPCPM_Track_Builder::history( $track )['pending'];
		$out     = WPCPM_Track_Store::left_out( $track );

		WPCPM_Tracks_View::render_track_head( $frame, $track, 'publish' );
		WPCPM_Tracks_View::render_message( $flash );

		$card = array(
			'id'    => 'wpcpm-track-pending',
			'title' => __( 'What publishing would change', 'wpcredits-program-manager' ),
			'end'   => '<a href="' . esc_url( WPCPM_Tracks_View::page( $track, 'preview' ) ) . '">' . esc_html__( 'Preview', 'wpcredits-program-manager' ) . '</a>',
		);

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the methods below and in the parts.
		echo WPCPM_UI::card_open( $card )
			. self::pending( $track, $pending, $state, $out )
			. self::findings( $track, (array) $flight['refusals'], 'wpcpm-tracks-stop', __( 'This track cannot be published yet:', 'wpcredits-program-manager' ) )
			. self::findings( $track, (array) $flight['warnings'], 'wpcpm-tracks-know', __( 'Worth knowing before you publish:', 'wpcredits-program-manager' ) )
			. ( empty( $flight['ready'] ) || ( 'published' === $state && ! $out ) ? '' : self::press( $track, $state ) )
			. WPCPM_UI::card_close();
		echo self::needs( $track, 'draft' !== $state );
		echo 'draft' === $state ? '' : self::take_off( $track );
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The changes, or the sentence that stands in their place.
	 *
	 * @param int        $track   The track.
	 * @param array|null $pending The published copy against the draft, or null when there is none to read.
	 * @param string     $state   The track's state.
	 * @param bool       $out     Whether the last compile left the track out of the live site.
	 * @return string Escaped markup.
	 */
	private static function pending( int $track, ?array $pending, string $state, bool $out ): string {
		if ( $out ) {
			$says = WPCPM_UI::intro( __( 'This track is not on the live site: the site left it out, and its students see the 150-hour form.', 'wpcredits-program-manager' ) );

			if ( null === $pending ) {
				return $says . WPCPM_UI::intro( __( 'The copy that was live cannot be read, so what changed since cannot be listed.', 'wpcredits-program-manager' ) );
			}

			return $says . ( empty( $pending['same'] ) ? self::changes( $track ) : '' );
		}

		// A track taken off the live site keeps the copy students had, and publishing puts it back.
		$sentence = 'draft' === $state && ! empty( $pending['same'] )
			? __( 'Nothing has changed since this track was last live.', 'wpcredits-program-manager' )
			: WPCPM_Track_History_Screen::pending_sentence( $pending );

		return '' !== $sentence ? WPCPM_UI::intro( $sentence ) : self::changes( $track );
	}

	/**
	 * What publishing would change, as a list, in the words the questions have.
	 *
	 * @param int $track The track.
	 * @return string Escaped markup.
	 */
	private static function changes( int $track ): string {
		return self::lines( WPCPM_Track_Changes::lines( (array) WPCPM_Track_Store::published( $track ), (array) WPCPM_Track_Store::get( $track ) ) );
	}

	/**
	 * Lines of markup as a list.
	 *
	 * @param string[] $lines Escaped markup, one for each line.
	 * @return string Escaped markup.
	 */
	private static function lines( array $lines ): string {
		return WPCPM_UI::checklist(
			array_map(
				static function ( string $line ): array {
					return array( 'body' => $line );
				},
				$lines
			)
		);
	}

	/**
	 * What the preflight found, each with a link to the page that mends it.
	 *
	 * @param int     $track    The track.
	 * @param array[] $findings Each `code`, `column` and `message`.
	 * @param string  $name     The block's class.
	 * @param string  $lead     The words before them.
	 * @return string Escaped markup, '' for none.
	 */
	private static function findings( int $track, array $findings, string $name, string $lead ): string {
		$lines = array();

		foreach ( $findings as $finding ) {
			$lines[] = esc_html( (string) $finding['message'] ) . self::mend( $track, (string) $finding['code'], (string) $finding['column'] );
		}

		return array() === $lines ? '' : '<div class="' . esc_attr( $name ) . '">' . WPCPM_UI::intro( $lead ) . self::lines( $lines ) . '</div>';
	}

	/**
	 * The link to the page that mends a finding.
	 *
	 * @param int    $track  The track.
	 * @param string $code   The finding's code.
	 * @param string $column The question it is about, '' for the track itself.
	 * @return string Escaped markup, '' when no page of the Track Builder does.
	 */
	private static function mend( int $track, string $code, string $column ): string {
		$at        = array( WPCPM_Tracks_View::ARG_TRACK => $track );
		$questions = WPCPM_Track_Changes::names( (array) WPCPM_Track_Store::get( $track ) );

		if ( '' !== $column && isset( $questions[ $column ] ) ) {
			$at[ WPCPM_Tracks_View::ARG_QUESTION ] = $column;
			/* translators: %s: a question's words, in quotes. */
			$words = sprintf( __( 'Open the question %s', 'wpcredits-program-manager' ), $questions[ $column ] );
		} elseif ( '' !== $column || in_array( $code, array( 'questions_shape', 'team_twice', 'no_questions' ), true ) ) {
			$at[ WPCPM_Tracks_View::ARG_PAGE ] = 'questions';
			$words                             = __( 'Open the questions', 'wpcredits-program-manager' );
		} elseif ( isset( WPCPM_Track_Builder::problems_of( array( compact( 'code' ) + array( 'message' => $code ) ) )['other-0'] ) ) {
			return '';
		} else {
			$at[ WPCPM_Tracks_View::ARG_PAGE ] = 'details';
			$words                             = __( 'Change the details', 'wpcredits-program-manager' );
		}

		return sprintf( ' <a href="%1$s">%2$s</a>', esc_url( WPCPM_Tracks_View::url( $at ) ), esc_html( WPCPM_Track_View::whole( $words ) ) );
	}

	/**
	 * What the press does, then the press. The form carries the copy its reader has read, and what was live then.
	 *
	 * @param int    $track The track.
	 * @param string $state The track's state.
	 * @return string Escaped markup.
	 */
	private static function press( int $track, string $state ): string {
		$button = array(
			'label'   => self::press_label( $state ),
			'side'    => 'front',
			'confirm' => self::students( $track ) > 0 ? self::question( $track ) : '',
		);

		$help = 'draft' === $state ? WPCPM_Guide_Jobs::link( 'track-new', self::press_label( $state ) ) : WPCPM_Guide_Jobs::link( 'track-change', self::press_label( $state ) );
		$says = trim( esc_html( self::consequence( $track ) ) . ' ' . $help );

		return WPCPM_UI::intro( '', '', '', $says ) . WPCPM_Track_View::form(
			WPCPM_Track_Builder::ACTION_PUBLISH,
			$track,
			WPCPM_Track_View::hidden( WPCPM_Track_Builder::FIELD_REVISION, WPCPM_Track_Store::revision( $track ) )
				. WPCPM_Track_View::hidden( WPCPM_Track_Builder::FIELD_LIVE, WPCPM_Track_Store::live_mark( $track ) )
				. WPCPM_UI::actions( array( WPCPM_UI::button( $button ) ) ),
			__( 'Publishing', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The words on the button that publishes.
	 *
	 * @param string $state The track's state.
	 * @return string
	 */
	public static function press_label( string $state ): string {
		return 'changed' === $state ? __( 'Publish the changes', 'wpcredits-program-manager' ) : __( 'Publish this track', 'wpcredits-program-manager' );
	}

	/**
	 * How many students are on a track now, the number the list shows.
	 *
	 * @param int $track The track.
	 * @return int
	 */
	public static function students( int $track ): int {
		return WPCPM_Track_Publish::students( (array) WPCPM_Track_Store::get( $track ) )['now'];
	}

	/**
	 * What publishing does, said before the press.
	 *
	 * @param int $track The track.
	 * @return string
	 */
	private static function consequence( int $track ): string {
		$students = self::students( $track );
		$status   = trim( (string) ( WPCPM_Track_Store::get( $track )['status'] ?? '' ) );
		$says     = array();

		if ( 'changed' !== WPCPM_Track_Store::state( $track ) ) {
			$says[] = __( 'Publishing makes this track live at once: students can be put on it. No email is sent.', 'wpcredits-program-manager' );

			if ( $students > 0 ) {
				/* translators: %s: how many students. */
				$says[] = sprintf( _n( '%s student is on it now and sees it on their Student Report Card at once.', '%s students are on it now and see it on their Student Report Card at once.', $students, 'wpcredits-program-manager' ), number_format_i18n( $students ) );
			}
		} elseif ( $students > 0 ) {
			$says[] = sprintf(
				/* translators: %s: how many students. */
				_n( '%s student is on this track. They and their mentor see the changes on the Student Report Card at once. Saved answers stay on their record. No email is sent.', '%s students are on this track. They and their mentors see the changes on the Student Report Card at once. Saved answers stay on their records. No email is sent.', $students, 'wpcredits-program-manager' ),
				number_format_i18n( $students )
			);
		} else {
			$says[] = __( 'No student is on this track now.', 'wpcredits-program-manager' );
		}

		if ( ! in_array( $status, (array) WPCPM_Settings::get()['student_statuses'], true ) ) {
			$says[] = __( 'From then on, its students count as current students.', 'wpcredits-program-manager' );
		}

		return implode( ' ', $says );
	}

	/**
	 * The question asked before a track with students on it is published.
	 *
	 * @param int $track The track.
	 * @return string
	 */
	public static function question( int $track ): string {
		/* translators: 1: the track's name, 2: what publishing does. */
		return sprintf( __( 'Publish %1$s? %2$s', 'wpcredits-program-manager' ), (string) ( WPCPM_Track_Store::get( $track )['label'] ?? '' ), self::consequence( $track ) );
	}

	/**
	 * What a track of the program's own needs before its first students, each thing with its state. A thing a track may do
	 * without says so, and does not keep the card: it goes once nothing is left to do. On a live track it is closed.
	 *
	 * @param int  $track The track.
	 * @param bool $live  Whether it is on the live site, where its email is.
	 * @return string Escaped markup; '' once nothing is left. The program's original tracks have a link that was saved for
	 *                another course on it, and nothing else.
	 */
	private static function needs( int $track, bool $live ): string {
		$draft  = (array) WPCPM_Track_Store::get( $track );
		$named  = (array) ( ( $live ? WPCPM_Track_Store::published( $track ) : null ) ?? $draft );
		$key    = (string) ( $named['key'] ?? '' );
		$first  = self::original( $track );
		$things = $first && WPCPM_Track_Invites::for_other_course( $track, $draft ) ? array( self::needs_invite( $track, $draft ) ) : array();
		$things = $first ? $things : array_filter(
			array(
				self::needs_questions( $track, $draft ),
				self::needs_hours( $track, $draft ),
				self::needs_invite( $track, $draft ),
				self::needs_welcome( $key, (string) ( $named['label'] ?? '' ), $live ),
				self::needs_certificate( $track, $live ),
			)
		);
		$left   = count( array_keys( array_column( $things, 'state' ), 'todo', true ) );

		if ( 0 === $left ) {
			return '';
		}

		$words = array(
			'done'     => __( 'Done', 'wpcredits-program-manager' ),
			'todo'     => __( 'To do', 'wpcredits-program-manager' ),
			'optional' => __( 'Optional', 'wpcredits-program-manager' ),
		);
		$card  = array(
			'id'     => 'wpcpm-track-needs',
			'title'  => __( 'What this track still needs', 'wpcredits-program-manager' ),
			'folds'  => $live,
			/* translators: %s: how many things are still to do. */
			'phrase' => sprintf( __( '%s to do', 'wpcredits-program-manager' ), number_format_i18n( $left ) ),
		);
		$rows  = '';

		foreach ( $things as $thing ) {
			$rows .= WPCPM_UI::row(
				array(
					'name'    => $thing['name'],
					'mark'    => ' ' . WPCPM_UI::state_tag( $thing['state'], $words[ $thing['state'] ] ),
					'level'   => 'h4',
					'facts'   => array( $thing['says'] ),
					'actions' => array_filter( array( $thing['link'] ?? '' ) ),
				)
			);
		}

		return WPCPM_UI::card_open( $card ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . $rows . WPCPM_UI::list_close() . WPCPM_UI::card_close( $live );
	}

	/**
	 * Whether a track asks anything on the Report form.
	 *
	 * @param int   $track The track.
	 * @param array $draft Its draft.
	 * @return array A thing of the card: name, state (`done`, `todo` or `optional`) and says; also link (escaped markup),
	 *               where there is one. The four below answer the same.
	 */
	private static function needs_questions( int $track, array $draft ): array {
		$count = count( array_diff_key( (array) ( $draft['questions'] ?? array() ), array( WPCPM_Track_Definition::HOURS_COLUMN => true ) ) );
		$thing = array(
			'name'  => __( 'Questions', 'wpcredits-program-manager' ),
			'state' => 'done',
			/* translators: %s: how many questions. */
			'says'  => sprintf( __( '%s on the Report form.', 'wpcredits-program-manager' ), number_format_i18n( $count ) ),
		);

		return $count > 0 ? $thing : array(
			'state' => 'todo',
			'says'  => __( 'None yet.', 'wpcredits-program-manager' ),
			'link'  => self::link( __( 'Add questions', 'wpcredits-program-manager' ), self::questions_of( $track, 'onboarding' ) ),
		) + $thing;
	}

	/**
	 * Whether a track has the box students log their hours in. It may do without one.
	 *
	 * @param int   $track The track.
	 * @param array $draft Its draft.
	 * @return array
	 */
	private static function needs_hours( int $track, array $draft ): array {
		$thing = array(
			'name'  => __( 'Hours box', 'wpcredits-program-manager' ),
			'state' => 'done',
			'says'  => __( 'Students log their hours on My programs.', 'wpcredits-program-manager' ),
		);

		return isset( $draft['questions'][ WPCPM_Track_Definition::HOURS_COLUMN ] ) ? $thing : array(
			'state' => 'optional',
			'says'  => __( 'None. Its students log no hours.', 'wpcredits-program-manager' ),
			'link'  => self::link( __( 'Add an hours box', 'wpcredits-program-manager' ), self::questions_of( $track, 'hours' ) ),
		) + $thing;
	}

	/**
	 * Whether the link students join the course with is set. Whoever holds it can join, so it is not printed.
	 *
	 * @param int   $track The track.
	 * @param array $draft Its draft.
	 * @return array Empty for a track without a course.
	 */
	private static function needs_invite( int $track, array $draft ): array {
		if ( '' === (string) ( $draft['course_url'] ?? '' ) ) {
			return array();
		}

		$thing = array(
			'name'  => __( 'Course invitation link', 'wpcredits-program-manager' ),
			'state' => 'done',
			'says'  => __( 'Set.', 'wpcredits-program-manager' ),
		);

		if ( WPCPM_Track_Invites::for_other_course( $track, $draft ) ) {
			return array(
				'state' => 'todo',
				'says'  => WPCPM_Track_Invites::other_sentence(),
				'link'  => self::link( __( 'Replace the link', 'wpcredits-program-manager' ), WPCPM_Tracks_View::page( $track ) . '#wpcpm-track-invite' ),
			) + $thing;
		}

		return '' !== WPCPM_Track_Invites::for_post( $track ) ? $thing : array(
			'state' => 'todo',
			'says'  => __( 'Not set. Students join this track\'s course group on Learn WordPress with it.', 'wpcredits-program-manager' ),
			'link'  => self::link( __( 'Set the link', 'wpcredits-program-manager' ), WPCPM_Tracks_View::page( $track ) . '#wpcpm-track-invite' ),
		) + $thing;
	}

	/**
	 * Whether somebody read and saved a track's welcome email, which waits for the track to be live.
	 *
	 * @param string $key   The track's key.
	 * @param string $label Its name.
	 * @param bool   $live  Whether it is on the live site.
	 * @return array
	 */
	private static function needs_welcome( string $key, string $label, bool $live ): array {
		$email = 'enrollment-welcome-' . $key;
		$thing = array(
			'name'  => __( 'Welcome email', 'wpcredits-program-manager' ),
			'state' => 'done',
			'says'  => __( 'Read and saved.', 'wpcredits-program-manager' ),
		);

		if ( ! $live ) {
			return array(
				'state' => 'todo',
				/* translators: %s: the track's name. */
				'says'  => sprintf( __( 'Once the track is live, read "Track welcome: %s, to the student" and save it.', 'wpcredits-program-manager' ), $label ),
			) + $thing;
		}

		return 0 !== WPCPM_Mail_Templates::saved_at( $email ) ? $thing : array(
			'state' => 'todo',
			/* translators: %s: the track's name. */
			'says'  => sprintf( __( 'Read "Track welcome: %s, to the student" and save it.', 'wpcredits-program-manager' ), $label ),
			'link'  => trim( WPCPM_Track_View::email_link( $email ) ),
		) + $thing;
	}

	/**
	 * How far a track's certificate is, in the words of the certificate on the track's own page, which knows it. It may do
	 * without one. Once all of it is set, what is left is to show the code to the students who had done it before. Its rule
	 * and its code are not printed.
	 *
	 * @param int  $track The track.
	 * @param bool $live  Whether it is on the live site, before which there is no certificate to set.
	 * @return array
	 */
	private static function needs_certificate( int $track, bool $live ): array {
		$thing = array(
			'name'  => __( 'Certificate', 'wpcredits-program-manager' ),
			'state' => 'done',
			'says'  => __( 'Set.', 'wpcredits-program-manager' ),
		);

		if ( ! $live ) {
			return array(
				'state' => 'optional',
				'says'  => WPCPM_Track_Certificate::says( 'draft' ),
			) + $thing;
		}

		$has   = WPCPM_Track_Certificate::of( $track );
		$state = WPCPM_Track_Certificate::state( $has );
		$lacks = 'optional' === $state ? array( 'none' ) : WPCPM_Track_Certificate::lacks( $has );
		$says  = array();
		$many  = 'done' === $state ? WPCPM_Track_Certificate::waiting( $has ) : 0;

		if ( $many > 0 ) {
			return array(
				'state' => 'todo',
				'says'  => WPCPM_Track_Certificate::waiting_words( $many ),
				'link'  => self::link( __( 'Show them the code', 'wpcredits-program-manager' ), WPCPM_Tracks_View::page( $track ) . '#' . WPCPM_Track_Certificate_View::ID ),
			) + $thing;
		}

		foreach ( $lacks as $what ) {
			$says[] = WPCPM_Track_Certificate::says( $what, $has );
		}

		// A question that only waits to be live is this page's to do, not the certificate's.
		$link = array( 'waits' ) === $lacks
			? self::link( self::press_label( WPCPM_Track_Store::state( $track ) ), WPCPM_Tracks_View::page( $track, 'publish' ) . '#wpcpm-track-pending' )
			: self::link( __( 'Set the certificate', 'wpcredits-program-manager' ), WPCPM_Tracks_View::page( $track ) . '#' . WPCPM_Track_Certificate_View::ID );

		return 'done' === $state ? $thing : array(
			'state' => $state,
			'says'  => implode( ' ', $says ),
			'link'  => $link,
		) + $thing;
	}

	/**
	 * A link to where a thing of the card is done.
	 *
	 * @param string $words   Its words.
	 * @param string $address Its address.
	 * @return string Escaped markup.
	 */
	private static function link( string $words, string $address ): string {
		return '<a href="' . esc_url( $address ) . '">' . esc_html( $words ) . '</a>';
	}

	/**
	 * The address of one part of a track's list of questions.
	 *
	 * @param int    $track The track.
	 * @param string $group The part.
	 * @return string
	 */
	private static function questions_of( int $track, string $group ): string {
		return WPCPM_Tracks_View::url(
			array(
				WPCPM_Tracks_View::ARG_TRACK => $track,
				WPCPM_Tracks_View::ARG_PAGE  => 'questions',
				WPCPM_Tracks_View::ARG_GROUP => $group,
			)
		);
	}

	/**
	 * Whether a press would take a track off the live site: it is live, it is not one of the program's four original
	 * tracks, and no student needs it. `WPCPM_Track_Publish::take_down()` decides again, and says why not.
	 *
	 * @param int $track The track.
	 * @return bool
	 */
	public static function can_take_off( int $track ): bool {
		return in_array( WPCPM_Track_Store::state( $track ), array( 'published', 'changed' ), true ) && ! self::original( $track ) && '' === self::needed_by( $track );
	}

	/**
	 * Why students keep a track on the live site, or '' when none does.
	 *
	 * @param int $track The track.
	 * @return string
	 */
	private static function needed_by( int $track ): string {
		return WPCPM_Track_Publish::needed_by( WPCPM_Track_Publish::students( (array) WPCPM_Track_Store::get( $track ) ) );
	}

	/**
	 * Whether a track is one of the four the program started with.
	 *
	 * @param int $track The track.
	 * @return bool
	 */
	private static function original( int $track ): bool {
		return WPCPM_Tracks::is_reserved( (string) ( WPCPM_Track_Store::get( $track )['status'] ?? '' ) );
	}

	/**
	 * Taking a live track off the site: a closed fold, or the one sentence of a track that always runs.
	 *
	 * @param int $track The track.
	 * @return string Escaped markup.
	 */
	private static function take_off( int $track ): string {
		if ( self::original( $track ) ) {
			return WPCPM_UI::intro( __( 'The program\'s original tracks always run: edit the track and publish the change instead.', 'wpcredits-program-manager' ), 'muted' );
		}

		$needed = self::needed_by( $track );
		$card   = array(
			'id'    => 'wpcpm-track-off',
			'title' => __( 'Take it off the live site', 'wpcredits-program-manager' ),
			'folds' => true,
		);

		$help   = ' ' . WPCPM_Guide_Jobs::link( 'track-off', $card['title'] );

		if ( '' !== $needed ) {
			$inner = WPCPM_UI::intro( '', '', '', trim( esc_html( $needed ) . $help ) );
		} else {
			$button = array(
				'label'   => __( 'Take it off the live site', 'wpcredits-program-manager' ),
				'kind'    => 'danger',
				'confirm' => self::take_off_question( $track ),
			);
			$inner  = WPCPM_UI::intro( '', '', '', trim( esc_html( self::take_off_sentence( $track ) ) . $help ) ) . WPCPM_UI::actions( array( WPCPM_Track_View::press( WPCPM_Track_Builder::ACTION_UNPUBLISH, $track, $button, WPCPM_Track_View::hidden( WPCPM_Track_Builder::FIELD_LIVE, WPCPM_Track_Store::live_mark( $track ) ) ) ) );
		}

		return WPCPM_UI::card_open( $card ) . $inner . WPCPM_UI::card_close( true );
	}

	/**
	 * What taking a track off the live site does, and how many students who wait for a decision it leaves without the
	 * track they asked for, or that their school chose.
	 *
	 * @param int $track The track.
	 * @return string
	 */
	private static function take_off_sentence( int $track ): string {
		$says    = __( 'Nobody can be put on this track until you publish it again. Its questions and history stay.', 'wpcredits-program-manager' );
		$waiting = WPCPM_Track_Publish::students( (array) WPCPM_Track_Store::get( $track ) )['waiting'];

		if ( $waiting > 0 ) {
			/* translators: %s: how many students. */
			$says .= ' ' . sprintf( _n( '%s student who waits for a decision asked for this track, or their school chose it.', '%s students who wait for a decision asked for this track, or their school chose it.', $waiting, 'wpcredits-program-manager' ), number_format_i18n( $waiting ) );
			$says .= ' ' . __( 'An Administrator picks another track when they enroll them.', 'wpcredits-program-manager' );
		}

		return $says;
	}

	/**
	 * The question asked before a track is taken off the live site.
	 *
	 * @param int $track The track.
	 * @return string
	 */
	public static function take_off_question( int $track ): string {
		/* translators: 1: the track's name, 2: what it does. */
		return sprintf( __( 'Take %1$s off the live site? %2$s', 'wpcredits-program-manager' ), (string) ( WPCPM_Track_Store::get( $track )['label'] ?? '' ), self::take_off_sentence( $track ) );
	}

	/**
	 * The last twenty saves, each with what it changed, and the publish log.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param int   $track The track.
	 * @param array $flash What the last press left.
	 */
	public static function render_history( array $frame, int $track, array $flash ): void {
		$history = WPCPM_Track_Builder::history( $track );

		WPCPM_Tracks_View::render_track_head( $frame, $track, 'history' );
		WPCPM_Tracks_View::render_message( $flash );

		echo self::saves( $history ) . self::log( $track, $history ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in saves() and log().
	}

	/**
	 * The saves, newest first.
	 *
	 * @param array $history `WPCPM_Track_Builder::history()`.
	 * @return string Escaped markup.
	 */
	private static function saves( array $history ): string {
		$title = __( 'Saves', 'wpcredits-program-manager' );
		$rows  = array();

		foreach ( $history['revisions'] as $save ) {
			$sentence = WPCPM_Track_History_Screen::save_sentence( $save );
			$rows[]   = array( $save, '' !== $sentence ? esc_html( $sentence ) : self::lines( WPCPM_Track_Changes::short_lines( $save['was'], $save['is'] ) ) );
		}

		$out = WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-track-saves',
				'title' => $title,
			)
		) . ( array() === $rows
			? WPCPM_UI::intro( WPCPM_Track_History_Screen::no_saves_sentence() )
			: self::table( $title, __( 'What changed', 'wpcredits-program-manager' ), $rows ) );

		foreach ( WPCPM_Track_History_Screen::kept_sentences( count( $rows ), $history['more'], $history['pruned'], $history['cap'] ) as $sentence ) {
			$out .= WPCPM_UI::intro( $sentence, 'muted' );
		}

		return $out . WPCPM_UI::card_close();
	}

	/**
	 * The publish log, newest first, twenty lines a page.
	 *
	 * @param int   $track   The track.
	 * @param array $history `WPCPM_Track_Builder::history()`.
	 * @return string Escaped markup.
	 */
	private static function log( int $track, array $history ): string {
		$title = __( 'Publish log', 'wpcredits-program-manager' );
		$out   = WPCPM_UI::card_open(
			array(
				'id'    => self::LOG,
				'title' => $title,
			)
		);

		if ( array() === $history['log'] ) {
			return $out . WPCPM_UI::intro( WPCPM_Track_History_Screen::no_log_sentence() ) . WPCPM_UI::card_close();
		}

		$at   = WPCPM_List_State::read( self::PREFIX, array( 'at' ), 'at', 'desc', null, get_current_user_id() );
		$page = WPCPM_List_State::slice( array_values( array_filter( $history['log'], 'is_array' ) ), $at );
		$rows = array();

		foreach ( $page['rows'] as $entry ) {
			$rows[] = array( $entry, esc_html( WPCPM_Track_History_Screen::what( $entry, $history['items'] ) ) );
		}

		$address = static function ( array $list_args ) use ( $track ): string {
			return WPCPM_List_State::address( WPCPM_Tracks_View::page( $track, 'history' ), $list_args ) . '#' . self::LOG;
		};

		return $out . self::table( $title, __( 'What happened', 'wpcredits-program-manager' ), $rows )
			. WPCPM_List_State::paging( __( 'Publish log, pages', 'wpcredits-program-manager' ), $at, $page, $address )
			. WPCPM_UI::card_close();
	}

	/**
	 * Rows of when and who, and what.
	 *
	 * @param string  $caption The table's name.
	 * @param string  $what    The second column's label.
	 * @param array[] $rows    Each the entry, with `at` and `by`, and its words as escaped markup.
	 * @return string Escaped markup.
	 */
	private static function table( string $caption, string $what, array $rows ): string {
		$when = array(
			'label'  => __( 'When and who', 'wpcredits-program-manager' ),
			'header' => 'row',
			'width'  => '18rem',
		);
		$what = array( 'label' => $what );
		$out  = WPCPM_UI::table_open( array( $when, $what ), array( 'caption' => $caption ) );

		foreach ( $rows as list( $entry, $words ) ) {
			$at   = (int) ( $entry['at'] ?? 0 );
			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $when, esc_html( WPCPM_Track_Builder_Screen::when_and_who( $at, (int) ( $entry['by'] ?? 0 ), WPCPM_Dates::moment( $at ) ) ) )
				. WPCPM_UI::cell( $what, $words )
				. WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}
}
