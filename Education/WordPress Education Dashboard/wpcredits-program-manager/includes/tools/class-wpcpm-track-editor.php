<?php
/**
 * Tools - the Track Builder's question editor: its handlers.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a press on the question editor does: add, save, move, remove a question, or delete a track.
 *
 * Not a Tool, because a Tool is a menu entry and this is the Track Builder's own second screen.
 * Every handler runs the capability check first and the nonce check second (the design's
 * decision 3.9), then hands the decision to `WPCPM_Track_Questions` and the result to the store:
 * this class reads the request and writes the answer, and decides nothing about a question itself.
 * Every save goes through `WPCPM_Track_Store::check()`, the same call Publish makes, so the
 * editor and the publish screen can never disagree about a definition. Every save but
 * `handle_move()`'s: a reorder changes nothing `check()` judges, so it saves the new order
 * straight away (the whole-branch review).
 */
final class WPCPM_Track_Editor {

	/** Add a question to a group. */
	const ACTION_ADD = 'wpcpm_question_add';

	/** Save one question's properties. */
	const ACTION_SAVE = 'wpcpm_question_save';

	/** Move a question one place within its group. */
	const ACTION_MOVE = 'wpcpm_question_move';

	/** Take a question out of the track. */
	const ACTION_REMOVE = 'wpcpm_question_remove';

	/** Delete a track that was never published. */
	const ACTION_DELETE = 'wpcpm_track_delete';

	/** The field a move carries when the page asked in the background. */
	const FIELD_ASYNC = 'wpcpm_async';

	/**
	 * The limits a Number starts with when it is added from the Add form.
	 *
	 * The definition refuses a number without a lowest value, a highest value and a step, and the
	 * Add form has no box for any of them, so without these a Number could never be added. They are
	 * whole numbers, as `posted_question()` stores them, and the question's own page, which opens
	 * next, shows them in its three boxes to be changed.
	 */
	const START_NUMBER = array(
		'min'  => 0,
		'max'  => 100,
		'step' => 1,
	);

	/**
	 * The choices a One choice of several question starts with when it is added from the Add form.
	 *
	 * The definition refuses a select without choices, and the Add form has no box for them, so
	 * without this one a choice question could never be added. The question's own page, which opens
	 * next, shows it in the choices box to be rewritten.
	 */
	const START_CHOICES = array( 'Choice 1' );

	/**
	 * The field that says which question a form was drawn from (`fingerprint()`). The dashboard's page carries it; the old
	 * screen's form does not, and saves as it always did while that screen is the tool's.
	 */
	const FIELD_PRINT = 'wpcpm_question_print';

	/** The field that says that the form ticked "kept off everything an institution reads" itself, for an email address. */
	const FIELD_FORCED = 'wpcpm_hidden_as_email';

	/** The field with the one answer to whether a student has to answer the question: `required`, `yes` or `optional`. */
	const FIELD_MUST = 'wpcpm_must';

	/** The flags whose box does not hold what is posted for them. */
	const NOT_AS_POSTED = array( 'hide_from_institution', 'required', 'optional' );

	/** The field on the page of a question that was just added, and the name and the value of its button that adds another. */
	const FIELD_ADDED = 'wpcpm_just_added';
	const FIELD_NEXT  = 'wpcpm_next';
	const NEXT_ADD    = 'add';

	/** The field that says that Add a question holds every box of a question, not its four: a Save whose question was gone. */
	const FIELD_WHOLE = 'wpcpm_question_whole';

	/**
	 * The box a refusal of the question belongs to, by the definition's error code.
	 */
	const BOXES = array(
		'column_shape'       => 'column',
		'column_numeric'     => 'column',
		'column_reserved'    => 'column',
		'team_column'        => 'column',
		'type_unknown'       => 'type',
		'label_empty'        => 'label',
		'group_unknown'      => 'group',
		'hours_only'         => 'group',
		'hours_group'        => 'group',
		'row_shape'          => 'row',
		'stack_without_row'  => 'stack',
		'optional_required'  => 'optional',
		'one_answer_heading' => 'one_answer',
		'lesson_shape'       => 'learn_lesson_id',
		'number_bounds'      => 'min',
		'options_shape'      => 'options',
		'maxlength_shape'    => 'maxlength',
		'mono_only'          => 'mono',
		'read_only_control'  => 'read_only',
		'certificate_filled' => 'read_only',
	);

	/**
	 * Hook the five handlers.
	 */
	public function boot() {
		add_action( 'admin_post_' . self::ACTION_ADD, array( $this, 'handle_add' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_MOVE, array( $this, 'handle_move' ) );
		add_action( 'admin_post_' . self::ACTION_REMOVE, array( $this, 'handle_remove' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( $this, 'handle_delete' ) );
	}

	/**
	 * Add a question at the end of a group, or in the place its form names, then open it.
	 *
	 * The column name, the words a student reads, the control and the group: the four things the
	 * form asks for and a question cannot do without (4.2 makes `label` required, and never a copy
	 * of the column name). Two controls need more than that: a Number its limits and a One choice
	 * of several its choices, which the form has no box for. Those two start with
	 * `START_NUMBER` and `START_CHOICES`, and the message after the press says what was put there,
	 * so every new question is valid the moment it exists, whatever its control, and everything
	 * else, the starting values too, is edited on its own screen.
	 */
	public function handle_add() {
		$this->verify( self::ACTION_ADD );

		$post_id = WPCPM_Request::posted_id( 'track' );
		$stored  = $this->stored( $post_id );
		$moved   = WPCPM_Tracks_View::moved();

		if ( $moved && '1' === WPCPM_Request::posted_key( WPCPM_Track_Names::FIELD_HOURS ) ) {
			$this->add_hours_box( $post_id );
		}

		$column  = WPCPM_Request::posted_exact( 'wpcpm_column' );
		$type    = WPCPM_Request::posted_key( 'wpcpm_type' );
		$group   = WPCPM_Request::posted_key( 'wpcpm_group' );
		$place   = self::chosen_place();
		$whole   = '1' === WPCPM_Request::posted_key( self::FIELD_WHOLE );
		$lesson  = WPCPM_Request::posted_id( $whole ? 'wpcpm_learn_lesson_id' : 'wpcpm_lesson' );
		$filled  = $whole ? self::posted_kept( $post_id, $column, array() ) : array();
		$typed   = self::typed_to_add( $post_id );

		$this->refuse_lost( $post_id, $whole ? WPCPM_Track_Definition::QUESTION_PROPERTIES : array( 'label' ), $typed );

		// Asked of Learn before the track's turn is taken: whether the title is needed is known only then.
		$title = $lesson > 0 ? self::lesson_title( $stored, $lesson ) : '';

		if ( ! WPCPM_Track_Turn::take( $post_id ) ) {
			$this->refuse( $post_id, WPCPM_Track_Turn::busy(), $typed );
		}

		$stored = $this->stored( $post_id );
		$at     = WPCPM_Track_Place::at( self::questions( $stored ), $place );

		if ( '' !== $place && null === $at ) {
			$this->refuse( $post_id, self::place_gone(), array( 'place' => '' ) + $typed, '', 'group' );
		}

		if ( $moved && 'team' === $type ) {
			$this->refuse_team( $post_id, self::questions( $stored ), $typed );
			$column = WPCPM_Track_Definition::TEAM_COLUMN;
		} elseif ( $moved ) {
			$column = $this->name_for( $post_id, $stored, $column, WPCPM_Request::posted_text( 'wpcpm_label' ), $typed );
		}

		$question = array(
			'type'  => $type,
			'label' => WPCPM_Request::posted_text( 'wpcpm_label' ),
			'group' => $at['group'] ?? $group,
		);

		$airtable_type = self::airtable_type( $type );

		if ( '' !== $airtable_type ) {
			$question['airtable_type'] = $airtable_type;
		}

		// What the form held beside the four boxes, when it was the whole one.
		$question += $filled;

		// The two controls the definition asks more of than the form asks for start with values of
		// their own, named in the message below, so the press is not refused every time.
		$message = $whole ? __( 'The question was added.', 'wpcredits-program-manager' ) : __( 'The question was added. Fill in what it asks, then save it.', 'wpcredits-program-manager' );

		// Students answer it now under a name the draft no longer has. Its choices are fixed on the live site, so one that
		// started with the choices of a new question could never be put right.
		$asked = $moved ? self::questions( (array) WPCPM_Track_Store::published( $post_id ) ) : array();
		$back  = '';

		// Another kind of answer is refused below (`refuse_other_control()`).
		if ( isset( $asked[ $column ]['type'] ) && $asked[ $column ]['type'] === $type && $whole ) {
			$question = $this->as_published( $post_id, $question, $asked[ $column ], $typed );
			$message  = __( 'The question is back on the draft. It keeps the kind of answer and the choices it was published with.', 'wpcredits-program-manager' );
		} elseif ( isset( $asked[ $column ]['type'] ) && $asked[ $column ]['type'] === $type ) {
			$live     = WPCPM_Track_Questions::again( $asked, $column, self::questions( $stored ), $question['group'] );
			$back     = WPCPM_Track_Place::again( $asked, $column, self::questions( $stored ), $question['group'] );
			$question = array_replace( $live, array_diff_key( $question, array( 'airtable_type' => 1 ) ) );
			$message  = __( 'The question is back on the draft, with the choices and settings it has on the live site.', 'wpcredits-program-manager' );
		}

		if ( 'number' === $type && array() !== array_diff_key( self::START_NUMBER, $question ) ) {
			$question += self::START_NUMBER;
			$message   = sprintf(
				/* translators: 1: the lowest value a new Number starts with, 2: its highest value, 3: its step. */
				__( 'The question was added. It starts with a lowest value of %1$s, a highest value of %2$s and a step of %3$s: set its limits, fill in what else it asks, then save it.', 'wpcredits-program-manager' ),
				$question['min'],
				$question['max'],
				$question['step']
			);
		}

		if ( 'select' === $type && empty( $question['options'] ) ) {
			$question['options'] = self::START_CHOICES;
			$message             = sprintf(
				/* translators: %s: the one choice a new One choice of several question starts with. */
				__( 'The question was added. It starts with one choice, "%s": write its choices, one a line, fill in what else it asks, then save it.', 'wpcredits-program-manager' ),
				self::START_CHOICES[0]
			);
		}

		$after = '';

		// Under a lesson (decision 32): the question carries it, takes the lesson's title as its
		// heading when it is the lesson's first question, since the heading belongs to the first
		// question after it, and lands after the lesson's last.
		if ( $lesson > 0 ) {
			$question['learn_lesson_id'] = $lesson;
			$beside                      = self::questions( $stored );

			// A lesson that is no group's own is offered in each: what another group asks about it is no neighbor.
			if ( $moved ) {
				$beside = array_filter(
					$beside,
					static function ( $spec ) use ( $question ): bool {
						return is_array( $spec ) && isset( $spec['group'] ) && $question['group'] === $spec['group'];
					}
				);
			}

			$after = WPCPM_Track_Questions::last_of_lesson( $beside, $lesson );

			// The whole form has a box for the heading, and what it holds is what the person wants.
			if ( '' === $after && '' !== $title && ! $whole && ! isset( $question['lead'] ) ) {
				$question['lead'] = $title;
			}
		}

		$questions = WPCPM_Track_Questions::add( self::questions( $stored ), $column, $question, $after );

		if ( null === $questions ) {
			$this->refuse( $post_id, __( 'This track already has a question saved under that name. Choose another name.', 'wpcredits-program-manager' ), $typed, '', 'column' );
		}

		// A place somebody chose is where it goes, under a lesson too; else one that comes back goes where it was.
		if ( '' === $place && '' === $after ) {
			$place = $back;
		}

		if ( '' !== $place ) {
			$questions = (array) WPCPM_Track_Place::put( $questions, $column, $place );
		}

		if ( isset( $asked[ $column ] ) ) {
			$questions = WPCPM_Track_Place::as_live( $asked, $questions );
		}

		$this->refuse_other_control( $post_id, $column, $type, $typed );

		// The four boxes have no tick, so the whole form comes back, with what the question would have started with.
		$this->refuse_shown( $post_id, $column, $question, WPCPM_Tracks_View::moved() ? self::typed_whole( $question, $column ) : $typed );

		$definition              = $stored;
		$definition['questions'] = $questions;

		$this->store( $post_id, $definition, $typed, '', $column );

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => $message,
			) + ( $moved ? array( 'added' => true ) : array() ),
			array(
				'wpcpm_track'    => $post_id,
				'wpcpm_question' => $column,
			)
		);
	}

	/**
	 * Add the hours box, which needs nothing typed. One the track was published with comes back as it is there; a new one
	 * has the name, the kind, the words and the limits of the program's own tracks.
	 *
	 * @param int $post_id The track.
	 * @return never
	 */
	private function add_hours_box( $post_id ) {
		$column = WPCPM_Track_Definition::HOURS_COLUMN;
		$typed  = array( 'group' => 'hours' );

		if ( ! WPCPM_Track_Turn::take( $post_id ) ) {
			$this->refuse( $post_id, WPCPM_Track_Turn::busy(), $typed );
		}

		$definition = $this->stored( $post_id );
		$draft      = self::questions( $definition );
		$live       = self::questions( (array) WPCPM_Track_Store::published( $post_id ) );
		$back       = 'number' === ( $live[ $column ]['type'] ?? '' );
		$question   = $back ? WPCPM_Track_Questions::again( $live, $column, $draft, 'hours' ) : WPCPM_Track_Names::HOURS_BOX + array( 'airtable_type' => self::airtable_type( 'number' ) );

		// What students wrote in an earlier hours box of this track shows in the new one, to whom it was shown before.
		if ( ! $back && WPCPM_Track_Store::once_hidden( $post_id, $column ) ) {
			$question['hide_from_institution'] = true;
		}

		$questions = WPCPM_Track_Questions::add( $draft, $column, $question );

		if ( null === $questions ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'This track has its hours box already.', 'wpcredits-program-manager' ),
				),
				WPCPM_Tracks_View::group_at( (int) $post_id, 'hours' )
			);
		}

		$this->refuse_other_control( $post_id, $column, 'number', $typed );

		$definition['questions'] = $back ? WPCPM_Track_Place::as_live( $live, $questions ) : $questions;

		$this->store( $post_id, $definition, $typed, '', $column );

		$message = $back ? __( 'The hours box is back on the draft, with the words and limits it was published with.', 'wpcredits-program-manager' ) : __( 'The hours box was added.', 'wpcredits-program-manager' );

		$this->redirect_back( WPCPM_Tracks_View::saved( (int) $post_id, $message, '' ), self::row_of( $post_id, $question, $column ), $column );
	}

	/**
	 * Refuse a question of the kind Contribution team on a track that has one, at the box that chooses the kind.
	 *
	 * @param int    $post_id   The track.
	 * @param array  $questions Its questions.
	 * @param array  $typed     What was posted.
	 * @param string $current   The question being edited, or empty when one is being added.
	 */
	private function refuse_team( $post_id, array $questions, array $typed, $current = '' ) {
		$why = WPCPM_Track_Names::team_refusal( $questions, (string) $current );

		if ( '' !== $why ) {
			$this->refuse( $post_id, $why, $typed, $current, 'type' );
		}
	}

	/**
	 * The name a question's answers are to be kept under: the one that was typed, or one the site makes when the box was left
	 * empty. A name that other tracks use is somebody's to choose, so its form says so once and keeps it when it comes back
	 * the same.
	 *
	 * @param int    $post_id    The track.
	 * @param array  $definition Its definition.
	 * @param string $column     The name as posted.
	 * @param string $words      The question's words, cleaned.
	 * @param array  $typed      What was posted.
	 * @param string $current    The question being edited, or empty when one is being added.
	 * @return string
	 */
	private function name_for( $post_id, array $definition, $column, $words, array $typed, $current = '' ) {
		if ( '' === trim( $column ) ) {
			$column = WPCPM_Track_Names::made( (int) $post_id, $definition, $words, (string) $current );

			if ( '' === $column ) {
				$this->refuse( $post_id, __( 'The question needs the words a student reads.', 'wpcredits-program-manager' ), $typed, $current, 'label' );
			}

			return $column;
		}

		if ( $column !== $current && WPCPM_Track_Definition::TEAM_COLUMN === $column ) {
			/* translators: %s: the name the contribution team is kept under. */
			$this->refuse( $post_id, sprintf( __( 'The name "%s" is for the question that asks for the contribution team. Type another name, or leave the box empty and the site makes one.', 'wpcredits-program-manager' ), $column ), $typed, $current, 'column' );
		}

		// The hours box has one name on every track.
		if ( $column === $current || WPCPM_Track_Definition::HOURS_COLUMN === $column || array_key_exists( $column, self::questions( $definition ) ) || WPCPM_Request::posted_exact( WPCPM_Track_Names::FIELD_TOLD ) === $column ) {
			return $column;
		}

		$shared = WPCPM_Track_Names::shared_sentence( (int) $post_id, $column );

		if ( '' !== $shared ) {
			$this->refuse( $post_id, $shared, array( 'told' => $column ) + $typed, $current, 'column' );
		}

		return $column;
	}

	/**
	 * Save one question: its properties, and its column when that may change.
	 *
	 * Three rules meet here, all decided by `WPCPM_Track_Questions` and only applied in this
	 * order. A published question keeps its column (decision 23): a different name is refused,
	 * and so is a change that would fork, with the way round named. A shared question whose
	 * control or options changed takes a column of its own (the design's 5). And a renamed
	 * column is a rename, the question keeping its place.
	 */
	public function handle_save() {
		$this->verify( self::ACTION_SAVE );

		$post_id   = WPCPM_Request::posted_id( 'track' );
		$turn      = WPCPM_Track_Turn::take( $post_id );
		$stored    = $this->stored( $post_id );
		$current   = WPCPM_Request::posted_exact( 'wpcpm_question' );
		$column    = WPCPM_Request::posted_exact( 'wpcpm_column' );
		$questions = self::questions( $stored );

		if ( ! array_key_exists( $current, $questions ) && WPCPM_Tracks_View::moved() ) {
			$asked = self::questions( (array) WPCPM_Track_Store::published( $post_id ) );
			$typed = self::typed_whole( self::posted_kept( $post_id, $current, array() ), $column );

			if ( isset( $asked[ $column ] ) ) {
				$typed = self::fixed_kept( $typed, $asked[ $column ] );
				/* translators: %s: the name a question's answers are kept under. */
				$why = __( 'Nothing was saved: somebody took this question off the draft after you opened it. What you typed is in the form below. The question has been published, so under the name "%s" it keeps its kind of answer and its choices. To change those, empty that name: the site makes a new question.', 'wpcredits-program-manager' );
			} else {
				/* translators: %s: the name a question's answers are kept under. */
				$why = __( 'Nothing was saved: this question is no longer on the track under the name "%s". Somebody removed it, or gave it another name, after you opened it. What you typed is in the form below: add it as a new question, or leave it if the question is in the list under another name.', 'wpcredits-program-manager' );
			}

			$this->refuse(
				$post_id,
				sprintf( $why, WPCPM_Track_View::whole( isset( $asked[ $column ] ) ? $column : $current ) ),
				// Its own name is no choice made now, so the form that adds it again does not ask about it; its place is the one
				// the page showed.
				array(
					'told'  => $current,
					'place' => WPCPM_Request::posted_key( WPCPM_Track_Place::FIELD ),
				) + $typed
			);
		}

		if ( ! array_key_exists( $current, $questions ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'That question is no longer on this track.', 'wpcredits-program-manager' ),
				),
				WPCPM_Tracks_View::group_at( $post_id, WPCPM_Request::posted_key( 'wpcpm_group' ) )
			);
		}

		$was      = (array) $questions[ $current ];
		$question = self::posted_kept( $post_id, $current, $was );
		$print    = WPCPM_Request::posted_key( self::FIELD_PRINT );
		$typed    = self::typed_question( $question, $column );

		if ( ! $turn ) {
			$this->refuse_merged( $post_id, $current, $typed, $was, WPCPM_Track_Turn::busy(), '' );
		}

		if ( WPCPM_Track_Builder::from_before( self::FIELD_PRINT ) ) {
			$this->refuse_merged( $post_id, $current, $typed, $was, WPCPM_Track_Builder::updated_sentence(), '' );
		}

		if ( '' !== $print && self::fingerprint( $current, $was ) !== $print ) {
			$this->refuse_merged( $post_id, $current, $typed, $was, __( 'Nothing was saved: somebody changed this question after you opened it. The form now holds their changes and yours: check it and save again.', 'wpcredits-program-manager' ), 'changed' );
		}

		$this->refuse_lost( $post_id, WPCPM_Track_Definition::QUESTION_PROPERTIES, $typed, $current );

		if ( '' !== $print ) {
			$question = self::as_stored( $question, $was );
		}

		$published = WPCPM_Track_Store::published( $post_id );
		$locked    = WPCPM_Track_Questions::locked( $current, is_array( $published ) && isset( $published['questions'] ) ? (array) $published['questions'] : array() );
		$others    = WPCPM_Track_Store::others( $post_id );
		$forks     = WPCPM_Track_Questions::forks( $question, $was );

		if ( $locked && $column !== $current ) {
			$this->refuse( $post_id, __( 'This question has been published, so the name it is saved under is fixed: students\' answers are kept under it. To use another name, remove the question and add a new one.', 'wpcredits-program-manager' ), $typed, $current );
		}

		if ( $locked && $forks ) {
			$this->refuse(
				$post_id,
				self::site_mode()
					? __( 'This question has been published, so its kind of answer and its choices are fixed: students\' answers are kept that way. To change those, remove the question and add a new one.', 'wpcredits-program-manager' )
					: __( 'This question has been published, so its control and its choices are fixed: the column in Airtable has that shape. To ask it differently, remove it and add a new question with a column of its own.', 'wpcredits-program-manager' ),
				$typed,
				$current
			);
		}

		if ( WPCPM_Tracks_View::moved() && ! $locked ) {
			if ( 'team' === $question['type'] ) {
				$this->refuse_team( $post_id, $questions, $typed, $current );
				$column = WPCPM_Track_Definition::TEAM_COLUMN;
			} else {
				$column = $this->name_for( $post_id, $stored, $column, (string) $question['label'], $typed, $current );
			}
		}

		$target = $column;

		// A shared column forks the moment the control or the choices change, before anything is
		// validated: the fork is what protects the other tracks, and the person sees it on the
		// screen that comes back. A renamed column is the person's own choice of name and is
		// left as typed.
		if ( $column === $current && $forks && array() !== WPCPM_Track_Questions::owners( $current, $others ) ) {
			$target = WPCPM_Tracks_View::moved()
				? WPCPM_Track_Names::forked( (int) $post_id, $stored, $current )
				: WPCPM_Track_Questions::fork_name( $current, isset( $stored['key'] ) ? (string) $stored['key'] : '' );
		}

		$this->refuse_other_control( $post_id, $target, (string) $question['type'], $typed, $current );

		// A live question may be shown to institutions: that is no other question under its name.
		if ( ! $locked ) {
			$this->refuse_shown( $post_id, $target, $question, $typed, $current );
		}

		$questions[ $current ] = $question;

		if ( $target !== $current ) {
			$questions = WPCPM_Track_Questions::rename( $questions, $current, $target );

			if ( null === $questions ) {
				$this->refuse( $post_id, __( 'This track already has a question saved under that name. Choose another name.', 'wpcredits-program-manager' ), $typed, $current, 'column' );
			}
		}

		if ( '' !== $typed['place'] ) {
			$questions = WPCPM_Track_Place::put( $questions, $target, $typed['place'] );

			if ( null === $questions ) {
				$this->refuse( $post_id, self::place_gone(), array( 'place' => '' ) + $typed, $current, 'group' );
			}
		}

		$definition              = $stored;
		$definition['questions'] = $questions;

		$this->store( $post_id, $definition, $typed, $current, $target );

		$message = __( 'The question was saved.', 'wpcredits-program-manager' );

		// A name the person typed is theirs, and needs no word.
		if ( $target !== $column ) {
			$message = sprintf(
				/* translators: %s: the name the question's answers are now kept under. */
				__( 'The question was saved, now under a name of its own, "%s", because other tracks use the old one. They stay as they are.', 'wpcredits-program-manager' ),
				$target
			);
		}

		if ( WPCPM_Tracks_View::moved() && 'email' === ( $was['type'] ?? '' ) && 'email' !== $question['type'] && empty( $question['hide_from_institution'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: the words of a box of the question's form. */
				__( 'It is no longer an email address, so institutions will read its answers. To keep them hidden, tick "%s" on its page.', 'wpcredits-program-manager' ),
				WPCPM_Track_Editor_Screen::property_labels()['hide_from_institution']
			);
		}

		$saved = WPCPM_Tracks_View::saved( (int) $post_id, $message, __( 'Nothing reaches students until the track is published.', 'wpcredits-program-manager' ) );
		$group = (string) ( $questions[ $target ]['group'] ?? '' );

		if ( WPCPM_Tracks_View::moved() && self::NEXT_ADD === WPCPM_Request::posted_key( self::FIELD_NEXT ) ) {
			$this->redirect_back(
				array( 'at_add' => true ) + $saved,
				array( WPCPM_Tracks_View::ARG_PLACE => WPCPM_Track_Place::after( $target, $group ) ) + WPCPM_Tracks_View::group_at( (int) $post_id, $group, 'wpcpm-questions-add-' . $group )
			);
		}

		$this->redirect_back( $saved, self::row_of( $post_id, $questions[ $target ], $target ), $target );
	}

	/**
	 * The place chosen in a form's list, when it is not the one the list was drawn with: a list left alone moves nothing,
	 * whatever somebody else moved meanwhile.
	 *
	 * @return string '' for a list left alone, and for a form without one.
	 */
	private static function chosen_place(): string {
		$place = WPCPM_Request::posted_key( WPCPM_Track_Place::FIELD );

		return WPCPM_Request::posted_key( WPCPM_Track_Place::FIELD_DRAWN ) === $place ? '' : $place;
	}

	/**
	 * Why a place that was chosen is none.
	 *
	 * @return string
	 */
	private static function place_gone(): string {
		return __( 'The question it was to come after is not there any more: somebody moved or removed it. Choose its place again.', 'wpcredits-program-manager' );
	}

	/**
	 * Back to a question's page with what is stored of it now and this person's own changes laid over it, so that the next
	 * Save keeps both. A form without marks cannot tell its changes from the rest, and comes back as it was typed.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question.
	 * @param array  $typed   What was posted.
	 * @param array  $was     The question as it is stored now.
	 * @param string $message Why nothing was saved.
	 * @param string $outcome The refusal's name when it has one: `changed`, for somebody else's change.
	 */
	private function refuse_merged( $post_id, $column, array $typed, array $was, $message, $outcome ) {
		$now   = array( 'column' => $column ) + $was;
		$at    = WPCPM_Track_Place::at( self::questions( (array) WPCPM_Track_Store::get( $post_id ) ), (string) $typed['place'] );
		// Not read as they were posted: a tick the form made itself (`FIELD_FORCED`), and one choice for two flags (`FIELD_MUST`).
		$flags = array_map( static fn( $flag ) => ! empty( $typed[ $flag ] ), array_combine( self::NOT_AS_POSTED, self::NOT_AS_POSTED ) );
		$mine  = WPCPM_Track_Drawn::changed( array_diff( array_merge( array( 'column' ), WPCPM_Track_Definition::QUESTION_PROPERTIES ), array( 'airtable_type' ) ), $flags );
		$flash = array(
			'status'          => 'error',
			'message'         => $message,
			'question_values' => $typed,
		);

		if ( null !== $mine ) {
			$must   = array( 'required', 'optional' );
			$mine   = array_merge( array_diff( $mine, $must ), self::must_is_mine( $mine, $now ) ? $must : array() );
			$labels = WPCPM_Track_Question_Form::own_labels() + array_fill_keys( $must, WPCPM_Track_Question_Form::must_label( (string) ( $typed['type'] ?? '' ) ) ) + WPCPM_Track_Editor_Screen::property_labels();

			// The group goes with the place, which is no box that has a mark.
			if ( null !== $at ) {
				$typed['group'] = $at['group'];
				$mine[]         = 'group';
			} elseif ( '' !== $typed['place'] ) {
				$flash['message'] .= ' ' . self::place_gone();
			}

			$flash['message']        .= self::both_sentence( WPCPM_Track_Drawn::changed_by_both( $mine, $typed, $now ), $labels );
			$flash['question_values'] = WPCPM_Track_Drawn::over( $mine, $typed, $now ) + array_intersect_key( $typed, array_flip( array( 'place', 'added' ) ) );
		}

		if ( '' !== $outcome ) {
			$flash['outcome'] = $outcome;
		}

		$this->redirect_back(
			$flash,
			array(
				'wpcpm_track'    => $post_id,
				'wpcpm_question' => $column,
			)
		);
	}

	/**
	 * Whether the answer to "Does the student have to answer it?" is this person's own, on a page somebody else saved the
	 * question after. It is one choice for two properties, so it is compared with the one the page was drawn with, which its
	 * marks tell, and not with what the two hold now. One that nobody changed goes with another kind of answer all the same:
	 * a tick box that may stay unticked becomes a question that may stay empty.
	 *
	 * @param string[] $mine The properties whose box did not come back as it was drawn.
	 * @param array    $now  The question as it is stored now, and its `column`.
	 * @return bool
	 */
	private static function must_is_mine( array $mine, array $now ): bool {
		$posted = WPCPM_Request::posted_key( self::FIELD_MUST );

		// The old screen has a tick for each of the two.
		if ( '' === $posted ) {
			return array() !== array_intersect( array( 'required', 'optional' ), $mine );
		}

		$flags = array(
			'required' => WPCPM_Track_Drawn::drawn_as( 'required', true ),
			'optional' => WPCPM_Track_Drawn::drawn_as( 'optional', true ),
		);
		$free  = WPCPM_Track_Drawn::drawn_as( 'type', 'checkbox' ) || WPCPM_Track_Drawn::drawn_as( 'column', WPCPM_Student_Report_Form::ALUMNI_EMAIL );
		$drawn = WPCPM_Track_Question_Form::must_chosen( $flags, $free );

		return $posted !== $drawn
			|| ( in_array( 'type', $mine, true ) && WPCPM_Track_Question_Form::must_chosen( $now, self::holds_nothing_back( $now ) ) === $drawn );
	}

	/**
	 * Whether a question holds nothing back by itself, whatever is chosen for it: a tick box, or the alumni email.
	 *
	 * @param array $question The question, and its `column`.
	 * @return bool
	 */
	private static function holds_nothing_back( array $question ): bool {
		return WPCPM_Student_Report_Form::is_optional( array( 'type' => $question['type'] ?? '' ), (string) $question['column'] );
	}

	/**
	 * What the form that adds a question holds, for the form that comes back: its four boxes, or every box of a question.
	 *
	 * @param int $post_id The track.
	 * @return array
	 */
	private static function typed_to_add( $post_id ): array {
		$column = WPCPM_Request::posted_exact( 'wpcpm_column' );

		if ( '1' === WPCPM_Request::posted_key( self::FIELD_WHOLE ) ) {
			return self::typed_whole( self::posted_kept( $post_id, $column, array() ), $column );
		}

		return array(
			'column' => $column,
			'label'  => WPCPM_Request::posted_raw( 'wpcpm_label' ),
			'type'   => WPCPM_Request::posted_key( 'wpcpm_type' ),
			'group'  => WPCPM_Request::posted_key( 'wpcpm_group' ),
			'place'  => self::chosen_place(),
			'lesson' => WPCPM_Request::posted_id( 'wpcpm_lesson' ),
			'told'   => WPCPM_Request::posted_exact( WPCPM_Track_Names::FIELD_TOLD ),
		);
	}

	/**
	 * Move a question one place up or down within its group.
	 *
	 * The page moves the row the moment the arrow is pressed and posts this in the background
	 * (`assets/js/track-editor.js`); the answer carries the order the store kept, and a refusal
	 * puts the row back. Without the script the form posts the ordinary way and comes back.
	 *
	 * A background press is refused in JSON, with its reason and a status the script reads as a
	 * refusal, before any notice is set. Sent back through `redirect_back()`, as it was, the refusal
	 * came to the script as the Track Builder's page, which it could not read, so the row stayed
	 * where it had been moved, and that page took the refusal's notice, so nobody ever read it (the
	 * deep check of 1.109.1, BUILDER-4). The capability and the nonce refuse through `wp_die()`,
	 * with a status the script reads the same way.
	 */
	public function handle_move() {
		$this->verify( self::ACTION_MOVE );

		$async   = '1' === WPCPM_Request::posted_key( self::FIELD_ASYNC );
		$post_id = WPCPM_Request::posted_id( 'track' );

		if ( $async && ! is_array( WPCPM_Track_Store::get( $post_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'That track does not exist.', 'wpcredits-program-manager' ) ), 404 );
		}

		if ( ! WPCPM_Track_Turn::take( $post_id ) ) {
			$this->refuse_order( $post_id, WPCPM_Track_Turn::busy(), $async, false );
		}

		$stored    = $this->stored( $post_id );
		$column    = WPCPM_Request::posted_exact( 'wpcpm_question' );
		$direction = WPCPM_Request::posted_key( 'wpcpm_direction' );
		$questions = self::questions( $stored );
		$shifted   = false;
		$drawn_at  = WPCPM_Request::posted_text( WPCPM_Track_Builder::FIELD_REVISION, null );

		if ( WPCPM_Track_Builder::from_before( WPCPM_Track_Builder::FIELD_REVISION ) ) {
			$this->refuse_order( $post_id, __( 'Nothing was moved: the site was updated while the page was open. Move the question again.', 'wpcredits-program-manager' ), $async );
		}

		if ( null !== $drawn_at && WPCPM_Track_Store::revision( $post_id ) !== $drawn_at ) {
			$this->refuse_order( $post_id, __( 'Nothing was moved: this track was saved after you opened the page. The questions are now in the order last saved. Move the question again.', 'wpcredits-program-manager' ), $async );
		}

		if ( array_key_exists( $column, $questions ) && in_array( $direction, array( 'up', 'down' ), true ) ) {
			$moved = WPCPM_Track_Questions::move( $questions, $column, $direction );

			if ( $moved !== $questions ) {
				$definition              = $stored;
				$definition['questions'] = $moved;
				$saved                   = WPCPM_Track_Store::save( $post_id, $definition );

				if ( is_wp_error( $saved ) && $async ) {
					WPCPM_Track_Turn::end();
					wp_send_json_error( array( 'message' => $saved->get_error_message() ), 409 );
				}

				if ( is_wp_error( $saved ) ) {
					$this->refuse( $post_id, $saved->get_error_message(), array() );
				}

				$questions = $moved;
				$shifted   = true;
			}
		}

		if ( $async ) {
			// The revision rides with the answer so the page's own move is not a change made elsewhere:
			// the property form on the same page takes it, and its next Save is not stale.
			$answer = array(
				'order'    => array_map( 'strval', array_keys( $questions ) ),
				'revision' => WPCPM_Track_Store::revision( $post_id ),
			);

			WPCPM_Track_Turn::end();
			wp_send_json_success( $answer );
		}

		$this->redirect_back(
			array(
				'status'  => 'success',
				// At the edge of a group `move()` gives the order back unchanged. The script puts
				// the row where it was and says nothing, but without it this line is all a person
				// reads, and "was moved" of a row that did not move is a lie (the whole-branch
				// review).
				'message' => $shifted
					? __( 'The question was moved.', 'wpcredits-program-manager' )
					: __( 'That question is already at the edge of its group, so nothing moved.', 'wpcredits-program-manager' ),
			),
			self::row_of( $post_id, isset( $questions[ $column ] ) ? (array) $questions[ $column ] : array(), $column ),
			$column
		);
	}

	/**
	 * Refuse a move, and say why on the page. A page that shows an older order, where "up" may not be "up" here, is loaded
	 * anew, by the script when it sent the press, with what was typed in the form that adds a question, which came with it;
	 * the script puts the row back otherwise.
	 *
	 * @param int    $post_id The track.
	 * @param string $why     Why nothing was moved.
	 * @param bool   $async   Whether the script sent the press.
	 * @param bool   $reload  Whether the page is an old one.
	 */
	private function refuse_order( $post_id, $why, $async, $reload = true ) {
		$outcome = array(
			'status'  => 'error',
			'message' => $why,
		);
		$page    = WPCPM_Tracks_View::group_at( (int) $post_id, WPCPM_Request::posted_key( 'wpcpm_group' ) );

		if ( $async ) {
			WPCPM_Track_Turn::end();

			if ( $reload && null !== WPCPM_Request::posted_text( 'wpcpm_column', null ) ) {
				// The group chosen in that form; the move's own names the page.
				$outcome['typed_beside'] = array( 'group' => WPCPM_Request::posted_key( 'wpcpm_add_group' ) ) + self::typed_to_add( $post_id );
			}

			if ( $reload ) {
				WPCPM_Tracks_View::leave( $outcome, $page );
			}

			wp_send_json_error( array( 'message' => $why ) + ( $reload ? array( 'reload' => true ) : array() ), 409 );
		}

		$this->redirect_back( $outcome, $page );
	}

	/**
	 * Take a question out of the track.
	 *
	 * The column and what students wrote in it stay in Airtable, because nothing is deleted there
	 * (decision 9); the screen's confirmation says so before this runs.
	 */
	public function handle_remove() {
		$this->verify( self::ACTION_REMOVE );

		$post_id = WPCPM_Request::posted_id( 'track' );
		$column  = WPCPM_Request::posted_exact( 'wpcpm_question' );
		$page    = array(
			'wpcpm_track'    => $post_id,
			'wpcpm_question' => $column,
		);

		$questions = self::questions( $this->to_remove( $post_id, $column, $page ) );

		WPCPM_Tracks_View::ask_first(
			self::remove_question( $post_id, $column, (string) ( $questions[ $column ]['label'] ?? '' ) ),
			__( 'Remove this question', 'wpcredits-program-manager' ),
			self::ACTION_REMOVE,
			$page
		);

		if ( ! WPCPM_Track_Turn::take( $post_id ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => WPCPM_Track_Turn::busy(),
				),
				$page
			);
		}

		$definition              = $this->to_remove( $post_id, $column, $page );
		$definition['questions'] = WPCPM_Track_Questions::remove( self::questions( $definition ), $column );

		$this->store( $post_id, $definition, array(), '', $column );

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => self::site_mode()
					? __( 'The question was removed from the track. What students wrote in it stays on their enrollments.', 'wpcredits-program-manager' )
					: __( 'The question was removed from the track. Its column, and whatever students wrote in it, stay in Airtable.', 'wpcredits-program-manager' ),
			),
			WPCPM_Tracks_View::group_at( $post_id, (string) ( $questions[ $column ]['group'] ?? '' ) )
		);
	}

	/**
	 * The track with the question a press removes, or back with the reason why nothing is removed: the question is gone, or
	 * is not the one its page showed, or removing it means something else by now. The old screen does not say what it showed.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question's column.
	 * @param array  $page    Its page, as `WPCPM_Tracks_View::url()` takes it.
	 * @return array The track's definition.
	 */
	private function to_remove( $post_id, $column, array $page ) {
		$stored    = $this->stored( $post_id );
		$questions = self::questions( $stored );
		$print     = WPCPM_Request::posted_text( self::FIELD_PRINT, null );
		$was_live  = WPCPM_Request::posted_text( WPCPM_Track_Builder::FIELD_LIVE, null );
		$why       = '';

		if ( ! array_key_exists( $column, $questions ) ) {
			$why  = __( 'That question is no longer on this track.', 'wpcredits-program-manager' );
			$page = WPCPM_Tracks_View::group_at( $post_id, '' );
		} elseif ( WPCPM_Track_Builder::from_before( self::FIELD_PRINT ) || WPCPM_Track_Builder::from_before( WPCPM_Track_Builder::FIELD_LIVE ) ) {
			$why = __( 'Nothing was removed: the site was updated while the page was open. Read what removing this question means, then press the button again.', 'wpcredits-program-manager' );
		} elseif ( null !== $print && self::fingerprint( $column, (array) $questions[ $column ] ) !== $print ) {
			$why = __( 'Nothing was removed: somebody changed this question after you opened it. Read it as it is now, then press the button again.', 'wpcredits-program-manager' );
		} elseif ( null !== $was_live && WPCPM_Track_Store::live_mark( $post_id ) !== $was_live ) {
			$why = __( 'Nothing was removed: the track was published, or taken off the live site, after you opened this page. Read what removing this question means now, then press the button again.', 'wpcredits-program-manager' );
		}

		if ( '' !== $why ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $why,
				),
				$page
			);
		}

		return $stored;
	}

	/**
	 * How a question stands with the students, which is what removing it means to them: `live` on the live site, `away` with
	 * the track, which was taken off it, `off` the published copy, or `new` on a track that never was published.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question's column.
	 * @return string
	 */
	private static function standing( $post_id, $column ) {
		$published = WPCPM_Track_Store::published( $post_id );

		if ( is_array( $published ) && isset( $published['questions'][ $column ] ) ) {
			return 'draft' === WPCPM_Track_Store::state( $post_id ) ? 'away' : 'live';
		}

		return WPCPM_Track_Store::ever_published( $post_id ) ? 'off' : 'new';
	}

	/**
	 * What removing a question means for the students, said before the button. The sentence keeps to what the site knows: a
	 * question not on the published copy may have been on an earlier one.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question's column.
	 * @return string
	 */
	public static function removing_sentence( $post_id, $column ) {
		$standing = self::standing( $post_id, $column );

		if ( 'live' === $standing ) {
			return __( 'Students stop seeing it when you next publish. What they wrote in it stays on their records.', 'wpcredits-program-manager' );
		}

		if ( 'away' === $standing ) {
			return __( 'This track is not on the live site, so no student sees it now.', 'wpcredits-program-manager' );
		}

		return 'off' === $standing
			? __( 'It is not on the published track, so no student sees it now.', 'wpcredits-program-manager' )
			: __( 'No student has seen this question.', 'wpcredits-program-manager' );
	}

	/**
	 * What Remove asks before it does it.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question's column.
	 * @param string $words   What the student reads.
	 * @return string
	 */
	public static function remove_question( $post_id, $column, $words ) {
		/* translators: 1: a question's words, 2: what removing it means for the students. */
		return sprintf( __( 'Remove "%1$s" from this track? %2$s', 'wpcredits-program-manager' ), $words, self::removing_sentence( $post_id, $column ) );
	}

	/**
	 * Whether the site keeps the students' and mentors' record (release 2). False when the reader is not loaded.
	 *
	 * @return bool
	 */
	private static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Delete a track that was never published (decision 25). The store refuses every other one.
	 */
	public function handle_delete() {
		$this->verify( self::ACTION_DELETE );

		$post_id = WPCPM_Request::posted_id( 'track' );
		$stored  = WPCPM_Track_Store::get( $post_id );
		$label   = is_array( $stored ) && isset( $stored['label'] ) ? (string) $stored['label'] : '';

		if ( is_array( $stored ) && ! WPCPM_Track_Store::ever_published( $post_id ) ) {
			WPCPM_Tracks_View::ask_first( WPCPM_Track_Builder_Screen::delete_question( $label ), __( 'Delete this track', 'wpcredits-program-manager' ), self::ACTION_DELETE, array( 'wpcpm_track' => $post_id ) );
		}

		if ( is_array( $stored ) && ! WPCPM_Track_Turn::take( $post_id ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => WPCPM_Track_Turn::busy(),
				),
				array( 'wpcpm_track' => $post_id )
			);
		}

		$deleted = WPCPM_Track_Store::delete( $post_id );

		if ( is_wp_error( $deleted ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => $deleted->get_error_message(),
				)
			);
		}

		$this->redirect_back(
			array(
				'status'  => 'success',
				'message' => self::site_mode()
					? sprintf(
						/* translators: %s: the track's name. */
						__( '%s was deleted. It was never published, so nothing on the live site referred to it.', 'wpcredits-program-manager' ),
						$label
					)
					: sprintf(
						/* translators: %s: the track's name. */
						__( '%s was deleted. It was never published, so nothing in Airtable or on the live site referred to it.', 'wpcredits-program-manager' ),
						$label
					),
			)
		);
	}

	/**
	 * A question's properties as posted, on top of the ones the form does not show.
	 *
	 * Every property 4.2 lists, read for the control that owns it and left out otherwise, so
	 * `validate()` sees exactly what a person set and nothing a previous control left behind.
	 * `learn_lesson_id` is a box since T3c (decision 32) and read like any other property; `why`
	 * too, since the screen draws it, so it is read from the post like any other text and dropped
	 * when it comes back empty (the whole-branch review).
	 *
	 * @param array $was The question as it is stored.
	 * @return array
	 */
	public static function posted_question( array $was ) {
		$type     = WPCPM_Request::posted_key( 'wpcpm_type' );
		$question = array(
			'type'  => $type,
			'label' => WPCPM_Request::posted_text( 'wpcpm_label' ),
			'group' => WPCPM_Request::posted_key( 'wpcpm_group' ),
		);

		// A line break typed into one of the higher boxes is saved as a space, since the student's form shows none.
		foreach ( WPCPM_Track_Definition::TEXTS as $property ) {
			$value = WPCPM_Request::posted_text( 'wpcpm_' . $property );

			if ( '' !== $value ) {
				$question[ $property ] = $value;
			}
		}

		// As it was typed: a name that does not fit is the definition's to refuse, not to be made into another here.
		$row = WPCPM_Request::posted_text( 'wpcpm_row' );

		if ( '' !== $row ) {
			$question['row'] = $row;
		}

		foreach ( array( 'stack', 'one_answer', 'required', 'optional', 'hide_from_institution' ) as $flag ) {
			if ( self::posted_flag( $flag, $type, $was ) ) {
				$question[ $flag ] = true;
			}
		}

		// Filled in by the program (1.123.46), read like `mono`: for the controls that can carry it
		// and dropped for the others, so a question changed to a screenshot or the team list does
		// not keep a flag its new control cannot have. The Hours question is the definition's to
		// refuse, since the column, not the control, decides that one.
		if ( in_array( $type, WPCPM_Track_Definition::READ_ONLY_TYPES, true ) && '1' === WPCPM_Request::posted_key( 'wpcpm_read_only' ) ) {
			$question['read_only'] = true;
		}

		if ( 'number' === $type ) {
			foreach ( array( 'min', 'max', 'step' ) as $bound ) {
				$value = WPCPM_Request::posted_text( 'wpcpm_' . $bound );

				if ( '' !== $value && is_numeric( $value ) ) {
					$question[ $bound ] = false === strpos( $value, '.' ) ? (int) $value : (float) $value;
				} elseif ( '' !== $value ) {
					$question[ $bound ] = $value;
				}
			}
		}

		if ( 'text' === $type ) {
			$maxlength = WPCPM_Request::posted_text( 'wpcpm_maxlength' );

			if ( '' !== $maxlength ) {
				$question['maxlength'] = ctype_digit( $maxlength ) ? (int) $maxlength : $maxlength;
			}
		}

		if ( 'textarea' === $type && '1' === WPCPM_Request::posted_key( 'wpcpm_mono' ) ) {
			$question['mono'] = true;
		}

		if ( 'select' === $type ) {
			$lines               = WPCPM_Request::posted_verbatim_lines( 'wpcpm_options' );
			$question['options'] = '' === $lines ? array() : explode( "\n", $lines );
		}

		// The Airtable type follows the control for a column being created, and is whatever the
		// base says for one that already exists (the design's 5): so it moves with the control and
		// stays put otherwise, and a column that exists with another type is the preflight's to
		// refuse.
		if ( isset( $was['type'] ) && (string) $was['type'] === $type && isset( $was['airtable_type'] ) ) {
			$question['airtable_type'] = (string) $was['airtable_type'];
		} else {
			$airtable_type = self::airtable_type( $type );

			if ( '' !== $airtable_type ) {
				$question['airtable_type'] = $airtable_type;
			}
		}

		// The lesson the screen's box holds: chosen from the course's lessons, the stored id when
		// Learn could not be read, or carried hidden when the track has no course; None is none.
		$lesson = WPCPM_Request::posted_id( 'wpcpm_learn_lesson_id' );

		if ( $lesson > 0 ) {
			$question['learn_lesson_id'] = $lesson;
		}

		return $question;
	}

	/**
	 * Whether a form says a flag of the question. The dashboard's asks in one choice for what two of them keep, whether a
	 * student has to answer; the old screen has a tick for each.
	 *
	 * @param string $flag The flag.
	 * @param string $type The question's control as posted.
	 * @param array  $was  The question as it is stored.
	 * @return bool
	 */
	private static function posted_flag( $flag, $type, array $was ) {
		$must = WPCPM_Request::posted_key( self::FIELD_MUST );

		if ( '' === $must || ! in_array( $flag, array( 'required', 'optional' ), true ) ) {
			return '1' === WPCPM_Request::posted_key( 'wpcpm_' . $flag );
		}

		// A question that holds nothing back by itself is not marked for it, and one that was marked stays so.
		if ( 'optional' === $flag && empty( $was['optional'] ) && WPCPM_Student_Report_Form::is_optional( array( 'type' => $type ), WPCPM_Request::posted_exact( 'wpcpm_column' ) ) ) {
			return false;
		}

		return $flag === $must;
	}

	/**
	 * A question as posted, without the tick that an email address forced (`FIELD_FORCED`) once it is something else: nobody
	 * chose that one. It stays when somebody had, before the question became an email address.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question's column.
	 * @param array  $was     The question as it is stored; empty for one that is not on the track.
	 * @return array
	 */
	private static function posted_kept( $post_id, $column, array $was ) {
		$question = self::posted_question( $was );

		if ( 'email' !== $question['type'] && null !== WPCPM_Request::posted_text( self::FIELD_FORCED, null ) && ! self::hidden_before( $post_id, $column, $was ) ) {
			unset( $question['hide_from_institution'] );
		}

		return $question;
	}

	/**
	 * What the boxes of a question held, for the form to be drawn with again: each text letter for letter.
	 *
	 * @param array  $question The question as posted.
	 * @param string $column   Its column as posted.
	 * @return array
	 */
	private static function typed_question( array $question, $column ) {
		return array_merge(
			$question,
			WPCPM_Track_Drawn::typed( WPCPM_Track_Definition::QUESTION_PROPERTIES ),
			array(
				'column' => $column,
				'place'  => self::chosen_place(),
				'added'  => '1' === WPCPM_Request::posted_key( self::FIELD_ADDED ),
				'told'   => WPCPM_Request::posted_exact( WPCPM_Track_Names::FIELD_TOLD ),
			)
		);
	}

	/**
	 * The same for Add a question, which is drawn with every box of a question then, not with its four.
	 *
	 * @param array  $question The question as posted.
	 * @param string $column   Its column as posted.
	 * @return array
	 */
	private static function typed_whole( array $question, $column ) {
		return array( 'whole' => true ) + self::typed_question( $question, $column );
	}

	/**
	 * Whether a question was kept from institutions before it was an email address. Every email address is, whoever ticked
	 * what (`WPCPM_Track_Definition::normalize()`), so only a copy from before it became one says it.
	 *
	 * @param int    $post_id The track.
	 * @param string $column  The question's column.
	 * @param array  $was     The question as it is stored; empty for one that is not on the track.
	 * @return bool False when no such copy is kept under this name.
	 */
	private static function hidden_before( $post_id, $column, array $was ) {
		$copies = array( $was );

		foreach ( 'email' === ( $was['type'] ?? 'email' ) ? WPCPM_Track_Store::revisions( $post_id, 100 ) : array() as $revision ) {
			$copies[] = $revision['definition']['questions'][ $column ] ?? null;
		}

		foreach ( $copies as $copy ) {
			if ( ! empty( $copy ) && is_array( $copy ) && 'email' !== ( $copy['type'] ?? '' ) ) {
				return ! empty( $copy['hide_from_institution'] );
			}
		}

		return false;
	}

	/**
	 * Which question a form was drawn from: a mark of its column and of everything stored about it, so that a Save finds out
	 * whether somebody changed it since.
	 *
	 * @param string $column   Its column.
	 * @param array  $question The question as it is stored.
	 * @return string
	 */
	public static function fingerprint( $column, array $question ) {
		return md5( (string) wp_json_encode( array( (string) $column, $question ) ) );
	}

	/**
	 * A posted question with everything nobody touched as the store has it: the same value of the same type, in the same
	 * order. `posted_question()` writes a question anew, in an order of its own, with each text cleaned, so without this a
	 * Save that changes nothing would make a published track read as changed.
	 *
	 * @param array $question What `posted_question()` made of the form.
	 * @param array $was      The question as it is stored.
	 * @return array
	 */
	private static function as_stored( array $question, array $was ) {
		// A text cleaned down to nothing, and no lesson, are not in what was posted, though the box may stand as it was drawn.
		$silent = array_merge( WPCPM_Track_Definition::TEXTS, array( 'learn_lesson_id' ) );
		$kept   = array();

		foreach ( $was as $property => $value ) {
			$has = array_key_exists( $property, $question );

			if ( ( $has || in_array( $property, $silent, true ) ) && ! is_bool( $value ) && WPCPM_Track_Drawn::untouched( $property, $value ) ) {
				$kept[ $property ] = $value;
			} elseif ( $has ) {
				$kept[ $property ] = $question[ $property ];
			}
		}

		// The type a new column gets in Airtable, added to a question that never carried one.
		if ( ! isset( $was['airtable_type'] ) && isset( $was['type'] ) && $was['type'] === $question['type'] ) {
			unset( $question['airtable_type'] );
		}

		return $kept + $question;
	}

	/**
	 * What two people changed at once, to follow the sentence that refuses the second.
	 *
	 * @param string[] $both   The properties, `WPCPM_Track_Drawn::changed_by_both()`.
	 * @param string[] $labels Property => what its box is called.
	 * @return string With a space before it; '' for none.
	 */
	public static function both_sentence( array $both, array $labels ) {
		if ( array() === $both ) {
			return '';
		}

		/* translators: %s: the names of one or more boxes of a form. */
		return ' ' . sprintf( __( 'You both changed %s: the form holds your words there.', 'wpcredits-program-manager' ), implode( ', ', array_unique( array_intersect_key( $labels, array_flip( $both ) ) ) ) );
	}

	/**
	 * The Airtable type a control's new column gets.
	 *
	 * @param string $type The control.
	 * @return string Empty for a control that never creates a column.
	 */
	private static function airtable_type( $type ) {
		if ( 'team' === $type ) {
			return WPCPM_Track_Columns::LINK;
		}

		return isset( WPCPM_Track_Columns::TYPES[ $type ] ) ? WPCPM_Track_Columns::TYPES[ $type ] : '';
	}

	/**
	 * A definition's questions, as a map.
	 *
	 * @param array $definition The definition.
	 * @return array
	 */
	private static function questions( array $definition ) {
		return isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();
	}

	/**
	 * A lesson's title on the track's course, from what Learn keeps; '' when it cannot be read.
	 *
	 * @param array $definition The track's definition.
	 * @param int   $lesson_id  The lesson.
	 * @return string
	 */
	private static function lesson_title( array $definition, $lesson_id ) {
		$course_id = isset( $definition['learn_course_id'] ) ? (int) $definition['learn_course_id'] : 0;

		if ( $course_id <= 0 ) {
			return '';
		}

		$modules = WPCPM_Learn::structure( $course_id );

		return is_wp_error( $modules ) ? '' : WPCPM_Learn::lesson_title( $modules, $lesson_id );
	}

	/**
	 * The page a question's row is on, for a press to come back to it.
	 *
	 * @param int    $post_id  The track.
	 * @param array  $question The question.
	 * @param string $column   Its column.
	 * @return array As `WPCPM_Tracks_View::url()` takes it.
	 */
	private static function row_of( $post_id, array $question, $column ) {
		return WPCPM_Tracks_View::group_at( (int) $post_id, (string) ( $question['group'] ?? '' ), WPCPM_Tracks_View::row_id( (string) $column ) );
	}

	/**
	 * Refuse words of which WordPress would take a part away, at the first box that holds some.
	 *
	 * @param int      $post_id    The track.
	 * @param string[] $properties The properties the form has.
	 * @param array    $typed      What was posted.
	 * @param string   $question   The question being edited, or empty when one is being added.
	 */
	private function refuse_lost( $post_id, array $properties, array $typed, $question = '' ) {
		foreach ( WPCPM_Track_Drawn::lost( $properties, WPCPM_Track_Editor_Screen::property_labels() ) as $property => $why ) {
			$this->refuse( $post_id, $why, $typed, $question, $property );
		}
	}

	/**
	 * What the form that comes back holds of a question that was published: its kind of answer and its choices, unless this
	 * person changed them on the page, which is theirs to put right (`as_published()`).
	 *
	 * @param array $typed What was posted, as `typed_whole()` gives it.
	 * @param array $asked The question as it is published.
	 * @return array
	 */
	private static function fixed_kept( array $typed, array $asked ): array {
		$mine  = WPCPM_Track_Drawn::changed( array( 'type', 'options' ) );
		// A form without marks cannot tell what was changed.
		$fixed = null === $mine ? array() : array_diff( array( 'type', 'options' ), $mine );
		$other = ( $asked['type'] ?? '' ) !== $typed['type'] && in_array( 'type', $fixed, true );
		$typed = array_intersect_key( $asked, array_flip( $fixed ) ) + $typed;

		// Another kind has boxes of its own, which the page did not have.
		return $other ? $typed + $asked : $typed;
	}

	/**
	 * A question from a whole form that goes back under a name students answer it by. It keeps what the published one has
	 * wherever the form says the same, and its choices and its Airtable type whatever the form says: students' answers are
	 * kept that way. Other choices are refused.
	 *
	 * @param int   $post_id  The track.
	 * @param array $question The question as posted.
	 * @param array $asked    The question as it is published.
	 * @param array $typed    What the form that comes back holds.
	 * @return array
	 */
	private function as_published( $post_id, array $question, array $asked, array $typed ): array {
		$fixed = array_intersect_key( $asked, array_flip( WPCPM_Track_Questions::FORKING ) );

		if ( isset( $asked['options'] ) && $question['options'] !== $asked['options'] && ! WPCPM_Track_Drawn::untouched( 'options', $asked['options'] ) ) {
			$why = sprintf(
				/* translators: 1: a question's choices, each in quotation marks, 2: the words of a box of the question's form. */
				__( 'This question has been published, so its choices are fixed: %1$s. Students\' answers are kept that way. To ask with other choices, empty "%2$s": the site makes a new question.', 'wpcredits-program-manager' ),
				'"' . implode( '", "', $asked['options'] ) . '"',
				WPCPM_Track_Editor_Screen::column_label()
			);

			$this->refuse( $post_id, $why, $typed, '', 'options' );
		}

		// An answer that is the published one is kept in the property that has it there.
		if ( WPCPM_Track_Question_Form::must_chosen( $asked, self::holds_nothing_back( array( 'column' => $typed['column'] ) + $asked ) ) === WPCPM_Request::posted_key( self::FIELD_MUST ) ) {
			$must     = array(
				'required' => 1,
				'optional' => 1,
			);
			$question = array_intersect_key( $asked, $must ) + array_diff_key( $question, $must );
		}

		return array_replace( self::as_stored( $question, $asked ), array( 'group' => $question['group'] ), $fixed );
	}

	/**
	 * Refuse a question on a column that held another control's answers on this track before. Students' answers stay when a
	 * question goes, and the new question would show them as its own: an old text in a box for a number, which the student
	 * could then not save.
	 *
	 * @param int    $post_id  The track.
	 * @param string $column   The column the question would be kept under.
	 * @param string $type     Its control.
	 * @param array  $typed    What was posted.
	 * @param string $question The question being edited, or empty when one is being added.
	 */
	private function refuse_other_control( $post_id, $column, $type, array $typed, $question = '' ) {
		$held = WPCPM_Track_Store::once_published( $post_id )[ $column ] ?? '';

		if ( '' === $held || $held === $type ) {
			return;
		}

		$why = sprintf(
			/* translators: %s: a kind of answer, such as "Text, one line". */
			__( 'Students\' answers to an earlier question of this track are kept under this name, as "%s". Choose that kind of answer, or another name.', 'wpcredits-program-manager' ),
			WPCPM_Track_Editor_Screen::controls()[ $held ] ?? $held
		);

		$this->refuse( $post_id, $why, $typed, $question, 'type' );
	}

	/**
	 * Refuse a question institutions would read on a column whose answers they were not to read. Students' answers stay when
	 * a question goes, and they are shown by the rule of the question that is there now.
	 *
	 * @param int    $post_id  The track.
	 * @param string $column   The column the question would be kept under.
	 * @param array  $question The question.
	 * @param array  $typed    What the form that comes back holds.
	 * @param string $current  The question being edited, or empty when one is being added.
	 */
	private function refuse_shown( $post_id, $column, array $question, array $typed, $current = '' ) {
		if ( 'email' === ( $question['type'] ?? '' ) || ! empty( $question['hide_from_institution'] ) || ! WPCPM_Track_Store::once_hidden( $post_id, $column ) ) {
			return;
		}

		$why = sprintf(
			/* translators: %s: the words of a box of the question's form. */
			__( 'Answers students gave to an earlier question are kept under this name, and institutions are not to read them. Tick "%s", or choose another name.', 'wpcredits-program-manager' ),
			WPCPM_Track_Editor_Screen::property_labels()['hide_from_institution']
		);

		$this->refuse( $post_id, $why, $typed, $current, 'hide_from_institution' );
	}

	/**
	 * The definition a handler works on, or the list with a refusal.
	 *
	 * @param int $post_id The track.
	 * @return array
	 */
	private function stored( $post_id ) {
		$stored = WPCPM_Track_Store::get( $post_id );

		if ( ! is_array( $stored ) ) {
			$this->redirect_back(
				array(
					'status'  => 'error',
					'message' => __( 'That track does not exist.', 'wpcredits-program-manager' ),
				)
			);
		}

		return $stored;
	}

	/**
	 * Check the whole definition and save it, or come back with the first refusal.
	 *
	 * The hours rule is the exception, asked of the question the press is about and no other. It
	 * answers one error per question out of place, and a draft saved before 1.110.0 made it a
	 * refusal (TRACKS-3) may hold two: Hours outside Total hours and another question inside it.
	 * Refused on the first error of the whole definition, each press that would put the draft right
	 * left the other question's error standing, so every press was refused and the draft could not
	 * be repaired one question at a time. An hours error about another question is left to Publish,
	 * whose `check()` still refuses the whole (the final fix wave of the deep check of 1.109.1).
	 *
	 * @param int    $post_id    The track.
	 * @param array  $definition The definition with the change applied.
	 * @param array  $typed      What was posted, so nothing has to be retyped.
	 * @param string $question   The question screen to come back to, or empty for the add form.
	 * @param string $subject    The column the press is about: the question added, the question
	 *                           saved under the column it now has, or the question removed.
	 */
	private function store( $post_id, array $definition, array $typed, $question = '', $subject = '' ) {
		$errors = array_values(
			array_filter(
				WPCPM_Track_Store::check( $post_id, $definition ),
				function ( $error ) use ( $subject ) {
					$code  = isset( $error['code'] ) ? (string) $error['code'] : '';
					$where = isset( $error['where'] ) ? (string) $error['where'] : '';

					return ! in_array( $code, array( 'hours_only', 'hours_group' ), true ) || (string) $subject === $where;
				}
			)
		);

		if ( array() !== $errors ) {
			// The whole definition is checked, so the first refusal may belong to another question
			// entirely; naming its column is the difference between a message a person can act on
			// and one that looks like a refusal of the question in front of them (the whole-branch
			// review). `where` is the key `WPCPM_Track_Definition::validate()` writes, and the only
			// one a refusal carries: this read `column` as well until the final review of T3b found
			// that nothing writes it, the publish preflight reads `where` too, and the fallback was
			// dead.
			$message = (string) $errors[0]['message'];
			$column  = isset( $errors[0]['where'] ) ? (string) $errors[0]['where'] : '';
			$box     = (string) $subject === $column ? ( self::BOXES[ (string) ( $errors[0]['code'] ?? '' ) ] ?? '' ) : '';

			if ( 'options' === $box && WPCPM_Tracks_View::moved() ) {
				$message = __( 'Write each choice on a line of its own, and none of them twice.', 'wpcredits-program-manager' );
			}

			$why = $message;

			if ( '' !== $column ) {
				$message = sprintf(
					/* translators: 1: a column name, 2: why the definition was refused. */
					__( '%1$s: %2$s', 'wpcredits-program-manager' ),
					$column,
					$message
				);
			}

			$this->refuse( $post_id, $message, $typed, $question, $box, $why );
		}

		// Nothing changed, so on the dashboard there is nothing to write and no line to add to History.
		if ( WPCPM_Tracks_View::moved() && WPCPM_Track_Store::get( $post_id ) === $definition ) {
			return;
		}

		$saved = WPCPM_Track_Store::save( $post_id, $definition );

		if ( is_wp_error( $saved ) ) {
			$this->refuse( $post_id, $saved->get_error_message(), $typed, $question );
		}
	}

	/**
	 * Back to the screen the press came from, with the refusal and what was typed.
	 *
	 * Under `question_values`, never `values`: a refused Add lands on the track's own screen,
	 * where `values` is what the track's properties are drawn from, and a question's `label`
	 * would arrive in the track's Name box and be saved as the track's name by the next press
	 * (the whole-branch review).
	 *
	 * @param int    $post_id  The track.
	 * @param string $message  Why it was refused.
	 * @param array  $typed    What was posted.
	 * @param string $question The question being edited, or empty when a question was being added.
	 * @param string $box      The property whose box is to be put right, or '' when it is none of them. The dashboard's page
	 *                         says it at the box; the old screen has the message alone.
	 * @param string $why      What to say there; the message when it is ''.
	 */
	private function refuse( $post_id, $message, array $typed, $question = '', $box = '', $why = '' ) {
		$group = (string) ( $typed['group'] ?? '' );
		$args  = WPCPM_Tracks_View::group_at( (int) $post_id, $group, '' === $group ? '' : 'wpcpm-questions-add-' . $group );

		if ( '' !== $question ) {
			$args = array(
				'wpcpm_track'    => $post_id,
				'wpcpm_question' => $question,
			);
		}

		$outcome = array(
			'status'          => 'error',
			'message'         => $message,
			'question_values' => $typed,
		);

		if ( '' !== $box && WPCPM_Tracks_View::moved() ) {
			$outcome['problems'] = array( $box => '' === $why ? $message : $why );
		}

		$this->redirect_back( $outcome, $args );
	}

	/**
	 * The capability, then the nonce, before a handler does anything (decision 3.9).
	 *
	 * The Track Builder has the same two lines. They are not shared through a base class because
	 * the tool's are private to it and this editor is not a tool: making it one would give it a
	 * menu entry of its own.
	 *
	 * @param string $action The action being verified.
	 */
	private function verify( $action ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		check_admin_referer( $action );
	}

	/**
	 * Back to the Track Builder, with what happened flashed for the person who pressed.
	 *
	 * @param array  $outcome `status`, `message`, and `question_values` when a form has to come back.
	 * @param array  $args    Query arguments naming the screen to come back to; none for the list.
	 * @param string $row     The column of the question it is about, for the dashboard's page to say it in that row.
	 * @return never
	 */
	private function redirect_back( array $outcome, array $args = array(), $row = '' ) {
		if ( '' !== $row && WPCPM_Tracks_View::moved() ) {
			$outcome['row'] = $row;
		}

		WPCPM_Track_Turn::end();

		// A column name holding `&`, `+`, `%` or `#` is encoded there, once.
		$url = WPCPM_Tracks_View::url( $args );

		WPCPM_Tracks_View::leave( $outcome, $args );
		wp_safe_redirect( class_exists( 'WPCPM_Return' ) ? WPCPM_Return::url( $url ) : $url );
		exit;
	}
}
