<?php
/**
 * A track's questions on the Administrator Dashboard's Track Builder: a group's list, and one question.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page Questions, one group at a time, and the page of one question, on the shared parts.
 *
 * It only prints: `WPCPM_Track_Builder` reads the track and `WPCPM_Track_Editor`'s handlers save it, as for the old screen
 * in wp-admin, with the same field names. A question's column is its key, letter for letter, so it goes through every
 * address and hidden field with nothing taken from it (`WPCPM_Tracks_View::url()`, `WPCPM_Track_View::hidden()`).
 */
final class WPCPM_Track_Questions_View {
	/** The script that moves a row in place; without it the same form posts and comes back to the row. */
	const SCRIPT = 'wpcpm-track-editor';

	/** What the script's own refusal looks like here: the dashboard's message, not wp-admin's notice. */
	const REFUSAL = 'wpcpm-dashboard__message wpcpm-dashboard__message--error is-error';

	/**
	 * A track's questions: the four groups as links, one group's rows, and the form that adds one.
	 *
	 * A group is one list without pages, the longest of thirty-odd rows, since a question could not be moved across a
	 * page's edge.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param int   $track The track.
	 * @param array $flash What the last press left; a refused Add's `question_values` are what its boxes held, and a refused
	 *                     move's `typed_beside` what they held when it was pressed.
	 */
	public static function render( array $frame, int $track, array $flash ): void {
		$form    = WPCPM_Track_Builder::form( $track );
		$asked   = WPCPM_Request::key( WPCPM_Tracks_View::ARG_GROUP );
		$group   = in_array( $asked, WPCPM_Track_Definition::GROUPS, true ) ? $asked : WPCPM_Tracks_View::FIRST_GROUP;
		$lessons = isset( $form['lessons'][ $group ] ) && is_array( $form['lessons'][ $group ] ) ? $form['lessons'][ $group ] : array();

		wp_enqueue_script( self::SCRIPT, WPCPM_PLUGIN_URL . 'assets/js/track-editor.js', array(), WPCPM_VERSION, true );

		$typed = is_array( $flash['question_values'] ?? null ) ? $flash['question_values'] : array();
		$moved = (string) ( $flash['row'] ?? '' );
		$here  = isset( $form['questions'][ $moved ]['group'] ) && $group === $form['questions'][ $moved ]['group'];

		WPCPM_Tracks_View::render_track_head( $frame, $track, 'questions' );

		// Where the person lands says what happened: the row of a question, the form that adds one, or the top of the page.
		if ( ! $here && array() === $typed && empty( $flash['at_add'] ) ) {
			WPCPM_Tracks_View::render_message( $flash );
		}

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in the functions named.
		echo self::groups( $track, $form['questions'], $group );

		if ( '' !== $form['learn'] ) {
			echo WPCPM_UI::intro( self::unread_sentence( $form['learn'] ), 'muted' );
		}

		// Total hours holds the hours box alone, so the form that adds a question is there only to give back what was typed.
		$beside = array() === $typed && is_array( $flash['typed_beside'] ?? null ) ? $flash['typed_beside'] : array();
		$typed  = $typed + $beside;
		$adds   = 'hours' !== $group || ! empty( $typed['whole'] );
		$boxed  = $adds || isset( $form['questions'][ WPCPM_Track_Definition::HOURS_COLUMN ] );

		// Without the hours box its card says so, and a list that is empty adds nothing to that.
		if ( $boxed || array() !== self::of_group( $form['questions'], $group ) ) {
			echo self::explained( $form, $group ) . self::head( $form, $group, $adds );
			echo '<div class="wpcpm-questions" data-wpcpm-refusal="' . esc_attr( self::REFUSAL ) . '">' . self::rows( $form, $group, $here ? $moved : '', $flash, $adds ) . '</div>';
		}

		if ( ! $boxed ) {
			echo self::hours_box( $track, array() === $beside ? $typed : array(), $flash );
		}

		if ( $adds ) {
			echo self::add( $form, $group, $lessons, $form['other_lessons'], $typed, array() === $beside ? $flash : array() );
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The four groups as links, each with how many questions it holds.
	 *
	 * @param int    $track     The track.
	 * @param array  $questions Its questions, by column.
	 * @param string $current   The group shown.
	 * @return string Escaped markup.
	 */
	private static function groups( int $track, array $questions, string $current ): string {
		$counts = array_count_values( array_filter( array_column( $questions, 'group' ), 'is_string' ) );
		$items  = array();

		foreach ( WPCPM_Track_Editor_Screen::groups() as $group => $label ) {
			$items[] = array(
				'key'     => $group,
				'label'   => $label,
				'count'   => $counts[ $group ] ?? 0,
				'href'    => self::group_url( $track, $group ),
				'current' => $group === $current,
			);
		}

		return WPCPM_UI::filter(
			array(
				'label' => __( 'Groups of questions', 'wpcredits-program-manager' ),
				'items' => $items,
			)
		);
	}

	/**
	 * The questions of one group.
	 *
	 * @param array  $questions The track's questions, by column.
	 * @param string $group     The group.
	 * @return array[]
	 */
	private static function of_group( array $questions, string $group ): array {
		return array_filter(
			$questions,
			static function ( $spec ) use ( $group ): bool {
				return is_array( $spec ) && isset( $spec['group'] ) && $group === $spec['group'];
			}
		);
	}

	/**
	 * What the list shows, over it: that a heading is a row of the student's form, and what Shared means, each where it is so.
	 *
	 * @param array  $form  `WPCPM_Track_Builder::form()`.
	 * @param string $group The group.
	 * @return string Escaped markup; '' when nothing in the group needs a word.
	 */
	private static function explained( array $form, string $group ): string {
		$under  = array_intersect_key( WPCPM_Track_Headings::under( $form ), self::of_group( $form['questions'], $group ) );
		$bare   = array_filter(
			$under,
			static function ( array $place ): bool {
				return '' === $place['words'];
			}
		);
		$shared = array();
		$rows   = array();

		foreach ( array_keys( self::of_group( $form['questions'], $group ) ) as $column ) {
			if ( array() !== WPCPM_Track_Questions::owners( (string) $column, $form['others'] ) ) {
				$shared[] = (string) $column;
			}
		}

		if ( count( $bare ) < count( $under ) ) {
			$rows[] = __( 'Each heading is one row of the student\'s form.', 'wpcredits-program-manager' );
		}

		// The hours box is in no row: it stands over the form.
		if ( array() !== $bare && 'hours' !== $group ) {
			$rows[] = __( 'A question with no heading above it is a row of its own.', 'wpcredits-program-manager' );
		}

		$means = array() === $shared ? '' : __( 'Shared: other tracks ask this question too. A change here changes this track only.', 'wpcredits-program-manager' ) . ' ' . self::exception_sentence( $shared );

		return ( array() === $rows ? '' : WPCPM_UI::intro( implode( ' ', $rows ), 'muted' ) ) . ( '' === $means ? '' : WPCPM_UI::intro( trim( $means ), 'muted' ) );
	}

	/**
	 * What a change of a shared question does reach beyond its track: the Semester Report has one track's words for the links
	 * to the posts of every student (`WPCPM_Semester_Report::link_labels()`).
	 *
	 * @param string[] $columns The shared questions' columns.
	 * @return string '' when none of them is one of those.
	 */
	public static function exception_sentence( array $columns ): string {
		if ( ! class_exists( 'WPCPM_Semester_Report' ) || array() === array_intersect( WPCPM_Semester_Report::LINK_FIELDS, $columns ) ) {
			return '';
		}

		return __( 'One exception: the Semester Report names the links to students\' posts in one track\'s words, whatever the student\'s track.', 'wpcredits-program-manager' );
	}

	/**
	 * The line over the rows: how many there are, and the way to the form that adds one, which stands under a list that may be
	 * long.
	 *
	 * @param array  $form  `WPCPM_Track_Builder::form()`.
	 * @param string $group The group.
	 * @param bool   $adds  Whether the form is on the page.
	 * @return string Escaped markup.
	 */
	private static function head( array $form, string $group, bool $adds ): string {
		$count = count( self::of_group( $form['questions'], $group ) );
		$add   = array(
			'label' => __( 'Add a question', 'wpcredits-program-manager' ),
			'kind'  => 'quiet',
			'href'  => '#wpcpm-questions-add-' . $group,
			'side'  => 'front',
		);

		return WPCPM_UI::list_head(
			/* translators: %s: a number of questions. */
			sprintf( _n( '%s question', '%s questions', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) ),
			$adds ? WPCPM_UI::button( $add ) : ''
		);
	}

	/**
	 * The rows of one group, in the order a student reads them, each heading on a line of its own before its questions.
	 *
	 * @param array  $form  `WPCPM_Track_Builder::form()`.
	 * @param string $group The group.
	 * @param string $moved The column of the question the last press was about, or ''.
	 * @param array  $flash What that press left, said in its row.
	 * @param bool   $adds  Whether the form that adds a question is on the page.
	 * @return string Escaped markup.
	 */
	private static function rows( array $form, string $group, string $moved, array $flash, bool $adds ): string {
		$questions = self::of_group( $form['questions'], $group );

		if ( array() === $questions ) {
			return WPCPM_UI::list_empty( __( 'No questions in this group.', 'wpcredits-program-manager' ) );
		}

		$columns = array(
			'words'   => array(
				'label'  => __( 'Question', 'wpcredits-program-manager' ),
				'header' => 'row',
			),
			'control' => array( 'label' => WPCPM_Track_Editor_Screen::property_labels()['type'] ),
			'acts'    => array( 'kind' => 'action' ),
		);
		$groups  = WPCPM_Track_Editor_Screen::groups();
		$under   = WPCPM_Track_Headings::under( $form );
		$order   = array_map( 'strval', array_keys( $questions ) );
		$last    = count( $order ) - 1;
		$out     = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => $groups[ $group ] ) );

		foreach ( $order as $at => $column ) {
			$spec  = $questions[ $column ];
			$words = (string) ( $spec['label'] ?? '' );
			$type  = (string) ( $spec['type'] ?? '' );
			$name  = '<span class="wpcpm-question__words">' . esc_html( $words ) . '</span>' . ( '' !== $moved && $moved === $column ? self::said( $flash ) : '' );
			$tags  = array_merge( array( esc_html( WPCPM_Track_Editor_Screen::controls()[ $type ] ?? $type ) ), self::tags( $spec, WPCPM_Track_Questions::owners( $column, $form['others'] ) ) );
			$edit  = WPCPM_UI::button(
				array(
					'label'   => __( 'Edit', 'wpcredits-program-manager' ),
					'kind'    => 'quiet',
					'context' => $words,
					'href'    => self::question_url( (int) $form['id'], $column ),
					'side'    => 'front',
				)
			);

			$leads = isset( $under[ $column ] ) && $under[ $column ]['first'] === $column ? $under[ $column ]['words'] : '';

			$out .= self::heading( (int) $form['id'], $group, $column, $spec, $leads, $adds ) . WPCPM_UI::row_open(
				array(
					'id'    => WPCPM_Tracks_View::row_id( $column ),
					'class' => 'wpcpm-question',
					'data'  => array(
						'wpcpm-column' => WPCPM_Track_View::whole( $column ),
						'wpcpm-group'  => $group,
					),
				)
			)
				. WPCPM_UI::cell( $columns['words'], $name )
				. WPCPM_UI::cell( $columns['control'], '<span class="wpcpm-question__marks">' . implode( ' ', $tags ) . '</span>' )
				. WPCPM_UI::cell( $columns['acts'], '<span class="wpcpm-question__acts">' . self::mover( $form, $group, $column, $words, 0 === $at, $last === $at ) . ' ' . $edit . '</span>' )
				. WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * The line of a heading, before the question that carries it, with the way to add one under it.
	 *
	 * A subheading that the question before has too starts no row, so its line is there but not shown: the script shows it
	 * when a move takes the questions apart, and hides it when one brings them together.
	 *
	 * @param int    $track  The track.
	 * @param string $group  The group.
	 * @param string $column The column of the question that carries it.
	 * @param array  $spec   That question.
	 * @param string $words  The words of the row it starts; '' when it starts none.
	 * @param bool   $adds   Whether the form that adds a question is on the page.
	 * @return string Escaped markup; '' for a question that carries no heading.
	 */
	private static function heading( int $track, string $group, string $column, array $spec, string $words, bool $adds ): string {
		$subgroup = empty( $spec['subgroup'] ) ? '' : (string) $spec['subgroup'];
		$shown    = '' !== $words;
		$words    = $shown ? $words : $subgroup;

		if ( '' === $words ) {
			return '';
		}

		$add = array(
			'label'   => __( 'Add a question here', 'wpcredits-program-manager' ),
			'kind'    => 'quiet',
			/* translators: %s: a heading's words. It follows "Add a question here" for a screen reader. */
			'context' => sprintf( __( 'under %s', 'wpcredits-program-manager' ), $words ),
			'href'    => WPCPM_Tracks_View::url( array( WPCPM_Tracks_View::ARG_PLACE => WPCPM_Track_Place::under( $column ) ) + WPCPM_Tracks_View::group_at( $track, $group, 'wpcpm-questions-add-' . $group ) ),
			'side'    => 'front',
		);
		$row = array(
			'id'    => WPCPM_Tracks_View::heading_id( $column ),
			'class' => 'wpcpm-questions__heading',
			'data'  => array(
				'wpcpm-lead'     => empty( $spec['lead'] ) ? '' : '1',
				'wpcpm-subgroup' => WPCPM_Track_View::whole( $subgroup ),
			),
		);

		$open = WPCPM_UI::row_open( $row );

		return ( $shown ? $open : substr( $open, 0, -1 ) . ' hidden>' )
			. WPCPM_UI::cell( array( 'header' => 'row' ), esc_html( $words ) )
			. WPCPM_UI::cell( array(), esc_html__( 'One row', 'wpcredits-program-manager' ) )
			. WPCPM_UI::cell( array( 'kind' => 'action' ), $adds ? WPCPM_UI::button( $add ) : '' )
			. WPCPM_UI::row_close();
	}

	/**
	 * What the last press left, for the place it was about.
	 *
	 * @param array $flash The outcome.
	 * @return string Escaped markup.
	 */
	private static function said( array $flash ): string {
		ob_start();
		WPCPM_Tracks_View::render_message( $flash );

		return (string) ob_get_clean();
	}

	/**
	 * What a row marks: that a student must answer, and that other tracks ask the question too. That a published question's
	 * name and kind of answer are fixed stands on its own page: nearly every row would say it.
	 *
	 * @param array   $spec   The question.
	 * @param array[] $owners The other tracks that ask on its column, `WPCPM_Track_Questions::owners()`.
	 * @return string[] Escaped markup.
	 */
	public static function tags( array $spec, array $owners ): array {
		$tags = array();

		if ( ! empty( $spec['required'] ) ) {
			$tags[] = WPCPM_UI::tag( __( 'Required', 'wpcredits-program-manager' ) );
		}

		if ( array() !== $owners ) {
			$tags[] = WPCPM_UI::tag( __( 'Shared', 'wpcredits-program-manager' ), '', WPCPM_Track_Editor_Screen::shared_sentence( $owners ) );
		}

		return $tags;
	}

	/**
	 * The two arrows of a row, one form: the script moves the row at once and sends it, and without the script it posts and
	 * comes back to the row. The way out of the group is off at each end, where the arrow is not drawn and leaves its place.
	 *
	 * It carries the revision the page was drawn with, so that a press on an older page is refused: the order it shows is not
	 * the one that is kept.
	 *
	 * @param array  $form   `WPCPM_Track_Builder::form()`.
	 * @param string $group  The group.
	 * @param string $column The question's column.
	 * @param string $words  Its words, for a screen reader: each row has the same two arrows.
	 * @param bool   $first  Whether it is the group's first.
	 * @param bool   $last   Whether it is the group's last.
	 * @return string Escaped markup.
	 */
	private static function mover( array $form, string $group, string $column, string $words, bool $first, bool $last ): string {
		$words  = WPCPM_Track_View::whole( $words );
		$arrows = array(
			/* translators: %s: a question's words. */
			'up'   => array( sprintf( __( 'Move %s up', 'wpcredits-program-manager' ), $words ), __( 'Moved up.', 'wpcredits-program-manager' ), '&uarr;', $first ),
			/* translators: %s: a question's words. */
			'down' => array( sprintf( __( 'Move %s down', 'wpcredits-program-manager' ), $words ), __( 'Moved down.', 'wpcredits-program-manager' ), '&darr;', $last ),
		);
		$inner  = WPCPM_Track_View::hidden( 'wpcpm_question', $column ) . WPCPM_Track_View::hidden( 'wpcpm_group', $group )
			. WPCPM_Track_View::hidden( WPCPM_Track_Builder::FIELD_REVISION, (string) $form['revision'] );

		foreach ( $arrows as $way => $arrow ) {
			$inner .= sprintf(
				'<button type="submit" class="wpcpm-btn wpcpm-btn--quiet wpcpm-question__move wpcpm-question__move--%1$s" name="wpcpm_direction" value="%1$s" aria-label="%2$s" data-wpcpm-moved="%3$s"%5$s>%4$s</button> ',
				$way,
				esc_attr( $arrow[0] ),
				esc_attr( $arrow[1] ),
				$arrow[2],
				$arrow[3] ? ' disabled' : ''
			);
		}

		// Firefox would put a revision the script wrote back into its field when the page is loaded anew.
		$says = ' class="wpcpm-question__mover" autocomplete="off" data-wpcpm-refused="' . esc_attr__( 'The move was not saved. The question is back where it was.', 'wpcredits-program-manager' ) . '" data-wpcpm-unsent="' . esc_attr__( 'The move could not be sent. The questions are back in the order last saved.', 'wpcredits-program-manager' ) . '"';

		return WPCPM_Track_View::form( WPCPM_Track_Editor::ACTION_MOVE, (int) $form['id'], trim( $inner ), '', $says );
	}

	/**
	 * Add the hours box, while the track has none: one sentence and the button.
	 *
	 * @param int   $track The track.
	 * @param array $typed Not empty when a press on the button was refused.
	 * @param array $flash Why it was.
	 * @return string Escaped markup.
	 */
	private static function hours_box( int $track, array $typed, array $flash ): string {
		$card = array(
			'id'    => 'wpcpm-questions-add-hours',
			'title' => __( 'The hours box', 'wpcredits-program-manager' ),
		);
		$add  = array(
			'label' => __( 'Add the hours box', 'wpcredits-program-manager' ),
			'side'  => 'front',
		);

		return WPCPM_UI::card_open( $card )
			. ( array() === $typed ? '' : self::said( $flash ) )
			. WPCPM_UI::intro( __( 'This track has no hours box yet: the box where a student writes how many hours they have logged so far.', 'wpcredits-program-manager' ) )
			. WPCPM_Track_View::form( WPCPM_Track_Editor::ACTION_ADD, $track, WPCPM_Track_View::hidden( WPCPM_Track_Names::FIELD_HOURS, '1' ) . WPCPM_UI::actions( array( WPCPM_UI::button( $add ) ) ), __( 'Adding', 'wpcredits-program-manager' ) )
			. WPCPM_UI::card_close();
	}

	/**
	 * Add a question, at the end of the group unless another place is chosen, and the course's lessons nobody asks about yet,
	 * each with the way to ask.
	 *
	 * @param array   $form    `WPCPM_Track_Builder::form()`.
	 * @param string  $group   The group.
	 * @param array[] $lessons The lessons of the course's module of that name.
	 * @param array[] $others  Those of the modules that are no group's.
	 * @param array   $typed   What a refused Add held.
	 * @param array   $flash   Why it was refused, or that the question before it was saved.
	 * @return string Escaped markup.
	 */
	private static function add( array $form, string $group, array $lessons, array $others, array $typed, array $flash ): string {
		$track = (int) $form['id'];
		$card  = array(
			'id'    => 'wpcpm-questions-add-' . $group,
			'title' => __( 'Add a question', 'wpcredits-program-manager' ),
		);

		// Somebody's typing for a question that was gone when they saved it: every box, not the four.
		if ( ! empty( $typed['whole'] ) ) {
			return WPCPM_UI::card_open( $card ) . WPCPM_Track_Question_Form::again( $track, $typed, $flash ) . WPCPM_UI::card_close();
		}

		$labels   = WPCPM_Track_Editor_Screen::property_labels();
		$problems = is_array( $flash['problems'] ?? null ) ? array_filter( $flash['problems'], 'is_string' ) : array();
		$boxes    = array(
			'label'  => array(
				'id'    => 'wpcpm_add_label',
				'label' => $labels['label'],
			),
			'type'   => array(
				'id'    => 'wpcpm_add_type',
				'label' => $labels['type'],
			),
			'group'  => array(
				'id'    => 'wpcpm_add_place',
				'label' => __( 'Its place in the form', 'wpcredits-program-manager' ),
			),
			'column' => array(
				'id'    => 'wpcpm_add_column',
				'label' => WPCPM_Track_Editor_Screen::column_label(),
			),
		);
		$refused  = '';
		$every    = array_merge( $lessons, $others );

		if ( array() !== $every ) {
			$boxes['learn_lesson_id'] = array(
				'id'    => 'wpcpm_add_lesson',
				'label' => __( 'Under lesson', 'wpcredits-program-manager' ),
			);
		}

		if ( array() !== $typed || ! empty( $flash['at_add'] ) ) {
			$refused = array() === $problems ? self::said( $flash ) : WPCPM_Form_Errors::summary( $problems, $boxes );
		}

		$fields = array(
			WPCPM_UI::field(
				array(
					'id'    => 'wpcpm_add_label',
					'name'  => 'wpcpm_label',
					'label' => $labels['label'],
					'value' => WPCPM_Track_View::whole( (string) ( $typed['label'] ?? '' ) ),
					'need'  => 'required',
					'problem' => $problems['label'] ?? '',
				)
			),
			WPCPM_UI::field(
				array(
					'id'      => 'wpcpm_add_type',
					'name'    => 'wpcpm_type',
					'label'   => $labels['type'],
					'type'    => 'select',
					'options' => WPCPM_Track_Editor_Screen::controls(),
					'value'   => (string) ( $typed['type'] ?? '' ),
					'problem' => $problems['type'] ?? '',
				)
			),
			self::place( $form['questions'], $group, $typed, $boxes['group'] + array( 'problem' => $problems['group'] ?? '' ) ),
		);

		if ( array() !== $every ) {
			$choices = array( 0 => __( 'None', 'wpcredits-program-manager' ) ) + array_column( $lessons, 'title', 'id' );

			if ( array() !== $others ) {
				$choices['others'] = array(
					'label'   => self::others_label(),
					'options' => array_column( $others, 'title', 'id' ),
				);
			}

			$fields[] = WPCPM_UI::field(
				array(
					'id'      => 'wpcpm_add_lesson',
					'name'    => 'wpcpm_lesson',
					'label'   => __( 'Under lesson', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'options' => $choices,
					// The one a refused Add held, else the one the link named.
					'value'   => (string) ( $typed['lesson'] ?? WPCPM_Request::id( WPCPM_Tracks_View::ARG_LESSON ) ),
					'hint'    => array() === array_intersect( self::asked( self::of_group( $form['questions'], $group ) ), array_map( 'intval', array_column( $every, 'id' ) ) ) ? '' : __( 'Under a lesson that has a question already, it goes after the last of them, unless you choose another place.', 'wpcredits-program-manager' ),
					'problem' => $problems['learn_lesson_id'] ?? '',
				)
			);
		}

		$save  = array(
			'label' => __( 'Add the question', 'wpcredits-program-manager' ),
			'side'  => 'front',
		);
		$name  = array(
			'id'      => 'wpcpm_add_column',
			'name'    => 'wpcpm_column',
			'label'   => $boxes['column']['label'],
			'value'   => WPCPM_Track_View::whole( (string) ( $typed['column'] ?? '' ) ),
			'hint'    => self::name_hint(),
			'problem' => $problems['column'] ?? '',
		);
		$more  = array(
			'id'     => 'wpcpm-questions-add-more',
			'title'  => __( 'More settings', 'wpcredits-program-manager' ),
			'second' => __( 'The name its answers are kept under', 'wpcredits-program-manager' ),
			'open'   => '' !== $name['value'] || '' !== $name['problem'],
		);
		$inner = WPCPM_Track_View::hidden( 'wpcpm_group', $group ) . self::told( $typed ) . WPCPM_UI::columns( $fields )
			. WPCPM_UI::inner_open( $more ) . WPCPM_UI::field( $name ) . WPCPM_UI::inner_close()
			. WPCPM_UI::actions( array( WPCPM_UI::button( $save ) ), __( 'Its own page opens next, for everything else it can say.', 'wpcredits-program-manager' ) );

		return WPCPM_UI::card_open( $card ) . $refused . WPCPM_Track_View::form( WPCPM_Track_Editor::ACTION_ADD, $track, $inner, __( 'Adding', 'wpcredits-program-manager' ) )
			. self::lessons( $track, $group, $lessons, $others, $form['questions'] )
			. WPCPM_UI::card_close();
	}

	/**
	 * The list of places on the form that adds a question: the end of the group is chosen, unless a refused Add held another
	 * one or the address names one.
	 *
	 * @param array  $questions The track's questions, by column.
	 * @param string $group     The group shown.
	 * @param array  $typed     What a refused Add held.
	 * @param array  $about     The field's id and label, and why it was refused.
	 * @return string Escaped markup.
	 */
	private static function place( array $questions, string $group, array $typed, array $about ): string {
		$end    = WPCPM_Track_Place::end( $questions, $group );
		$chosen = array() === $typed ? WPCPM_Track_Place::behind( $questions, WPCPM_Request::key( WPCPM_Tracks_View::ARG_PLACE ) ) : (string) ( $typed['place'] ?? '' );
		$left   = null === WPCPM_Track_Place::at( $questions, $chosen );

		return WPCPM_UI::field(
			$about + array(
				'name'    => WPCPM_Track_Place::FIELD,
				'type'    => 'select',
				'options' => WPCPM_Track_Place::options( $questions, WPCPM_Track_Editor_Screen::groups_for( '' ) ),
				'value'   => $left ? $end : $chosen,
			)
		) . '<input type="hidden" id="wpcpm_add_place_drawn" name="' . esc_attr( WPCPM_Track_Place::FIELD_DRAWN ) . '" value="' . esc_attr( $left ? $end : '' ) . '" />';
	}

	/**
	 * The lessons the track's questions report on.
	 *
	 * @param array $questions The track's questions.
	 * @return int[]
	 */
	private static function asked( array $questions ): array {
		return array_map( 'intval', array_column( $questions, 'learn_lesson_id' ) );
	}

	/**
	 * What the lessons of the modules that are no group's are called.
	 *
	 * @return string
	 */
	public static function others_label(): string {
		return __( 'Other lessons of the course', 'wpcredits-program-manager' );
	}

	/**
	 * The closed fold with the lessons that no question reports on: those of the group's module, then those of the modules
	 * that are no group's.
	 *
	 * @param int     $track     The track.
	 * @param string  $group     The group.
	 * @param array[] $lessons   The module's lessons.
	 * @param array[] $others    The lessons of the modules that are no group's.
	 * @param array   $questions The track's questions.
	 * @return string Escaped markup; '' when each lesson has a question.
	 */
	private static function lessons( int $track, string $group, array $lessons, array $others, array $questions ): string {
		$asked  = self::asked( $questions );
		$unasked = static function ( array $lesson ) use ( $asked ): bool {
			return ! in_array( (int) $lesson['id'], $asked, true );
		};
		$open   = array_filter( $lessons, $unasked );
		$more   = array_filter( $others, $unasked );
		$all    = count( $lessons ) + count( $others );
		$left   = count( $open ) + count( $more );

		if ( 0 === $left ) {
			return '';
		}

		$fold = array(
			'id'     => 'wpcpm-questions-lessons',
			'title'  => __( 'Lessons with no question yet', 'wpcredits-program-manager' ),
			/* translators: %s: a number of lessons. */
			'second' => sprintf( _n( '%s lesson', '%s lessons', $left, 'wpcredits-program-manager' ), number_format_i18n( $left ) ),
		);

		return WPCPM_UI::inner_open( $fold ) . WPCPM_UI::intro( WPCPM_Track_Editor_Screen::lessons_sentence( $all - $left, $all ) )
			. self::lesson_rows( $track, $group, $open )
			. ( array() === $more ? '' : WPCPM_UI::heading( self::others_label() ) . self::lesson_rows( $track, $group, $more ) )
			. WPCPM_UI::inner_close();
	}

	/**
	 * Lessons as a list, each with the way to ask about it.
	 *
	 * @param int     $track   The track.
	 * @param string  $group   The group a question would be added to.
	 * @param array[] $lessons The lessons.
	 * @return string Escaped markup; '' for none.
	 */
	private static function lesson_rows( int $track, string $group, array $lessons ): string {
		$rows = '';

		foreach ( $lessons as $lesson ) {
			$ask   = WPCPM_UI::button(
				array(
					'label'   => __( 'Add a question', 'wpcredits-program-manager' ),
					'kind'    => 'quiet',
					/* translators: %s: a lesson's title. It follows "Add a question" for a screen reader. */
					'context' => sprintf( __( 'about %s', 'wpcredits-program-manager' ), (string) $lesson['title'] ),
					'href'    => self::group_url( $track, $group, (int) $lesson['id'] ),
					'side'    => 'front',
				)
			);
			$rows .= WPCPM_UI::row(
				array(
					'name'    => (string) $lesson['title'],
					'actions' => array( $ask ),
				)
			);
		}

		return '' === $rows ? '' : WPCPM_UI::list_open() . $rows . WPCPM_UI::list_close();
	}

	/*
	 * Where things are
	 * --------------------------------------------------------------------
	 */

	/**
	 * A group's address, and with a lesson the form that adds a question under it.
	 *
	 * @param int    $track  The track.
	 * @param string $group  The group.
	 * @param int    $lesson The lesson to choose there; 0 for none.
	 * @return string
	 */
	private static function group_url( int $track, string $group, int $lesson = 0 ): string {
		return WPCPM_Tracks_View::url( $lesson > 0 ? array( WPCPM_Tracks_View::ARG_LESSON => $lesson ) + WPCPM_Tracks_View::group_at( $track, $group, 'wpcpm-questions-add-' . $group ) : WPCPM_Tracks_View::group_at( $track, $group ) );
	}

	/**
	 * A question's address.
	 *
	 * @param int    $track  The track.
	 * @param string $column Its column.
	 * @return string
	 */
	private static function question_url( int $track, string $column ): string {
		return WPCPM_Tracks_View::url(
			array(
				WPCPM_Tracks_View::ARG_TRACK    => $track,
				WPCPM_Tracks_View::ARG_QUESTION => $column,
			)
		);
	}

	/**
	 * What the box for a question's name says of it.
	 *
	 * @return string
	 */
	public static function name_hint(): string {
		return __( 'Leave it empty and the site makes the name from the question\'s words. It is fixed once the track is published.', 'wpcredits-program-manager' );
	}

	/**
	 * The name of which a refused form said that other tracks use it, so that the same press again keeps it.
	 *
	 * @param array $typed What the form held.
	 * @return string Escaped markup; '' when it said nothing.
	 */
	public static function told( array $typed ): string {
		$name = (string) ( $typed['told'] ?? '' );

		return '' === $name ? '' : WPCPM_Track_View::hidden( WPCPM_Track_Names::FIELD_TOLD, $name );
	}

	/**
	 * Why the course's lessons are not offered.
	 *
	 * @param string $why What Learn answered.
	 * @return string
	 */
	public static function unread_sentence( string $why ): string {
		/* translators: %s: why Learn could not be read. */
		return sprintf( __( 'The lessons of the course could not be read from Learn: %s', 'wpcredits-program-manager' ), $why );
	}
}
