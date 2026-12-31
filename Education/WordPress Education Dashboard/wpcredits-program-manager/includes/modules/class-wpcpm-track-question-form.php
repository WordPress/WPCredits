<?php
/**
 * One question of a track on the Administrator Dashboard's Track Builder.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page of one question: everything it says in one form with one Save, and Remove apart from it.
 *
 * It only prints: `WPCPM_Track_Builder::question_form()` reads the question and `WPCPM_Track_Editor` saves it, as for the old
 * screen in wp-admin, with the same field names. Every box of the question's control is in the form and is posted, folded or
 * not, since the handler reads a missing tick as off and drops a missing text.
 */
final class WPCPM_Track_Question_Form {
	/** What is rarely needed: closed until one of these holds a value or a problem. */
	const FOLDED = array( 'subgroup', 'note', 'row', 'stack', 'why' );

	/** The boxes that come with one control: a published question draws them as stored, whatever was typed. */
	const OF_CONTROL = array( 'min', 'max', 'step', 'maxlength', 'mono', 'options', 'read_only' );

	/**
	 * The page.
	 *
	 * @param array $frame As `WPCPM_Tracks_View::render()` takes it.
	 * @param array $form  `WPCPM_Track_Builder::question_form()`.
	 * @param array $flash What the last press left; a refusal's `question_values` are what the boxes held.
	 */
	public static function render( array $frame, array $form, array $flash ): void {
		$typed    = is_array( $flash['question_values'] ?? null ) ? $flash['question_values'] : array();
		$problems = is_array( $flash['problems'] ?? null ) ? array_filter( $flash['problems'], 'is_string' ) : array();
		$values   = self::values( $form, $typed );
		$values  += array( 'added' => ! empty( $flash['added'] ) );
		$track    = (int) $form['track'];
		$column   = (string) $form['column'];
		$stored   = $form['question'];
		$group    = (string) ( $stored['group'] ?? '' );
		$words    = (string) ( $stored['label'] ?? '' );

		$back = sprintf( '<a href="%1$s">%2$s</a>', esc_url( WPCPM_Tracks_View::url( WPCPM_Tracks_View::group_at( $track, $group, WPCPM_Tracks_View::row_id( $column ) ) ) ), esc_html__( 'Back to Questions', 'wpcredits-program-manager' ) );
		$lede = sprintf(
			/* translators: 1: a track's name, 2: one of its groups of questions, such as Onboarding. */
			__( 'A question of %1$s, in %2$s.', 'wpcredits-program-manager' ),
			(string) $form['label'],
			WPCPM_Track_Editor_Screen::groups()[ $group ] ?? $group
		);
		$tags = WPCPM_Track_Questions_View::tags( $stored, $form['owners'] );

		WPCPM_Tracks_View::render_head( $frame, $words, $lede, '', implode( ' ', array_merge( $tags, array( $back ) ) ) );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in the functions named.
		echo self::refusal( $track, $flash, $problems );
		echo WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-question-form',
				'title' => __( 'Change the question', 'wpcredits-program-manager' ),
			)
		) . WPCPM_Track_View::form( WPCPM_Track_Editor::ACTION_SAVE, $track, self::fields( $form, $values, $problems ) ) . WPCPM_UI::card_close();
		echo self::remove( $form );
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The same boxes in Add a question, with what somebody typed into a question that was gone when they saved it.
	 *
	 * @param int   $track The track.
	 * @param array $typed What was typed, the question's properties and its `column`.
	 * @param array $flash What the last press left.
	 * @return string Escaped markup, for the card of the form that adds a question.
	 */
	public static function again( int $track, array $typed, array $flash ): string {
		$problems = is_array( $flash['problems'] ?? null ) ? array_filter( $flash['problems'], 'is_string' ) : array();
		$values   = $typed + array( 'column' => '' );
		$form     = WPCPM_Track_Builder::question_again( $track, (string) $values['column'] );

		return self::refusal( $track, $flash, $problems ) . WPCPM_Track_View::form( WPCPM_Track_Editor::ACTION_ADD, $track, self::fields( $form, $values, $problems ), __( 'Adding', 'wpcredits-program-manager' ) );
	}

	/**
	 * What the boxes hold, not escaped: the stored question as it was typed, or after a refusal what was typed.
	 *
	 * What was typed is the whole form, so a property it does not hold was emptied or unticked and is drawn so. A question
	 * published while its form was open keeps its column and control as stored, with the boxes of that control when another
	 * one was typed, and always its choices: the typed ones are the very change that was refused, and nobody can type in
	 * their boxes any more.
	 *
	 * @param array $form  `WPCPM_Track_Builder::question_form()`.
	 * @param array $typed What a refused Save held.
	 * @return array The question's properties, and its `column`.
	 */
	private static function values( array $form, array $typed ): array {
		$stored = WPCPM_Track_Drawn::shown( $form['question'] );

		if ( array() === $typed ) {
			return array( 'column' => (string) $form['column'] ) + $stored;
		}

		if ( ! empty( $form['locked'] ) ) {
			if ( ( $typed['type'] ?? '' ) !== ( $stored['type'] ?? '' ) ) {
				$own   = array_flip( self::OF_CONTROL );
				$typed = array_intersect_key( $stored, $own ) + array_diff_key( $typed, $own );
			}

			$typed['column'] = (string) $form['column'];
			$typed['type']   = $stored['type'] ?? '';

			if ( isset( $stored['options'] ) ) {
				$typed['options'] = $stored['options'];
			}
		}

		return $typed + array( 'column' => (string) $form['column'] );
	}

	/**
	 * What the last press left: a list that leads to each box to put right, or one sentence.
	 *
	 * @param int   $track    The track.
	 * @param array $flash    The press's outcome.
	 * @param array $problems Property => why it was refused.
	 * @return string Escaped markup.
	 */
	private static function refusal( int $track, array $flash, array $problems ): string {
		if ( array() !== $problems ) {
			$boxes = array();

			foreach ( array_intersect_key( self::labels(), $problems ) as $property => $label ) {
				$boxes[ $property ] = array(
					'id'    => 'group' === $property ? WPCPM_Track_Place::FIELD : 'wpcpm_' . $property,
					'label' => $label,
				);
			}

			return WPCPM_Form_Errors::summary( $problems, $boxes );
		}

		if ( empty( $flash['message'] ) ) {
			return '';
		}

		if ( 'changed' === ( $flash['outcome'] ?? '' ) ) {
			$history = array(
				'words' => __( 'History', 'wpcredits-program-manager' ),
				'url'   => WPCPM_Tracks_View::page( $track, 'history' ),
			);

			/* translators: %s: a link to the track's page History. */
			return WPCPM_Dashboard_Card::message( 'error', $flash['message'] . ' ' . __( 'What was changed is in %s.', 'wpcredits-program-manager' ), 'wpcpm-dashboard__message', '', $history );
		}

		ob_start();
		WPCPM_Tracks_View::render_message( $flash );

		return (string) ob_get_clean();
	}

	/**
	 * The words for each box, the column's too.
	 *
	 * @return string[]
	 */
	private static function labels(): array {
		return self::own_labels() + WPCPM_Track_Editor_Screen::property_labels();
	}

	/**
	 * The words for the boxes of this page that History and Publish have other words for, or none: the column, and the group,
	 * which is part of the question's place here.
	 *
	 * @return string[]
	 */
	public static function own_labels(): array {
		return array(
			'column' => WPCPM_Track_Editor_Screen::column_label(),
			'group'  => __( 'Place', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The whole form: three parts, the fold with more settings, and Save.
	 *
	 * @param array $form     `WPCPM_Track_Builder::question_form()`.
	 * @param array $values   What the boxes hold.
	 * @param array $problems Property => why it was refused.
	 * @return string Escaped markup.
	 */
	private static function fields( array $form, array $values, array $problems ): string {
		$type   = (string) ( $values['type'] ?? '' );
		$column = (string) $form['column'];
		$hours  = WPCPM_Track_Definition::HOURS_COLUMN === (string) $values['column'];
		$text   = static function ( string $property, array $about = array() ) use ( $values, $problems ): string {
			return self::box( $property, $values[ $property ] ?? '', $problems, $about );
		};
		$tick   = static function ( string $property, string $hint = '' ) use ( $values, $problems ): string {
			return self::tick( $property, ! empty( $values[ $property ] ), $problems, $hint );
		};
		$long   = array(
			'type' => 'textarea',
			'rows' => 2,
		);
		// Only the question that carries a heading can say it for those under the heading.
		$heads = ! empty( $values['lead'] ) || ! empty( $values['subgroup'] ) || ! empty( $values['one_answer'] );

		$folded = array_filter(
			self::FOLDED,
			static function ( $property ) use ( $values, $problems ) {
				return ! empty( $values[ $property ] ) || isset( $problems[ $property ] );
			}
		);
		$fold   = array(
			'id'     => 'wpcpm-question-more',
			'title'  => __( 'More settings', 'wpcredits-program-manager' ),
			'second' => __( 'Subheading, note, row, developer note', 'wpcredits-program-manager' ),
			'open'   => array() !== $folded,
		);

		$drawn = WPCPM_Track_View::hidden( 'wpcpm_question', $column )
			. WPCPM_Track_View::hidden( WPCPM_Track_Editor::FIELD_PRINT, WPCPM_Track_Editor::fingerprint( $column, $form['question'] ) )
			. WPCPM_Track_Drawn::marks( array( 'column' => $column ) + $form['question'] );
		$told  = WPCPM_Track_Questions_View::told( $values );
		$press = array( __( 'Save the question', 'wpcredits-program-manager' ), __( 'Nothing reaches students until it is published.', 'wpcredits-program-manager' ) );

		// A question that is not on the track was drawn from nothing, and is added.
		if ( ! empty( $form['again'] ) ) {
			$drawn    = WPCPM_Track_View::hidden( WPCPM_Track_Editor::FIELD_WHOLE, '1' );
			$press[0] = __( 'Add the question', 'wpcredits-program-manager' );
		}

		$buttons = array(
			WPCPM_UI::button(
				array(
					'label' => $press[0],
					'side'  => 'front',
				)
			),
		);

		// Whoever adds one question often adds the next one behind it. Total hours has no other.
		if ( ! empty( $values['added'] ) && empty( $form['again'] ) && ! $hours ) {
			$drawn    .= WPCPM_Track_View::hidden( WPCPM_Track_Editor::FIELD_ADDED, '1' );
			$buttons[] = WPCPM_UI::button(
				array(
					'label' => __( 'Save and add another', 'wpcredits-program-manager' ),
					'kind'  => 'secondary',
					'name'  => WPCPM_Track_Editor::FIELD_NEXT,
					'value' => WPCPM_Track_Editor::NEXT_ADD,
					'side'  => 'front',
				)
			);
		}

		return $drawn . $told
			. WPCPM_UI::heading( __( 'What the student sees', 'wpcredits-program-manager' ) )
			. $text( 'label', $long + array( 'need' => 'required' ) )
			. self::identity( $form, $values, $problems )
			. self::of_control( $type, ! empty( $form['locked'] ), $values, $problems )
			. $text( 'help', $long )
			. WPCPM_UI::heading( __( 'Its place in the form', 'wpcredits-program-manager' ) )
			. WPCPM_UI::columns(
				array_filter(
					array(
						self::place( $form, $values, $problems ),
						$text( 'lead', array( 'hint' => __( 'It starts a new row of the student\'s form.', 'wpcredits-program-manager' ) ) ),
						self::lesson( $form, (int) ( $values['learn_lesson_id'] ?? 0 ), $problems ),
					)
				)
			)
			. ( empty( $form['course'] ) && (int) ( $values['learn_lesson_id'] ?? 0 ) > 0 ? WPCPM_Track_View::hidden( 'wpcpm_learn_lesson_id', (string) $values['learn_lesson_id'] ) : '' )
			. WPCPM_UI::heading( __( 'The answer', 'wpcredits-program-manager' ) )
			. self::must( $values, WPCPM_Track_Headings::under( $form )[ $column ] ?? array() )
			. ( $heads ? $tick( 'one_answer' ) : '' )
			// Not on a screenshot, the contribution team or the Hours box, each a control of its own on the Student Report Card.
			. ( ! $hours && in_array( $type, WPCPM_Track_Definition::READ_ONLY_TYPES, true ) ? $tick( 'read_only' ) : '' )
			. ( 'email' === $type
				? self::tick( 'hide_from_institution', true, $problems, __( 'An email address always is.', 'wpcredits-program-manager' ), true ) . WPCPM_Track_View::hidden( WPCPM_Track_Editor::FIELD_FORCED, '1' )
				: $tick( 'hide_from_institution' ) )
			. WPCPM_UI::inner_open( $fold )
			. WPCPM_UI::columns(
				array(
					$text( 'subgroup' ),
					$text( 'row', array( 'hint' => __( 'Questions with the same row name sit side by side: lowercase letters, digits and hyphens.', 'wpcredits-program-manager' ) ) ),
				)
			)
			. $tick( 'stack' )
			. $text( 'note', $long )
			. $text( 'why', $long + array( 'hint' => __( 'Why the name it is saved under looks like a slip. No student sees it.', 'wpcredits-program-manager' ) ) )
			. WPCPM_UI::inner_close()
			. WPCPM_UI::actions( $buttons, $press[1] );
	}

	/**
	 * Where the question stands, as one list: its group, and the question it comes after. The hours box has one place, which
	 * is said.
	 *
	 * @param array $form     `WPCPM_Track_Builder::question_form()`.
	 * @param array $values   What the boxes hold; `place` is one a refused Save held.
	 * @param array $problems Property => why it was refused.
	 * @return string Escaped markup.
	 */
	private static function place( array $form, array $values, array $problems ): string {
		$again     = ! empty( $form['again'] );
		$questions = $form['questions'];
		$column    = $again ? '' : (string) $form['column'];
		$group     = (string) ( $again ? $values['group'] ?? '' : $form['question']['group'] ?? '' );
		$now       = $again ? WPCPM_Track_Place::end( $questions, $group ) : WPCPM_Track_Place::of( $questions, $column );
		$chosen    = (string) ( $values['place'] ?? '' );
		$groups    = WPCPM_Track_Editor_Screen::groups_for( (string) $values['column'] );
		$options   = WPCPM_Track_Place::options( $questions, $groups, $column );
		$labels    = self::labels();
		$carried   = WPCPM_Track_View::hidden( 'wpcpm_group', $group );

		if ( ! $again && 1 === count( $options ) && array( $now ) === array_keys( $options[0]['options'] ) ) {
			$fact = array(
				'label' => $labels['group'],
				'value' => $options[0]['label'],
			);

			return $carried . WPCPM_UI::facts( array( $fact ) );
		}

		$list = array(
			'id'      => WPCPM_Track_Place::FIELD,
			'name'    => WPCPM_Track_Place::FIELD,
			'label'   => $labels['group'],
			'type'    => 'select',
			'options' => $options,
			'value'   => null === WPCPM_Track_Place::at( $questions, $chosen ) ? $now : $chosen,
			'problem' => $problems['group'] ?? '',
		);

		// A question that is not on the track stands nowhere yet, so whatever its list says was chosen.
		return $carried . WPCPM_Track_View::hidden( WPCPM_Track_Place::FIELD_DRAWN, $again ? '' : $now ) . WPCPM_UI::field( $list );
	}

	/**
	 * Whether the student has to answer, as one choice. The definition keeps it in two properties, `required` and `optional`,
	 * which cannot both be. A question that holds nothing back by itself, such as a tick box, has no answer between the two
	 * (`WPCPM_Student_Report_Form::is_optional()`).
	 *
	 * @param array $values What the boxes hold.
	 * @param array $under  The heading the question stands under, as `WPCPM_Track_Headings::under()` gives it; empty for none.
	 * @return string Escaped markup.
	 */
	private static function must( array $values, array $under ): string {
		$type    = (string) ( $values['type'] ?? '' );
		$ticked  = 'checkbox' === $type;
		$free    = WPCPM_Student_Report_Form::is_optional( array( 'type' => $type ), (string) $values['column'] );
		$options = array(
			'yes'      => __( 'Yes', 'wpcredits-program-manager' ),
			'required' => __( 'Yes, and "Required" stands beside it', 'wpcredits-program-manager' ),
			'optional' => $ticked ? __( 'No, it may stay unticked', 'wpcredits-program-manager' ) : __( 'No, it may stay empty', 'wpcredits-program-manager' ),
		);
		$means   = __( 'Nobody is stopped from saving. The row stays To do until it is answered.', 'wpcredits-program-manager' );

		// What `WPCPM_Student_Report_Form::proof_state()` makes of a tick box. One that was another kind of question before may
		// have kept that it may stay empty, and its row says so.
		if ( $ticked && ! empty( $values['optional'] ) ) {
			$means = __( 'Nobody is stopped from saving. With "Yes", the row stays To do until the box is ticked; with "No", the row does not wait for it and may read Optional.', 'wpcredits-program-manager' );
		} elseif ( $ticked ) {
			$means = __( 'Nobody is stopped from saving. With "Yes", the row stays To do until the box is ticked; with "No", only when the row holds nothing but tick boxes with "No".', 'wpcredits-program-manager' );
		}

		if ( ! empty( $under['one'] ) ) {
			/* translators: %s: a heading. */
			$means = sprintf( __( 'Nobody is stopped from saving. One answer is enough for the questions under "%s", so the row stays To do until one of them is answered.', 'wpcredits-program-manager' ), (string) $under['words'] );
		}

		return WPCPM_UI::choices(
			array(
				'id'      => WPCPM_Track_Editor::FIELD_MUST,
				'name'    => WPCPM_Track_Editor::FIELD_MUST,
				'type'    => 'radio',
				'legend'  => self::must_label( $type ),
				'hint'    => $means,
				'options' => $free ? array_diff_key( $options, array( 'yes' => '' ) ) : $options,
				'checked' => self::must_chosen( $values, $free ),
			)
		);
	}

	/**
	 * Which of the three answers is chosen for a question.
	 *
	 * @param array $question The question, or the two properties of it that keep the answer.
	 * @param bool  $free     Whether it holds nothing back by itself.
	 * @return string `yes`, `required` or `optional`.
	 */
	public static function must_chosen( array $question, bool $free ): string {
		if ( ! empty( $question['required'] ) ) {
			return 'required';
		}

		return $free || ! empty( $question['optional'] ) ? 'optional' : 'yes';
	}

	/**
	 * What the page asks about answering.
	 *
	 * @param string $type The question's control.
	 * @return string
	 */
	public static function must_label( string $type ): string {
		return 'checkbox' === $type ? __( 'Does the student have to tick it?', 'wpcredits-program-manager' ) : __( 'Does the student have to answer it?', 'wpcredits-program-manager' );
	}

	/**
	 * The question's column and control: boxes until it is published, then two facts and why they are fixed.
	 *
	 * @param array $form     `WPCPM_Track_Builder::question_form()`.
	 * @param array $values   What the boxes hold.
	 * @param array $problems Property => why it was refused.
	 * @return string Escaped markup.
	 */
	private static function identity( array $form, array $values, array $problems ): string {
		$labels   = self::labels();
		$controls = WPCPM_Track_Editor_Screen::controls();
		$type     = (string) ( $values['type'] ?? '' );
		$shared   = '';

		foreach ( WPCPM_Track_Editor_Screen::identity_sentences( $form ) as $sentence ) {
			$shared .= WPCPM_UI::intro( $sentence, 'muted' );
		}

		if ( empty( $form['locked'] ) ) {
			$control = array(
				'type'    => 'select',
				'options' => $controls,
				'hint'    => __( 'When another kind of answer needs boxes of its own, such as choices or limits, they come after you save.', 'wpcredits-program-manager' ),
			);
			$column  = array( 'hint' => WPCPM_Track_Questions_View::name_hint() );
			$name    = self::box( 'column', $values['column'], $problems, $column );

			// The hours box and the contribution team have one name each, which is nobody's to change.
			if ( empty( $form['again'] ) && ( WPCPM_Track_Definition::HOURS_COLUMN === (string) $form['column'] || 'team' === ( $form['question']['type'] ?? '' ) ) ) {
				$name = WPCPM_Track_View::hidden( 'wpcpm_column', (string) $form['column'] ) . WPCPM_UI::facts( array( self::name_fact( $form ) ) );
			}

			return WPCPM_UI::columns( array( self::box( 'type', $type, $problems, $control ), $name ) ) . $shared;
		}

		$facts = array(
			array(
				'label' => $labels['type'],
				'value' => $controls[ $type ] ?? $type,
			),
			self::name_fact( $form ),
		);

		return WPCPM_Track_View::hidden( 'wpcpm_column', (string) $form['column'] ) . WPCPM_Track_View::hidden( 'wpcpm_type', $type )
			. WPCPM_UI::facts( $facts ) . WPCPM_UI::intro( WPCPM_Track_Editor_Screen::locked_sentence(), 'muted' ) . $shared;
	}

	/**
	 * What a change of a question that other tracks ask too reaches.
	 *
	 * @param string[] $names  Those tracks.
	 * @param string   $column The question's column.
	 * @param bool     $locked Whether its kind of answer and its choices are fixed.
	 * @return string
	 */
	public static function shared_sentence( array $names, string $column, bool $locked ): string {
		$says = array(
			__( 'Other tracks ask this question too. A change here changes this track only.', 'wpcredits-program-manager' ),
			WPCPM_Track_Questions_View::exception_sentence( array( $column ) ),
			$locked ? '' : __( 'With another kind of answer or other choices it gets a name of its own.', 'wpcredits-program-manager' ),
			/* translators: %s: the names of the other tracks that ask the same question. */
			sprintf( __( 'The other tracks: %s.', 'wpcredits-program-manager' ), implode( ', ', $names ) ),
		);

		return implode( ' ', array_filter( $says ) );
	}

	/**
	 * The name a question's answers are kept under, where nobody can change it.
	 *
	 * @param array $form `WPCPM_Track_Builder::question_form()`.
	 * @return array{label: string, html: string}
	 */
	private static function name_fact( array $form ): array {
		return array(
			'label' => self::labels()['column'],
			'html'  => '<code>' . esc_html( (string) $form['column'] ) . '</code>',
		);
	}

	/**
	 * The boxes that come with a control: a number's limits, a line's length, a text area's typeface, a choice's choices.
	 *
	 * @param string $type     The control.
	 * @param bool   $locked   Whether the question was published, so that its choices are fixed.
	 * @param array  $values   What the boxes hold.
	 * @param array  $problems Property => why it was refused.
	 * @return string Escaped markup; '' for a control without any.
	 */
	private static function of_control( string $type, bool $locked, array $values, array $problems ): string {
		// Asked for in words and by the handler, not by the browser: another control may just have been chosen.
		$asked = array(
			'need'          => 'required',
			'required_attr' => false,
			'attrs'         => array( 'inputmode' => 'decimal' ),
		);

		switch ( $type ) {
			case 'number':
				return WPCPM_UI::columns(
					array(
						self::box( 'min', $values['min'] ?? '', $problems, $asked ),
						self::box( 'max', $values['max'] ?? '', $problems, $asked ),
						self::box( 'step', $values['step'] ?? '', $problems, $asked + array( 'hint' => __( 'The step also sets how many decimal places an answer keeps: 1 for whole numbers, 0.01 for a grade.', 'wpcredits-program-manager' ) ) ),
					),
					3
				);

			case 'text':
				$length = array(
					'attrs' => array( 'inputmode' => 'numeric' ),
					'hint'  => __( 'The most characters an answer may have. Leave it empty for no limit.', 'wpcredits-program-manager' ),
				);

				return self::box( 'maxlength', $values['maxlength'] ?? '', $problems, $length );

			case 'textarea':
				return self::tick( 'mono', ! empty( $values['mono'] ), $problems );

			case 'select':
				$options = $values['options'] ?? array();
				$choices = array(
					'type'          => 'textarea',
					'rows'          => 6,
					'need'          => 'required',
					'required_attr' => false,
					'hint'          => $locked ? __( 'The choices are fixed: this question has been published.', 'wpcredits-program-manager' ) : __( 'Students choose one of these.', 'wpcredits-program-manager' ),
					'attrs'         => $locked ? array( 'readonly' => 'readonly' ) : array(),
				);

				return self::box( 'options', is_array( $options ) ? implode( "\n", array_map( 'strval', $options ) ) : $options, $problems, $choices );
		}

		return '';
	}

	/**
	 * The question's lesson of the course on Learn: the course's lessons by module, with those of the modules that are no
	 * group's under words of their own, as the list of questions has them, one the course no longer has shown as
	 * such, or the lesson's number when Learn could not be read. A track without a course has no box, and a lesson the
	 * question holds then goes with the form unseen.
	 *
	 * @param array $form     `WPCPM_Track_Builder::question_form()`.
	 * @param int   $lesson   The lesson the question holds; 0 for none.
	 * @param array $problems Property => why it was refused.
	 * @return string Escaped markup; '' without a course.
	 */
	private static function lesson( array $form, int $lesson, array $problems ): string {
		if ( empty( $form['course'] ) ) {
			return '';
		}

		if ( '' !== (string) $form['learn'] ) {
			$number = array(
				'type'  => 'number',
				'attrs' => array( 'min' => 0 ),
				'hint'  => WPCPM_Track_Questions_View::unread_sentence( (string) $form['learn'] ),
			);

			return self::box( 'learn_lesson_id', $lesson > 0 ? $lesson : '', $problems, $number );
		}

		$options = array( 0 => __( 'None', 'wpcredits-program-manager' ) );

		if ( $lesson > 0 && '' === WPCPM_Learn::lesson_title( $form['lessons'], $lesson ) ) {
			/* translators: %d: a Learn lesson's post ID. */
			$options[ $lesson ] = sprintf( __( 'Lesson %d, not in this course', 'wpcredits-program-manager' ), $lesson );
		}

		foreach ( $form['lessons'] as $at => $module ) {
			if ( WPCPM_Learn::is_named( $module ) ) {
				$options[ 'module-' . $at ] = array(
					'label'   => (string) $module['title'],
					'options' => array_column( (array) ( $module['lessons'] ?? array() ), 'title', 'id' ),
				);
			}
		}

		$others = WPCPM_Learn::others( $form['lessons'] );

		if ( array() !== $others ) {
			$options['others'] = array(
				'label'   => WPCPM_Track_Questions_View::others_label(),
				'options' => array_column( $others, 'title', 'id' ),
			);
		}

		$select = array(
			'type'    => 'select',
			'options' => $options,
		);

		return self::box( 'learn_lesson_id', $lesson, $problems, $select );
	}

	/**
	 * One property as a box.
	 *
	 * @param string           $property The property, which names the box.
	 * @param string|int|float $value    What it holds.
	 * @param array            $problems Property => why it was refused.
	 * @param array            $about    What `WPCPM_UI::field()` takes beside these: type, hint, need, options, attrs, rows.
	 * @return string Escaped markup.
	 */
	private static function box( string $property, $value, array $problems, array $about = array() ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return WPCPM_UI::field(
			$about + array(
				'id'      => 'wpcpm_' . $property,
				'name'    => 'wpcpm_' . $property,
				'label'   => self::labels()[ $property ],
				// A text area keeps an entity that was typed by itself, and a select's values hold none.
				'value'   => isset( $about['type'] ) && in_array( $about['type'], array( 'textarea', 'select' ), true ) ? $value : WPCPM_Track_View::whole( $value ),
				'problem' => $problems[ $property ] ?? '',
			)
		);
	}

	/**
	 * One property that is on or off.
	 *
	 * @param string $property The property, which names the box.
	 * @param bool   $on       Whether it is ticked.
	 * @param array  $problems Property => why it was refused.
	 * @param string $hint     The help under it.
	 * @param bool   $fixed    Whether it is drawn as it is and cannot be changed; a ticked one still posts.
	 * @return string Escaped markup.
	 */
	private static function tick( string $property, bool $on, array $problems, string $hint = '', bool $fixed = false ): string {
		return WPCPM_UI::choices(
			array(
				'id'      => 'wpcpm_' . $property,
				'name'    => 'wpcpm_' . $property,
				'options' => array(
					'1' => array(
						'label'  => self::labels()[ $property ],
						'hint'   => $hint,
						'locked' => $fixed,
					),
				),
				'checked' => $on ? '1' : array(),
				'problem' => $problems[ $property ] ?? '',
			)
		);
	}

	/**
	 * Remove, apart from the form, with what it means for the students before the button.
	 *
	 * @param array $form `WPCPM_Track_Builder::question_form()`.
	 * @return string Escaped markup.
	 */
	private static function remove( array $form ): string {
		$column = (string) $form['column'];
		$means  = WPCPM_Track_Editor::removing_sentence( (int) $form['track'], $column );
		$button = array(
			'label'   => __( 'Remove this question', 'wpcredits-program-manager' ),
			'kind'    => 'danger',
			'side'    => 'front',
			'confirm' => WPCPM_Track_Editor::remove_question( (int) $form['track'], $column, (string) ( $form['question']['label'] ?? '' ) ),
		);

		$shown  = WPCPM_Track_View::hidden( 'wpcpm_question', $column )
			. WPCPM_Track_View::hidden( WPCPM_Track_Editor::FIELD_PRINT, WPCPM_Track_Editor::fingerprint( $column, $form['question'] ) )
			. WPCPM_Track_View::hidden( WPCPM_Track_Builder::FIELD_LIVE, WPCPM_Track_Store::live_mark( (int) $form['track'] ) );

		return WPCPM_UI::card_open(
			array(
				'id'    => 'wpcpm-question-remove',
				'title' => __( 'Remove this question', 'wpcredits-program-manager' ),
			)
		) . WPCPM_UI::intro( $means ) . WPCPM_UI::actions(
			array( WPCPM_Track_View::form( WPCPM_Track_Editor::ACTION_REMOVE, (int) $form['track'], $shown . WPCPM_UI::button( $button ) ) )
		) . WPCPM_UI::card_close();
	}
}
