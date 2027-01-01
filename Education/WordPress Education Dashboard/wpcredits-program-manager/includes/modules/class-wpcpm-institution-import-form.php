<?php
/**
 * The screen a school enrolls students through, and the two handlers behind it.
 *
 * Kept apart from `WPCPM_Institution_Import`, which reads and decides and never learns who is
 * asking. This file is the half that touches the request: it reads `$_POST` and `$_FILES`,
 * resolves who the reader is, and hands the bytes to that module. The split is asserted from
 * both sides - a test on the other file fails if a superglobal appears in it - because the
 * rules about what a file may contain are worth reading without a form wrapped around them.
 *
 * @package WPCredits_Program_Manager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Draw the import form, and turn a submitted list into a staged batch.
 *
 * **Nothing here creates a student.** The check handler stages a batch and stops; a person
 * reads the preview and confirms, and the creating is a separate handler in a later release.
 * That is the point of the two steps: the base is written to only after somebody has seen what
 * the file was understood to say.
 */
final class WPCPM_Institution_Import_Form {

	/** The `admin_post_` action the form posts to. */
	const ACTION_CHECK = WPCPM_Institution_Import::ACTION_CHECK;

	/** The `admin_post_` action the preview's Cancel posts to. */
	const ACTION_CANCEL = WPCPM_Institution_Import::ACTION_CANCEL;

	/** The `admin_post_` action the preview's Confirm posts to. */
	const ACTION_CONFIRM = WPCPM_Institution_Import::ACTION_CONFIRM;

	/** The `admin_post_` action the progress screen's Continue posts to. */
	const ACTION_CONTINUE = WPCPM_Institution_Import::ACTION_CONTINUE;

	/** The batch the preview is showing, in the address. */
	const ARG_BATCH = 'wpcpm_batch';

	/** The checked list being corrected: in the address, and in the form that checks it again. */
	const ARG_CORRECT = 'wpcpm_correct';

	/** Where a message about an import is left for the reader. */
	const FLASH = 'institution_import';

	/**
	 * What a refused check keeps of the form, one entry per institution, as `WPCPM_Flash::keep()`
	 * names a form: `import-batch:<institution record>` (1.123.58).
	 */
	const KEPT_FORM = 'import-batch:';

	/** The controls a refused check marks, by their ids, which the summary links to. */
	const FIELD_PROGRAM  = 'wpcpm-import-program';
	const FIELD_START    = 'wpcpm-import-start';
	const FIELD_END      = 'wpcpm-import-end';
	const FIELD_NOTIFIED = 'wpcpm-import-notified';
	const FIELD_NAME     = 'wpcpm-import-name';
	const FIELD_FILE     = 'wpcpm-import-file';
	const FIELD_PASTE    = 'wpcpm-import-paste';

	/**
	 * The most bytes accepted from the paste box.
	 *
	 * The same ceiling the file route uses, because the two routes produce the same rows and a
	 * limit that applied to one of them would be a limit somebody could step around by
	 * selecting all and pressing paste.
	 *
	 * @var int
	 */
	const MAX_BYTES = WPCPM_Institution_Import::MAX_BYTES;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_CHECK, array( __CLASS__, 'handle_check' ) );
		add_action( 'admin_post_' . self::ACTION_CANCEL, array( __CLASS__, 'handle_cancel' ) );
		add_action( 'admin_post_' . self::ACTION_CONFIRM, array( __CLASS__, 'handle_confirm' ) );
		add_action( 'admin_post_' . self::ACTION_CONTINUE, array( __CLASS__, 'handle_continue' ) );
	}

	/**
	 * Whether this site takes imports at all.
	 *
	 * Off by default, like the application form. A school that has never been told about this
	 * seeing an upload box on its dashboard would be an invitation to guess at what the program
	 * wants, and the answer to that is a conversation rather than a form.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) WPCPM_Settings::get_value( 'import_enabled' );
	}

	/**
	 * Draw the import section: either the preview of a staged batch, or the form.
	 *
	 * `$context` is taken and not read. Every card on this page is called the same way by
	 * `WPCPM_Institutions_Dashboard::card()`, and a section that took a different shape would
	 * be a special case in that loop for no gain: this one needs the cohort filter and the
	 * manager flag that context carries about as much as the agreement panel does, which is
	 * not at all.
	 *
	 * @param string $record  Airtable Institutions record ID, already resolved by the page.
	 * @param array  $context The dashboard's context. Unused, and part of the shared shape.
	 *
	 * phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
	 */
	public static function render( $record, array $context = array() ) {
		if ( ! self::enabled() || ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			return;
		}

		// The same question the handlers ask, asked again here so the form is not drawn to a
		// reader who would be refused the moment they pressed it. A control that leads to a
		// refusal teaches somebody to distrust the screen.
		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_ADD_STUDENT,
			WPCPM_Institution_Policy::subject_institution( $record )
		);

		if ( empty( $decision['allowed'] ) ) {
			return;
		}

		// Staged or part way through being created: both are a list this school has in hand,
		// and the preview is what shows either of them.
		$staged = WPCPM_Institution_Import::active_for( $record );

		// **Read once, here, and carried down.** The disclosure has to know whether there is a
		// message before the message is printed, and `WPCPM_Flash::take()` empties the channel.
		// It memoizes per request, so asking twice does work in production; relying on that
		// made the behavior depend on a subtlety two files away, and a test harness that
		// simulates several requests in one process could not honestly reproduce it. One read
		// and one argument is less to know.
		$flash = WPCPM_Flash::take( self::FLASH );
		$flash = is_array( $flash ) ? $flash : array();
		$said  = ! empty( $flash['status'] ) ? (string) $flash['status'] : '';

		// What a refused check kept of the form, taken here whichever branch is drawn, so a list
		// that is waiting does not leave the typing in the account's meta to fill a later form.
		$kept = WPCPM_Flash::kept( self::KEPT_FORM . $record );

		$finished = ( 0 === $staged && ! empty( $flash['detail']['batch'] ) ) ? (int) $flash['detail']['batch'] : 0;

		// **The card is the Enroll students view's content**, drawn with the shared parts (Institution Dashboard, Task 17): the view's
		// head already says "Enroll students", so the card prints no head of its own and no fold, and its block starts at
		// the head's edge, with the anchor every link and way back lands on.
		echo '<section class="wpcpm-ui-block" id="wpcpm-import">';

		// A checked list its reader asked to correct: the form again, holding what was typed for it, in the list's place.
		$typed = $staged > 0 && absint( WPCPM_Request::text( self::ARG_CORRECT ) ) === $staged ? self::typed_for( $staged, $record ) : array();

		// The form's two pages, one student and a list; a list in hand and an outcome take the place of both.
		$pages = 0 === $staged && 0 === $finished ? self::pages() : array();
		$page  = array() !== $typed ? $typed['page'] : WPCPM_Institutions_Dashboard::page_shown( WPCPM_Institutions_Dashboard::VIEW_ENROLL, $pages );

		echo WPCPM_Institutions_Dashboard::pages_row( WPCPM_Institutions_Dashboard::VIEW_ENROLL, __( 'Enroll students', 'wpcredits-program-manager' ), $pages, $page, current_user_can( WPCPM_Roles::CAP_MANAGE ) ? (string) $record : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().

		// A refusal of the form is said at the form, after its intro and directly over it (Gate B round 2, F2); every
		// other outcome, and a refusal while a list is in hand, at the block's top.
		$at_form = ( 0 === $staged || array() !== $typed ) && 0 === $finished && '' !== $said && 'error' === self::tone( $said );

		// A check that came to nobody has no next step to promise: its message is the sentence over the list, said once.
		$list   = 'checked' === $said && $staged > 0 ? WPCPM_Institution_Import::batch( $staged ) : null;
		$nobody = is_array( $list ) && ! self::can_create( $list ) ? self::waiting_sentence( $staged, $record, $list ) : '';

		if ( '' !== $nobody ) {
			echo WPCPM_Dashboard_Card::message( 'info', $nobody, 'wpcpm-import__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
		} elseif ( ! $at_form ) {
			self::render_message( $flash );
		}

		if ( array() !== $typed ) {
			// A refused check of the corrected list keeps its own answers; the list's come back where there are none.
			self::render_form( $record, $page, empty( $kept['values'] ) ? array( 'values' => $typed['values'] ) : $kept, $at_form ? $flash : array(), $staged );
		} else {
			self::render_state( $staged, $finished, $record, $page, $kept, $at_form ? $flash : array(), '' !== $nobody );
		}

		echo '</section>';
	}
	// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	// phpcs:enable VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable

	/**
	 * The form's pages (short pages, 1.123.145): the two ways to enroll students, each a whole form with its own button.
	 * A form that offered both at once was a page and a half long, and left a school to work out which of its boxes to
	 * leave empty.
	 *
	 * @return array<string, array{label: string}> Page key to its words, as `WPCPM_Institutions_Dashboard::pages_row()`
	 *                                             takes them.
	 */
	private static function pages() {
		return array(
			WPCPM_Institutions_Dashboard::PAGE_ONE  => array( 'label' => __( 'One student', 'wpcredits-program-manager' ) ),
			WPCPM_Institutions_Dashboard::PAGE_LIST => array( 'label' => __( 'A list', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * What was typed for a checked list of a school, as the form's answers by field: the program, the dates and the tick
	 * with it. Asked behind the card's own question, whether the reader may add students here, as the list itself is.
	 *
	 * @param int    $batch_id The checked list.
	 * @param string $record   Institutions record ID the page is showing.
	 * @return array{page:string,values:array<string,string>}|array{} Empty when there is nothing to correct.
	 */
	private static function typed_for( $batch_id, $record ): array {
		$batch = WPCPM_Institution_Import::batch( $batch_id );
		$typed = is_array( $batch ) && $batch['institution'] === $record ? WPCPM_Institution_Import::typed( $batch_id ) : array();

		if ( array() === $typed || ! array_key_exists( $typed['page'], self::pages() ) ) {
			return array();
		}

		$typed['values'] += array(
			'program'  => (string) ( $batch['values']['status'] ?? '' ),
			'start'    => (string) ( $batch['values']['start'] ?? '' ),
			'end'      => (string) ( $batch['values']['end'] ?? '' ),
			'notified' => empty( $batch['values']['notified'] ) ? '' : '1',
		);

		return $typed;
	}

	/**
	 * The address of this card, for the school the page is showing.
	 *
	 * @param string $record Institutions record ID.
	 * @param array  $args   More of the address.
	 * @return string
	 */
	private static function here_url( $record, array $args = array() ): string {
		return WPCPM_Institutions_Dashboard::card_url( 'import', current_user_can( WPCPM_Roles::CAP_MANAGE ) ? (string) $record : '', '', $args );
	}

	/**
	 * The card's one state: a list in hand (checked, or being created), the outcome of one just
	 * finished, or the form.
	 *
	 * @param int    $staged   The batch in hand, or 0.
	 * @param int    $finished The batch the last press finished, or 0.
	 * @param string $record   Institutions record ID.
	 * @param string $page     The form's page shown, a key of `pages()`.
	 * @param array  $kept     What a refused check kept of the form.
	 * @param array  $refusal  The flash of a refusal the form says over itself, or none.
	 * @param bool   $told     Whether the message over the list said its sentence already.
	 */
	private static function render_state( $staged, $finished, $record, $page, array $kept, array $refusal = array(), $told = false ) {
		if ( $staged > 0 ) {
			self::render_preview( $staged, $record, $told );
		} elseif ( $finished > 0 ) {
			self::render_outcome( $finished, $record );
		} else {
			self::render_form( $record, $page, $kept, $refusal );
		}
	}

	/**
	 * A form's hidden fields: the nonce and the page it was drawn on, with no id (`WPCPM_UI::nonce()`), since two of
	 * these forms sit side by side in one row; the handler's action and, for a list, its batch.
	 *
	 * @param string   $nonce  The nonce's action.
	 * @param string   $action The `admin_post_` action.
	 * @param int|null $batch  The batch the form acts on, or null for none.
	 */
	private static function render_hidden( $nonce, $action, $batch = null ) {
		echo WPCPM_UI::nonce( (string) $nonce ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().

		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );

		if ( null !== $batch ) {
			printf( '<input type="hidden" name="batch" value="%d" />', (int) $batch );
		}
	}

	/**
	 * Markup a callable prints, as a string.
	 *
	 * @param callable $draw Prints markup.
	 * @return string
	 */
	private static function captured( callable $draw ) {
		ob_start();
		$draw();
		return (string) ob_get_clean();
	}

	/**
	 * The address every form on this card posts to.
	 *
	 * For an administrator it names the institution the page is showing, because a press that
	 * acts on nothing, such as Cancel on a list another tab has already thrown away, has no
	 * batch to read its institution from, and a post to `admin-post.php` carries the form's
	 * fields and none of the query string of the page it was on. Without it that press lands
	 * on the first institution with a member. A member's form posts to the bare address: their
	 * own membership places them. A press that acts on something still takes its institution
	 * from the batch and never from this address, unless what it acted on names no institution.
	 *
	 * @param string $record Institutions record ID the page is showing.
	 * @return string
	 */
	private static function post_url( $record ) {
		$url    = admin_url( 'admin-post.php' );
		$record = trim( (string) $record );

		if ( '' !== $record && current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			$url = add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, $record, $url );
		}

		return $url;
	}

	/**
	 * The form itself.
	 *
	 * The batch-wide answers come first, because they are properties of the whole import
	 * rather than of a student: the program somebody is joining and the term they start are
	 * chosen once, and a file carrying its own copy of either may only agree.
	 *
	 * The switcher travels on the action address for an administrator, and only for one: the
	 * check works out which institution it is acting for from the request, and a post to
	 * `admin-post.php` carries the form's fields and none of the query string of the page it
	 * was on. Without it an administrator viewing any institution but their fallback meets a
	 * nonce keyed to a different record. A member's own membership places them, and the
	 * address stays what it was. See `post_url()`.
	 *
	 * A refused check comes back to the page it was sent from, with every answer as it was posted
	 * (1.123.58): the program, both dates, the tick, and the student's fields or the pasted list, each
	 * refused answer marked at its own control under a summary over the form. A chosen file is the one
	 * answer a browser never hands back, so its input asks for it again; a pasted list too long to keep
	 * asks for the paste again.
	 *
	 * @param string $record  Institutions record ID.
	 * @param string $page    The form's page shown, a key of `pages()`.
	 * @param array  $kept    What `WPCPM_Flash::kept()` handed back for this form.
	 * @param array  $refusal The flash of a refusal to say over the form, or none.
	 * @param int    $correct The checked list this form corrects, or 0.
	 */
	private static function render_form( $record, $page, array $kept = array(), array $refusal = array(), $correct = 0 ) {
		$typed    = isset( $kept['values'] ) && is_array( $kept['values'] ) ? $kept['values'] : array();
		$problems = isset( $kept['problems'] ) && is_array( $kept['problems'] ) ? $kept['problems'] : array();
		$value    = static function ( $field ) use ( $typed ) {
			return isset( $typed[ $field ] ) && is_scalar( $typed[ $field ] ) ? (string) $typed[ $field ] : '';
		};
		$said     = static function ( $id ) use ( $problems ) {
			return isset( $problems[ $id ] ) && is_string( $problems[ $id ] ) ? $problems[ $id ] : '';
		};
		// The programs a school may choose, asked once for either branch: the server's gated map (decision 10).
		$programs = WPCPM_Institutions::offered_programs();

		self::render_form_parts( $record, $page, $problems, $programs, $value, $said, $refusal, $correct );
	}

	/**
	 * One page's form on the shared parts (design 6.2; two pages since 1.123.145): what happens to what is sent, then the
	 * answers that hold for everybody in it, Program, Start date and End date side by side (`WPCPM_UI::columns()`), then
	 * the notified tick, a question of its own, then the page's own fields and its own button. The form posts its page, so
	 * a refusal comes back to it. A refused answer keeps its typing and its sentence under its box. A form that corrects
	 * a checked list says that the list stays until it is checked again, and has the way back to it beside its button.
	 *
	 * @param string   $record   Institutions record ID.
	 * @param string   $page     The page, a key of `pages()`.
	 * @param array    $problems The refused controls' sentences, by id.
	 * @param array    $programs The programs offered, status to label.
	 * @param callable $value    A kept answer by field name.
	 * @param callable $said     A refusal by control id.
	 * @param array    $refusal  The flash of a refusal to say over the form, after its intro, or none.
	 * @param int      $correct  The checked list this form corrects, or 0.
	 */
	private static function render_form_parts( $record, $page, array $problems, array $programs, callable $value, callable $said, array $refusal = array(), $correct = 0 ) {
		$list = WPCPM_Institutions_Dashboard::PAGE_LIST === $page;

		// That nothing is created before the reader has seen it checked is said nowhere else (the controller's ruling).
		$intro = $list ? __( 'The list is checked first. Nothing is created until you confirm on the next page.', 'wpcredits-program-manager' ) : __( 'The details are checked first. Nothing is created until you confirm on the next page.', 'wpcredits-program-manager' );

		if ( $correct > 0 ) {
			$intro = $list ? __( 'Correct the list and check it again. Until then the checked list stays as it is.', 'wpcredits-program-manager' ) : __( 'Correct the details and check them again. Until then the checked details stay as they are.', 'wpcredits-program-manager' );
		}

		echo WPCPM_UI::intro( $intro ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		self::render_message( $refusal );

		printf(
			'<form method="post" enctype="multipart/form-data" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( self::post_url( $record ) ),
			$list ? esc_attr__( 'Checking the list', 'wpcredits-program-manager' ) : esc_attr__( 'Checking the details', 'wpcredits-program-manager' )
		);

		self::render_hidden( self::ACTION_CHECK . '_' . $record, self::ACTION_CHECK );

		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Institutions_Dashboard::PAGE_ARG ), esc_attr( $page ) );

		if ( $correct > 0 ) {
			printf( '<input type="hidden" name="%1$s" value="%2$d" />', esc_attr( self::ARG_CORRECT ), (int) $correct );
		}

		echo WPCPM_Form_Errors::summary( $problems, self::field_map( $page ), array( 'level' => 3 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.

		$batch   = array();
		$batch[] = WPCPM_UI::field(
			array(
				'id'      => self::FIELD_PROGRAM,
				'name'    => 'program',
				'label'   => __( 'Program', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $programs,
				'value'   => $value( 'program' ),
				'problem' => $said( self::FIELD_PROGRAM ),
			)
		);

		$batch[] = WPCPM_UI::field(
			array(
				'id'      => self::FIELD_START,
				'name'    => 'start',
				'label'   => __( 'Start date', 'wpcredits-program-manager' ),
				'type'    => 'date',
				'need'    => 'required',
				'hint'    => __( 'The day the program begins for them, at most a year from today.', 'wpcredits-program-manager' ),
				'value'   => $value( 'start' ),
				'problem' => $said( self::FIELD_START ),
			)
		);

		// Today's label "End date, if you know it" is split (parts design 2.4): its first clause the label, Optional in words,
		// and the rest the hint, before today's hint.
		$batch[] = WPCPM_UI::field(
			array(
				'id'      => self::FIELD_END,
				'name'    => 'end',
				'label'   => __( 'End date', 'wpcredits-program-manager' ),
				'type'    => 'date',
				'need'    => 'optional',
				'hint'    => __( 'If you know it.', 'wpcredits-program-manager' ) . ' ' . __( 'After the start date, and at most a year after it.', 'wpcredits-program-manager' ),
				'value'   => $value( 'end' ),
				'problem' => $said( self::FIELD_END ),
			)
		);

		$out = WPCPM_UI::columns( $batch, 3 ) . WPCPM_UI::choices(
			array(
				'id'      => self::FIELD_NOTIFIED,
				'name'    => 'notified',
				'options' => array( '1' => self::notified_label( $page ) ),
				'checked' => $value( 'notified' ),
				'need'    => 'required',
				'problem' => $said( self::FIELD_NOTIFIED ),
			)
		);

		$buttons = array(
			WPCPM_UI::button(
				array(
					'label' => $list ? __( 'Check the list', 'wpcredits-program-manager' ) : __( 'Check the details', 'wpcredits-program-manager' ),
					'side'  => 'front',
				)
			),
		);

		if ( $correct > 0 ) {
			$buttons[] = WPCPM_UI::button(
				array(
					'label' => $list ? __( 'Back to the checked list', 'wpcredits-program-manager' ) : __( 'Back to the checked details', 'wpcredits-program-manager' ),
					'kind'  => 'quiet',
					'href'  => self::here_url( $record ),
					'side'  => 'front',
				)
			);
		}

		$out .= WPCPM_UI::columns( $list ? self::list_fields( $record, $value, $said ) : self::student_fields( $record, $value, $said ) )
			. ( $list ? self::studies_fold() : '' )
			. WPCPM_UI::actions( $buttons );

		echo $out . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts, each value through esc_html() or esc_attr() there.
	}

	/**
	 * The fields of the page One student, each on the parts.
	 *
	 * @param string   $record Institutions record ID.
	 * @param callable $value  A kept answer by field name.
	 * @param callable $said   A refusal by control id.
	 * @return string[] Escaped markup, a field each.
	 */
	private static function student_fields( $record, callable $value, callable $said ) {
		$out = array();

		foreach ( self::single_fields() as $name => $label ) {
			$options = self::options_for( $name, $record );
			$field   = array(
				'id'      => 'wpcpm-import-' . $name,
				'name'    => $name,
				'label'   => $label,
				'value'   => $value( $name ),
				'problem' => $said( 'wpcpm-import-' . $name ),
			);

			if ( in_array( $name, array( 'name', 'email' ), true ) ) {
				// Without either there is no student to check.
				$field['need'] = 'required';
				$field['type'] = 'email' === $name ? 'email' : 'text';
			}

			if ( null !== $options ) {
				// Blank first, as today: neither is required, and a picker that opens on a real answer files a cohort under it.
				$choices = array( '' => __( 'Not recorded', 'wpcredits-program-manager' ) );

				foreach ( $options as $option ) {
					$choices[ (string) $option ] = (string) $option;
				}

				$field['type']    = 'select';
				$field['options'] = $choices;
				$field['hint']    = self::tutor_hint( $name, $options );
			}

			$out[] = WPCPM_UI::field( $field );
		}

		return $out;
	}

	/**
	 * The two ways to send a list, on the page A list: the file, with the sample list's link under it, and the paste box.
	 *
	 * @param string   $record Institutions record ID.
	 * @param callable $value  A kept answer by field name.
	 * @param callable $said   A refusal by control id.
	 * @return string[] Escaped markup, a way each.
	 */
	private static function list_fields( $record, callable $value, callable $said ) {
		$file = WPCPM_UI::file(
			array(
				'id'      => self::FIELD_FILE,
				'name'    => 'list',
				'label'   => __( 'A CSV file', 'wpcredits-program-manager' ),
				'accept'  => '.csv,text/csv',
				'hint'    => self::file_hint(),
				'problem' => $said( self::FIELD_FILE ),
			)
		);

		// The sample list's link, the export class's own (see render_form()), on its line under the file box.
		if ( class_exists( 'WPCPM_Institution_Export' ) ) {
			$file .= WPCPM_UI::intro( '', '', '', '<a href="' . esc_url( WPCPM_Institution_Export::sample_url( $record ) ) . '">' . esc_html__( 'Download a sample list', 'wpcredits-program-manager' ) . '</a>' );
		}

		return array(
			'<div class="wpcpm-ui-block">' . $file . '</div>',
			WPCPM_UI::field(
				array(
					'id'      => self::FIELD_PASTE,
					'name'    => 'paste',
					'label'   => __( 'Or paste the same thing here', 'wpcredits-program-manager' ),
					'type'    => 'textarea',
					'rows'    => 6,
					'hint'    => __( 'Useful when the list is in a spreadsheet you would rather not download. If you choose a file, this box is not read.', 'wpcredits-program-manager' ),
					'value'   => $value( 'paste' ),
					'problem' => $said( self::FIELD_PASTE ),
				)
			),
		);
	}

	/**
	 * The nine fields of study as a list must spell them, in a closed fold: a page that takes a list offers no picker.
	 *
	 * @return string Escaped markup.
	 */
	private static function studies_fold() {
		return WPCPM_UI::inner_open( array( 'title' => __( 'The nine fields of study, as they must be spelled', 'wpcredits-program-manager' ) ) )
			. WPCPM_UI::checklist( WPCPM_Institution_Student_Form::choices( 'field_of_study' ) )
			. WPCPM_UI::inner_close();
	}

	/**
	 * The file box's hint: the limit, said where the file is chosen (1.123.58, IDB-16), then the format.
	 *
	 * @return string
	 */
	private static function file_hint() {
		return sprintf(
			/* translators: %s: the largest file the import reads, such as 256 KB. */
			__( 'A CSV file of %s at most.', 'wpcredits-program-manager' ),
			size_format( self::MAX_BYTES )
		)
		. ' '
		. sprintf(
			/* translators: %s: the largest number of students one import may carry. */
			__( 'A header row, then one student per line. Name and email are needed; field of study and tutor are read when they are there. Up to %s students. The file itself is not kept, only the list in it.', 'wpcredits-program-manager' ),
			number_format_i18n( WPCPM_Institution_Import::MAX_ROWS )
		);
	}

	/**
	 * The one-student fields, in the order they are asked for.
	 *
	 * @return array<string, string> Field name to label.
	 */
	private static function single_fields() {
		// **No WordPress.org profile.** Getting one is the student's own first step of
		// onboarding, after they are enrolled, so at the moment a school fills this in nobody
		// has one to give: a box for it collects blanks at best and somebody's guess at worst.
		// The CSV route still reads a `profile` column for the school that does happen to hold
		// them, because taking a value somebody has is different from asking for one they do
		// not.
		return array(
			'name'           => __( 'Full name', 'wpcredits-program-manager' ),
			'email'          => __( 'Email address', 'wpcredits-program-manager' ),
			'field_of_study' => __( 'Field of study', 'wpcredits-program-manager' ),
			'tutor'          => __( 'Tutor', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The words of the tick, which is its own label.
	 *
	 * @param string $page The form's page, a key of `pages()`: one student's sentence, or the list's.
	 * @return string
	 */
	private static function notified_label( $page ) {
		if ( WPCPM_Institutions_Dashboard::PAGE_LIST !== $page ) {
			return __( 'This student has been notified that their name and email address are shared with the WordPress Foundation for the WordPress Credits Program.', 'wpcredits-program-manager' );
		}

		return __( 'These students have been notified that their name and email address are shared with the WordPress Foundation for the WordPress Credits Program.', 'wpcredits-program-manager' );
	}

	/**
	 * The controls a refused check can mark, in the form's order, each with its id and its label,
	 * for `WPCPM_Form_Errors::summary()` (1.123.58).
	 *
	 * The end date's label is "End date", its rest the hint (Institution Dashboard, Task 17), so the summary names it by
	 * that label.
	 *
	 * @param string $page The form's page, a key of `pages()`, whose controls alone it draws.
	 * @return array<string, array{id: string, label: string}>
	 */
	private static function field_map( $page ) {
		$labels = array(
			self::FIELD_PROGRAM  => __( 'Program', 'wpcredits-program-manager' ),
			self::FIELD_START    => __( 'Start date', 'wpcredits-program-manager' ),
			self::FIELD_END      => __( 'End date', 'wpcredits-program-manager' ),
			self::FIELD_NOTIFIED => self::notified_label( $page ),
			self::FIELD_NAME     => self::single_fields()['name'],
			self::FIELD_FILE     => __( 'A CSV file', 'wpcredits-program-manager' ),
			self::FIELD_PASTE    => __( 'Or paste the same thing here', 'wpcredits-program-manager' ),
		);
		$map    = array();

		unset( $labels[ WPCPM_Institutions_Dashboard::PAGE_LIST === $page ? self::FIELD_NAME : self::FIELD_FILE ] );

		foreach ( $labels as $id => $label ) {
			$map[ $id ] = array(
				'id'    => $id,
				'label' => $label,
			);
		}

		return $map;
	}

	/**
	 * The sentence under the tutor picker while the school lists no tutor, saying where to add them, or '' for any other
	 * field or when tutors are listed. It names the Tutors section of Your institution, since no card there is called
	 * People (Stage B, Task 20).
	 *
	 * @param string        $name    The field.
	 * @param string[]|null $options What the field offers (`options_for()`).
	 * @return string
	 */
	private static function tutor_hint( $name, $options ) {
		if ( 'tutor' === $name && empty( $options ) ) {
			return __( 'No tutors are listed for your institution yet. Add them under Tutors on Your institution, and they will appear here.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * The answers a field offers, or null when it is free text.
	 *
	 * **Both lists are the base's own.** `Your field of study` is a single-select in Airtable
	 * and `create_records()` sends no typecast, so a value spelled any other way is a 422 for
	 * the whole record: a text box here is a box in which a school can only get it wrong.
	 * Tutors are the institution's own list, kept on the site (`WPCPM_Institution_Tutors`), and
	 * the list offered is that and never another school's.
	 *
	 * The file route is deliberately not held to these. A school adding a tutor the base has
	 * not heard of yet should not have their whole term refused for it, so a CSV keeps free
	 * text and the cleaner's own rules; what the picker buys is that nobody types a name into
	 * the one-student form that matches nothing.
	 *
	 * @param string $name   The field.
	 * @param string $record Institutions record ID.
	 * @return string[]|null
	 */
	private static function options_for( $name, $record ) {
		if ( 'field_of_study' === $name ) {
			return class_exists( 'WPCPM_Institution_Student_Form' )
				? (array) WPCPM_Institution_Student_Form::choices( 'field_of_study' )
				: null;
		}

		if ( 'tutor' === $name ) {
			// **Always a picker, even when the answer is empty.** Tutors are the school's own list and
			// a free-text box invites a name that matches nobody on it, which is how the column filled
			// up with spellings in the first place. A school with none listed gets a picker holding
			// only the blank answer and the sentence beside it saying where to add them, which is a
			// truer thing to show than a box implying the site will take whatever they type.
			return WPCPM_Institution_Import::tutors( $record );
		}

		return null;
	}

	/**
	 * The sentence the card prints above a checked list not yet created (how many of its rows can be created) or
	 * above a creation in progress (how far it is), which the Institution Dashboard's Overview reads as its
	 * waiting row's why. Not escaped: a caller escapes it where it prints it.
	 *
	 * @param int    $batch_id The batch, as `WPCPM_Institution_Import::active_for()` finds it.
	 * @param string $record   The Institutions record ID the sentence is asked for: another school's batch says nothing.
	 * @param array  $batch    The batch, when the caller has already read it (`WPCPM_Institution_Import::batch()`),
	 *                         so it is not read again; read here when empty or of another number.
	 * @return string '' for a number that is no batch, a batch of another school, or a batch neither checked nor
	 *                being created.
	 */
	public static function waiting_sentence( int $batch_id, string $record, array $batch = array() ): string {
		if ( ! isset( $batch['id'] ) || (int) $batch['id'] !== $batch_id ) {
			$batch = WPCPM_Institution_Import::batch( $batch_id );
		}

		if ( ! is_array( $batch ) || '' === $record || $batch['institution'] !== $record || ! in_array( $batch['state'], array( WPCPM_Institution_Import::STATE_STAGED, WPCPM_Institution_Import::STATE_CREATING ), true ) ) {
			return '';
		}

		return self::batch_sentence( $batch );
	}

	/**
	 * The sentence over a batch already read, as the card prints it: how far a creation in progress is, and for
	 * a batch in any other state how many of its rows can be created and how many are on the roster already, and, when
	 * no row can be created, that nobody was added. `waiting_sentence()` asks it for a waiting batch, and the card that holds the
	 * batch prints it without reading the batch again.
	 *
	 * @param array $batch The batch.
	 * @return string
	 */
	private static function batch_sentence( array $batch ) {
		$rows = $batch['rows'];

		if ( WPCPM_Institution_Import::STATE_CREATING === $batch['state'] ) {
			$tally = WPCPM_Institution_Create::tally( $rows );

			return sprintf(
				/* translators: 1: students created so far, 2: how many are still to come. */
				__( '%1$s created so far. %2$s still to create.', 'wpcredits-program-manager' ),
				number_format_i18n( $tally['created'] ),
				number_format_i18n( WPCPM_Institution_Create::remaining( $rows ) )
			);
		}

		$here = self::already_here( $rows );

		// Nobody in the list is new to this school: how many rows can be created would answer a question nobody asked.
		if ( '' !== $here && self::counts_here( $rows ) === count( $rows ) ) {
			return $here . ' ' . __( 'Nobody was added.', 'wpcredits-program-manager' );
		}

		$counts = self::counts( $rows );
		$said   = sprintf(
			/* translators: 1: how many students would be created, 2: how many rows the list held. */
			__( '%1$s of %2$s rows can be created.', 'wpcredits-program-manager' ),
			number_format_i18n( $counts['ok'] ),
			number_format_i18n( count( $rows ) )
		) . ( '' !== $here ? ' ' . $here : '' );
		$less = count( array_filter( array_map( array( __CLASS__, 'left_out' ), $rows ) ) );

		if ( $less > 0 ) {
			$said .= ' ' . sprintf(
				/* translators: %s: how many of the rows that can be created leave a detail out. */
				_n( '%s row leaves something out.', '%s rows leave something out.', $less, 'wpcredits-program-manager' ),
				number_format_i18n( $less )
			);
		}

		return self::can_create( $batch ) ? $said : $said . ' ' . __( 'Nobody was added.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether a checked list holds a row that can be created. The one answer behind the button that creates them, the
	 * sentence and the message over the list, and the Overview's row with the number in the menu: a list in which nobody
	 * can be created asks its reader for nothing.
	 *
	 * @param array $batch A batch, as `WPCPM_Institution_Import::batch()` reads it.
	 * @return bool
	 */
	public static function can_create( array $batch ): bool {
		return self::counts( isset( $batch['rows'] ) && is_array( $batch['rows'] ) ? $batch['rows'] : array() )['ok'] > 0;
	}

	/**
	 * Whether a checked row is a student of this school's roster already. A program record with no enrollment is not: its
	 * verdict is the same, and an Administrator has to complete it.
	 *
	 * @param array $row A checked row.
	 * @return bool
	 */
	private static function is_here( array $row ) {
		return isset( $row['verdict'] ) && WPCPM_Institution_Import::EXISTS_HERE === $row['verdict'] && empty( $row['detail']['reports_only'] );
	}

	/**
	 * How many of a list's rows are students of this school's roster already.
	 *
	 * @param array $rows Checked rows.
	 * @return int
	 */
	private static function counts_here( array $rows ) {
		return count( array_filter( $rows, array( __CLASS__, 'is_here' ) ) );
	}

	/**
	 * The sentence about the students of a list who are on this school's roster already: enrolled, when that is the state
	 * of every one of them, and otherwise on the roster, since one who left or paused is not enrolled.
	 *
	 * @param array $rows Checked rows.
	 * @return string '' when there is none.
	 */
	private static function already_here( array $rows ) {
		$here     = array_filter( $rows, array( __CLASS__, 'is_here' ) );
		$count    = count( $here );
		$enrolled = array_filter(
			$here,
			static function ( $row ) {
				return isset( $row['detail']['status'] ) && WPCPM_Enrollment_States::words( WPCPM_Enrollment_States::ENROLLED ) === $row['detail']['status'];
			}
		);

		if ( 0 === $count ) {
			return '';
		}

		if ( count( $enrolled ) === $count ) {
			return 1 === count( $rows )
				? __( 'This student is already enrolled.', 'wpcredits-program-manager' )
				/* translators: %s: how many of the list's students are enrolled at the school already. */
				: sprintf( _n( '%s student is already enrolled.', '%s students are already enrolled.', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );
		}

		return 1 === count( $rows )
			? __( 'This student is already on your roster.', 'wpcredits-program-manager' )
			/* translators: %s: how many of the list's students are on the school's roster already. */
			: sprintf( _n( '%s student is already on your roster.', '%s students are already on your roster.', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );
	}

	/**
	 * What a row that can be created leaves out, a sentence each: what was typed, and why it is not kept (1.123.160).
	 * Not escaped. None for a row that is not created, which says why in place of its verdict, and none for a list
	 * checked before the import kept what was typed.
	 *
	 * @param array $row A checked row.
	 * @return string[]
	 */
	private static function left_out( array $row ) {
		$verdict = isset( $row['verdict'] ) ? (string) $row['verdict'] : WPCPM_Institution_Import::OK;

		if ( empty( $row['left_out'] ) || ! in_array( $verdict, array( WPCPM_Institution_Import::OK, WPCPM_Institution_Import::NEAR_NAME ), true ) ) {
			return array();
		}

		$words = array(
			/* translators: %s: what was typed for the WordPress.org profile. */
			'profile_unreadable'     => __( 'Left out: the profile "%s" is not a WordPress.org username or profile address.', 'wpcredits-program-manager' ),
			/* translators: %s: what was typed for the field of study. */
			'field_of_study_unknown' => __( 'Left out: the field of study "%s" is not one of the nine.', 'wpcredits-program-manager' ),
			/* translators: %s: what was typed for the tutor. */
			'tutor_formula'          => __( 'Left out: the tutor "%s" starts with =, +, @ or a minus sign, which a spreadsheet reads as a formula.', 'wpcredits-program-manager' ),
			/* translators: %s: what was typed for the tutor. */
			'tutor_control'          => __( 'Left out: the tutor "%s" has a line break, a tab or a | in it.', 'wpcredits-program-manager' ),
			/* translators: 1: what was typed for the tutor, 2: the longest a tutor's name may be, in characters. */
			'tutor_too_long'         => __( 'Left out: the tutor "%1$s" is longer than %2$s characters.', 'wpcredits-program-manager' ),
		);
		$out   = array();

		foreach ( (array) $row['left_out'] as $why => $typed ) {
			if ( isset( $words[ $why ] ) ) {
				$out[] = sprintf( $words[ $why ], (string) $typed, number_format_i18n( WPCPM_Institution_Import::MAX_TUTOR ) );
			}
		}

		return $out;
	}

	/**
	 * The preview of a staged batch.
	 *
	 * **Every row is shown, including the ones that will not be created.** A school that sent
	 * thirty students and is about to get twenty-seven has to be told which three and why, on
	 * the same screen and before anything happens, rather than reading a total afterwards and
	 * guessing.
	 *
	 * @param int    $batch_id The staged batch.
	 * @param string $record   Institutions record ID, for the nonce and for the forms' address.
	 * @param bool   $told     Whether the message over the list said its sentence already.
	 */
	private static function render_preview( $batch_id, $record, $told = false ) {
		$batch = WPCPM_Institution_Import::batch( $batch_id );

		if ( ! is_array( $batch ) || $batch['institution'] !== $record ) {
			return;
		}

		if ( WPCPM_Institution_Import::STATE_CREATING === $batch['state'] ) {
			self::render_progress( $batch, $record );

			return;
		}

		$counts   = self::counts( $batch['rows'] );
		$question = self::confirm_question( $batch, $counts['ok'] );

		self::render_preview_parts( (int) $batch_id, $batch, $question, $record, $told );
	}

	/**
	 * The check on the shared parts (design 6.2): today's count sentence, the ignored columns line, the check table, then
	 * today's question and one row holding Create these student records (primary, asking it first), Correct the list, which
	 * opens the form with what was typed, and Discard and start again, which opens it empty. No student is on record yet, so
	 * neither is drawn as a danger. With nobody to create, correcting is what there is to do, and the primary button.
	 *
	 * @param int    $batch_id The staged batch.
	 * @param array  $batch    The batch.
	 * @param string $question The question Create asks, or '' when no row can be created.
	 * @param string $record   Institutions record ID the page is showing.
	 * @param bool   $told     Whether the message over the list said its sentence already.
	 */
	private static function render_preview_parts( $batch_id, array $batch, $question, $record, $told = false ) {
		$out = $told ? '' : WPCPM_UI::intro( self::batch_sentence( $batch ) );

		if ( '' !== self::unknown_sentence( $batch ) ) {
			$out .= WPCPM_UI::intro( self::unknown_sentence( $batch ), 'muted' );
		}

		$out  .= self::rows_table( $batch['rows'] );
		$forms = array();

		if ( '' !== $question ) {
			$out .= WPCPM_UI::intro( '', '', '', self::question_html( $batch, $question ) );

			$forms[] = sprintf(
				'<form method="post" action="%1$s" data-wpcpm-confirm="%2$s" data-wpcpm-once data-wpcpm-busy="%3$s">',
				esc_url( self::post_url( $record ) ),
				esc_attr( $question ),
				esc_attr__( 'Creating the records', 'wpcredits-program-manager' )
			) . self::captured(
				static function () use ( $batch_id ) {
					self::render_hidden( WPCPM_Institution_Create::confirm_action( $batch_id ), self::ACTION_CONFIRM, $batch_id );
				}
			) . WPCPM_UI::button(
				array(
					'label' => __( 'Create these student records', 'wpcredits-program-manager' ),
					'side'  => 'front',
				)
			) . '</form>';
		}

		$typed = WPCPM_Institution_Import::typed( $batch_id );

		if ( array() !== $typed ) {
			$forms[] = WPCPM_UI::button(
				array(
					'label' => WPCPM_Institutions_Dashboard::PAGE_ONE === $typed['page'] ? __( 'Correct the details', 'wpcredits-program-manager' ) : __( 'Correct the list', 'wpcredits-program-manager' ),
					'kind'  => '' !== $question ? 'secondary' : 'primary',
					'href'  => self::here_url( $record, array( self::ARG_CORRECT => (string) $batch_id ) ),
					'side'  => 'front',
				)
			);
		}

		$forms[] = sprintf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( self::post_url( $record ) ),
			esc_attr__( 'Discarding', 'wpcredits-program-manager' )
		) . self::captured(
			static function () use ( $batch_id ) {
				self::render_hidden( self::ACTION_CANCEL . '_' . $batch_id, self::ACTION_CANCEL, $batch_id );
			}
		) . WPCPM_UI::button(
			array(
				'label' => __( 'Discard and start again', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'side'  => 'front',
			)
		) . '</form>';

		echo $out . WPCPM_UI::actions( $forms ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and above.
	}

	/**
	 * The line naming the columns a list carried that the import does not read, or '' when it carried none.
	 *
	 * @param array $batch The batch.
	 * @return string
	 */
	private static function unknown_sentence( array $batch ) {
		if ( empty( $batch['unknown'] ) ) {
			return '';
		}

		return sprintf(
			/* translators: %s: the column headings the import did not read. */
			__( 'Columns this import does not read, and ignored: %s', 'wpcredits-program-manager' ),
			implode(
				', ',
				array_map(
					static function ( $heading ) {
						return sanitize_text_field( $heading );
					},
					$batch['unknown']
				)
			)
		);
	}

	/**
	 * The question Create asks first, and the sentence it makes somebody read, or '' when nothing can be created.
	 *
	 * **Everything that is about to happen, and everything that is not.** The count, the
	 * institution's own program and start date, that no mail goes out now, when the student
	 * will hear from anybody, and the one instruction that prevents the duplicate this plugin
	 * cannot close: a student who is imported and then sent to the public registration form
	 * creates a second record under their own hand, and no ladder here can tell that from a
	 * new enrollment.
	 *
	 * Nothing to create is not a button. A school whose whole list was blocked reads the rows and
	 * throws the list away; a Confirm here would do nothing and would teach them that the button
	 * sometimes does nothing. Both branches ask this, so the rule is written once.
	 *
	 * @param array $batch    The batch.
	 * @param int   $creating How many rows would be created.
	 * @return string
	 */
	private static function confirm_question( array $batch, $creating ) {
		if ( ! self::can_create( $batch ) ) {
			return '';
		}

		$values = isset( $batch['values'] ) && is_array( $batch['values'] ) ? $batch['values'] : array();

		return sprintf(
			/* translators: 1: how many student records, 2: the program's name, 3: the start date. */
			__( 'Create %1$s student records on the %2$s program, starting %3$s. No email is sent now. The program emails each student when their place is set up, and they receive their login when their account is created. Do not send these students to the registration form; it would create a second record.', 'wpcredits-program-manager' ),
			number_format_i18n( $creating ),
			WPCPM_Program::label( isset( $values['status'] ) ? (string) $values['status'] : '' ),
			self::start_day( $batch )
		);
	}

	/**
	 * A batch's start date in words, as the rest of the site writes a day.
	 *
	 * Noon in UTC, so the day is the one typed whatever the site's clock says.
	 *
	 * @param array $batch The batch.
	 * @return string '' when the batch holds none.
	 */
	private static function start_day( array $batch ) {
		$at = strtotime( (string) ( $batch['values']['start'] ?? '' ) . ' 12:00:00 UTC' );

		return ! empty( $batch['values']['start'] ) && false !== $at ? (string) wp_date( (string) get_option( 'date_format', 'F j, Y' ), $at, new DateTimeZone( 'UTC' ) ) : '';
	}

	/**
	 * The question as the parts print it: escaped, its start date one run that never breaks (`WPCPM_UI::whole()`).
	 *
	 * @param array  $batch    The batch.
	 * @param string $question The question.
	 * @return string Escaped markup.
	 */
	private static function question_html( array $batch, $question ) {
		$html  = esc_html( $question );
		$start = esc_html( self::start_day( $batch ) );
		$at    = '' !== $start ? strrpos( $html, $start ) : false;

		// The date is the sentence's last placeholder, so its last occurrence is the date.
		return false === $at ? $html : substr( $html, 0, $at ) . WPCPM_UI::whole( self::start_day( $batch ) ) . substr( $html, $at + strlen( $start ) );
	}

	/**
	 * A batch part way through, and the control that carries it on.
	 *
	 * Continue is offered as well as the scheduled continuation, not instead of it. Cron on a
	 * quiet site runs when somebody visits, which for an institution's dashboard may be
	 * tomorrow; a person watching a half-finished import should not have to wait for a visitor.
	 *
	 * On the parts: today's two sentences, the rows not created as the check table, Continue (secondary).
	 *
	 * @param array  $batch  The batch being created.
	 * @param string $record Institutions record ID the page is showing.
	 */
	private static function render_progress( array $batch, $record ) {
		echo WPCPM_UI::intro( self::batch_sentence( $batch ) ) . WPCPM_UI::intro( self::progress_note(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		self::render_exceptions( $batch['rows'] );

		// Continue creates the next records, so it says the words Confirm says while it works.
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( self::post_url( $record ) ),
			esc_attr__( 'Creating the records', 'wpcredits-program-manager' )
		);
		self::render_hidden( WPCPM_Institution_Create::continue_action( $batch['id'] ), self::ACTION_CONTINUE, (int) $batch['id'] );

		$continue = WPCPM_UI::button(
			array(
				'label' => __( 'Continue', 'wpcredits-program-manager' ),
				'kind'  => 'secondary',
				'side'  => 'front',
			)
		);

		echo WPCPM_UI::actions( array( $continue ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		echo '</form>';
	}

	/**
	 * Said rather than left to be worked out from a button that is not there: a batch with records behind it cannot be
	 * thrown away, because deleting the post would leave those students with a `Site import key` pointing at a batch that
	 * no longer exists.
	 *
	 * @return string
	 */
	private static function progress_note() {
		return __( 'This import has already created records, so it cannot be discarded. It carries on by itself, and Continue picks it up now.', 'wpcredits-program-manager' );
	}

	/**
	 * What one row shows: its line, its name (today's words for none), its address, what happens to it, and what of it
	 * is left out.
	 *
	 * @param array $row A checked row.
	 * @return array{line: int, name: string, named: bool, email: string, says: string, less: string[]}
	 */
	private static function row_cells( array $row ) {
		$named = isset( $row['name'] ) && '' !== $row['name'];

		return array(
			'line'  => isset( $row['line'] ) ? (int) $row['line'] : 0,
			'name'  => $named ? (string) $row['name'] : __( '(no name)', 'wpcredits-program-manager' ),
			'named' => $named,
			'email' => isset( $row['email'] ) ? (string) $row['email'] : '',
			'says'  => self::verdict_sentence( $row ),
			'less'  => self::left_out( $row ),
		);
	}

	/**
	 * The check table's columns (design 6): Line, Name, Email address (a token: it may break anywhere), What happens.
	 *
	 * @return array[]
	 */
	private static function check_columns() {
		return array(
			array(
				'key'   => 'line',
				'label' => __( 'Line', 'wpcredits-program-manager' ),
				'kind'  => 'num',
			),
			array(
				'key'   => 'name',
				'label' => __( 'Name', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			array(
				'key'   => 'email',
				'label' => __( 'Email address', 'wpcredits-program-manager' ),
				'kind'  => 'token',
			),
			array(
				'key'   => 'says',
				'label' => __( 'What happens', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
		);
	}

	/**
	 * Rows as the check table on the parts: each row's line, its name through `WPCPM_UI::breakable()` (today's words in
	 * the empty kind when it has none), its address and what happens to it, in words, each detail left out on a line under
	 * that. It stacks under 800px of main area.
	 *
	 * @param array $rows Checked rows.
	 * @return string Escaped markup.
	 */
	private static function rows_table( array $rows ) {
		$columns = self::check_columns();
		$out     = WPCPM_UI::table_open( $columns );

		foreach ( $rows as $row ) {
			$cells = self::row_cells( $row );
			$less  = '';

			foreach ( $cells['less'] as $line ) {
				$less .= WPCPM_UI::cell_sub( '', WPCPM_UI::breakable( $line ) );
			}

			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns[0], esc_html( number_format_i18n( $cells['line'] ) ) )
				. WPCPM_UI::cell( $columns[1], WPCPM_UI::breakable( $cells['name'] ), $cells['named'] ? '' : 'empty' )
				. WPCPM_UI::cell( $columns[2], esc_html( $cells['email'] ) )
				. WPCPM_UI::cell( $columns[3], esc_html( $cells['says'] ) . $less )
				. WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * What a finished import did, once, on the way back from it.
	 *
	 * Shown from the flash rather than from a query for a finished batch, because a batch that
	 * has stopped must not keep a school from importing again: what they need after a stopped
	 * import is to send the rest of the list, and the students already created are caught by
	 * the duplicate ladder because each was put on this roster the moment it was made.
	 *
	 * @param int    $batch_id The batch the flash named.
	 * @param string $record   Institutions record ID, to check the batch is this school's.
	 */
	private static function render_outcome( $batch_id, $record ) {
		$batch = WPCPM_Institution_Import::batch( $batch_id );

		if ( ! is_array( $batch ) || $batch['institution'] !== $record ) {
			return;
		}

		$tally = WPCPM_Institution_Create::tally( $batch['rows'] );
		$said  = sprintf(
			/* translators: 1: students created, 2: rows not created, 3: rows the program records refused. */
			__( '%1$s created, %2$s blocked, %3$s failed.', 'wpcredits-program-manager' ),
			number_format_i18n( $tally['created'] ),
			number_format_i18n( $tally['blocked'] ),
			number_format_i18n( $tally['failed'] )
		);

		echo WPCPM_UI::intro( $said ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		self::render_exceptions( $batch['rows'] );
	}

	/**
	 * The rows of a batch that did not simply get created.
	 *
	 * Only those: a list of two hundred students who were created exactly as asked is a list
	 * nobody reads, and burying the three that were not in it is how a school comes back a
	 * week later asking where somebody went. On the parts they are the check table.
	 *
	 * @param array $rows The batch's rows.
	 */
	private static function render_exceptions( array $rows ) {
		$shown = array();

		foreach ( $rows as $row ) {
			$state = WPCPM_Institution_Create::state_of( $row );

			if ( in_array( $state, array( WPCPM_Institution_Create::ROW_FAILED, WPCPM_Institution_Create::ROW_BLOCKED ), true ) ) {
				$shown[] = $row;
			}
		}

		if ( empty( $shown ) ) {
			return;
		}

		echo self::rows_table( $shown ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in rows_table().
	}

	/**
	 * What one row says to the school, before creating and after it.
	 *
	 * A row the base refused says so in the base's own words: that message is the only account
	 * of what went wrong with that one student, and a paraphrase would cost a program manager
	 * the clue. A row whose answer changed between the preview somebody read and the moment it
	 * was about to be created is prefaced with that fact, because otherwise a school reads a
	 * refusal on a line the screen told them ten seconds earlier was ready.
	 *
	 * @param array $row A checked row.
	 * @return string
	 */
	private static function verdict_sentence( array $row ) {
		if ( WPCPM_Institution_Create::ROW_FAILED === WPCPM_Institution_Create::state_of( $row ) ) {
			return sprintf(
				/* translators: %s: the message the program records answered with, word for word. */
				__( 'The program records refused this row: %s', 'wpcredits-program-manager' ),
				isset( $row['error'] ) ? (string) $row['error'] : ''
			);
		}

		if ( empty( $row['changed'] ) ) {
			return self::sentence_for( $row );
		}

		return sprintf(
			/* translators: %s: the sentence describing what the second check found. */
			__( 'Checked again just before creating, and the answer had changed. %s', 'wpcredits-program-manager' ),
			self::sentence_for( $row )
		);
	}

	/**
	 * What one row's verdict says to the school.
	 *
	 * **The blocked sentence is one sentence and is written once, here.** It is the same
	 * whether the address belongs to a student at another university, to a row nobody has
	 * linked, or to an account on this site: answering those separately would let anybody who
	 * can paste three hundred addresses read three hundred answers about who is in the
	 * program. The reason is on the batch for a program manager, and never on this screen.
	 *
	 * @param array $row A checked row.
	 * @return string
	 */
	private static function sentence_for( array $row ) {
		$verdict = isset( $row['verdict'] ) ? (string) $row['verdict'] : WPCPM_Institution_Import::OK;
		$detail  = isset( $row['detail'] ) && is_array( $row['detail'] ) ? $row['detail'] : array();

		if ( WPCPM_Institution_Import::OK === $verdict ) {
			return __( 'Ready to create.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Institution_Import::BLOCKED === $verdict ) {
			return __( 'This student cannot be imported from here. Ask an Administrator.', 'wpcredits-program-manager' );
		}

		if ( WPCPM_Institution_Import::DUPLICATE_FILE === $verdict ) {
			return sprintf(
				/* translators: %s: another line number in the same file. */
				__( 'The same person as line %s in this list. Neither is created.', 'wpcredits-program-manager' ),
				number_format_i18n( isset( $row['duplicate_of'] ) ? (int) $row['duplicate_of'] : 0 )
			);
		}

		if ( WPCPM_Institution_Import::EXISTS_HERE === $verdict ) {
			if ( ! empty( $detail['reports_only'] ) ) {
				return __( 'This student has a program record but no enrollment record. An Administrator needs to complete it.', 'wpcredits-program-manager' );
			}

			// A list checked before the site kept the record holds no status for a student nobody had decided about.
			if ( '' === trim( isset( $detail['status'] ) ? (string) $detail['status'] : '' ) ) {
				return sprintf(
					/* translators: %s: the student's name as the program holds it. */
					__( 'Already on your roster: %s.', 'wpcredits-program-manager' ),
					isset( $detail['name'] ) ? (string) $detail['name'] : ''
				);
			}

			return sprintf(
				/* translators: 1: the student's name as the program holds it, 2: their status. */
				__( 'Already on your roster: %1$s, %2$s.', 'wpcredits-program-manager' ),
				isset( $detail['name'] ) ? (string) $detail['name'] : '',
				isset( $detail['status'] ) ? (string) $detail['status'] : ''
			);
		}

		if ( WPCPM_Institution_Import::NEAR_NAME === $verdict ) {
			return sprintf(
				/* translators: %s: a name already on this institution's roster. */
				__( 'Similar name on your roster: %s. This one will still be created.', 'wpcredits-program-manager' ),
				isset( $detail['near'] ) ? (string) $detail['near'] : ''
			);
		}

		return self::problem_sentence( $row );
	}

	/**
	 * Why a row failed cleaning, in words.
	 *
	 * Named rather than counted: a school that pasted thirty students and got twenty-eight has
	 * to be able to fix the two, and "two rows were invalid" is not something anybody can act
	 * on.
	 *
	 * @param array $row A checked row.
	 * @return string
	 */
	private static function problem_sentence( array $row ) {
		$problems = isset( $row['problems'] ) && is_array( $row['problems'] ) ? $row['problems'] : array();
		$words    = array(
			'name_missing'  => __( 'No name.', 'wpcredits-program-manager' ),
			'name_formula'  => __( 'The name starts with a character a spreadsheet reads as a formula.', 'wpcredits-program-manager' ),
			'name_control'  => __( 'The name carries a tab or a line break.', 'wpcredits-program-manager' ),
			'name_length'   => __( 'The name is too short or too long.', 'wpcredits-program-manager' ),
			'email_missing' => __( 'No email address.', 'wpcredits-program-manager' ),
			'email_invalid' => __( 'That is not an email address.', 'wpcredits-program-manager' ),
			'email_sample'  => __( 'This is the sample list\'s example student. Replace it with one of your students, or delete the row.', 'wpcredits-program-manager' ),
		);

		$said = array();

		foreach ( $problems as $problem ) {
			if ( isset( $words[ $problem ] ) ) {
				$said[] = $words[ $problem ];
			}
		}

		return empty( $said ) ? __( 'This row cannot be read.', 'wpcredits-program-manager' ) : implode( ' ', $said );
	}

	/**
	 * How many rows fall under each verdict.
	 *
	 * @param array $rows Checked rows.
	 * @return array<string, int>
	 */
	public static function counts( array $rows ) {
		$counts = array(
			'ok'      => 0,
			'blocked' => 0,
			'other'   => 0,
		);

		foreach ( $rows as $row ) {
			$verdict = isset( $row['verdict'] ) ? (string) $row['verdict'] : WPCPM_Institution_Import::OK;

			if ( WPCPM_Institution_Import::OK === $verdict || WPCPM_Institution_Import::NEAR_NAME === $verdict ) {
				++$counts['ok'];
			} elseif ( WPCPM_Institution_Import::BLOCKED === $verdict ) {
				++$counts['blocked'];
			} else {
				++$counts['other'];
			}
		}

		return $counts;
	}

	/**
	 * Check a submitted list and stage it.
	 *
	 * **The order is the module's rule and not a preference.** The institution is resolved from
	 * the reader's own stamp or from a manager's switcher and never from the form; the cheap
	 * decision refuses before anything else happens; the nonce is checked before a single
	 * request reaches Airtable; and the ceilings are claimed before a byte of the file is
	 * parsed. A cross-site post therefore costs this site nothing at all.
	 */
	public static function handle_check() {
		if ( ! self::enabled() ) {
			self::bounce( 'off' );
		}

		$institution = WPCPM_Institution_Roster::resolve_institution(
			wp_get_current_user(),
			current_user_can( WPCPM_Roles::CAP_MANAGE )
		);

		if ( '' === $institution ) {
			self::bounce( 'refused' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_ADD_STUDENT,
			WPCPM_Institution_Policy::subject_institution( $institution )
		);

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( self::ACTION_CHECK . '_' . $institution );

		// What an earlier refusal kept is stale once the form is posted again, whatever this press
		// comes to (1.123.58).
		WPCPM_Flash::forget( self::KEPT_FORM . $institution );

		// From here every way out comes back to `$institution`: the one the page resolved and the
		// nonce above is keyed to, which is what this press acted on whatever else was posted.
		// Every refusal from here keeps what was posted (`refuse()`), so the form comes back as it
		// was sent, the refused answer marked at its control.
		// Staged or being created: either is a list this school already has in hand, and a
		// second one would put two imports on one roster behind one lock. The one list let through is the checked
		// list this press corrects, which the corrected one replaces.
		$correct = self::correcting( $institution );

		if ( 0 === $correct && WPCPM_Institution_Import::active_for( $institution ) > 0 ) {
			self::refuse( 'already-staged', array(), $institution );
		}

		// The batch-wide answers first: a press refused for a date, the program or the tick costs
		// none of the checks an hour allows, which only a list that reaches the parse and the base
		// spends.
		$batch = self::batch_values();

		if ( '' !== $batch['problem'] ) {
			self::refuse( $batch['problem'], array(), $institution, $batch['field'] );
		}

		// The school's ceilings, and the account's own beside them for a member. An Administrator
		// checks for many schools, so a limit made for one school's member is not theirs: the
		// school's ceilings hold them alone. The one-student boxes reach here too, as a list of
		// one (`single_row_text()`).
		$member  = current_user_can( WPCPM_Roles::CAP_MANAGE ) ? 0 : get_current_user_id();
		$allowed = WPCPM_Institution_Import::may_check( $institution, $member );

		if ( empty( $allowed['ok'] ) ) {
			self::refuse( $allowed['problem'], array(), $institution );
		}

		$page = self::posted_page();
		$sent = self::submitted_text( $page );

		if ( is_wp_error( $sent ) ) {
			// A chosen file is the file's answer, too big or unreadable: never a fall through to
			// the paste box, which may hold a list kept from an earlier refusal, nor "nothing was
			// sent" over a file that was chosen.
			self::refuse( (string) $sent->get_error_code(), array(), $institution, self::FIELD_FILE );
		}

		if ( '' === $sent['text'] ) {
			if ( WPCPM_Institutions_Dashboard::PAGE_LIST === $page ) {
				self::refuse( 'no-list', array(), $institution );
			}

			self::refuse( 'no-student', array(), $institution, self::FIELD_NAME );
		}

		$parsed = WPCPM_Institution_Import::parse( $sent['text'], $batch['values'] );

		if ( empty( $parsed['ok'] ) ) {
			self::refuse( 'parse-' . $parsed['problem'], $parsed['detail'], $institution, $sent['field'] );
		}

		$claimed = WPCPM_Institution_Import::claim_rows( $institution, count( $parsed['rows'] ), $member );

		if ( empty( $claimed['ok'] ) ) {
			self::refuse( $claimed['problem'], array(), $institution );
		}

		$rows = WPCPM_Institution_Import::clean_rows( $parsed['rows'] );

		$settings = WPCPM_Settings::get();

		// Once the site keeps the students' and mentors' record, the list is checked against it and Airtable is asked
		// nothing: no client is built. The one-student boxes reach here too, as a list of one.
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			$checked = WPCPM_Institution_Import::check_against_record( $rows, $institution, $settings );
		} else {
			$airtable = new WPCPM_Airtable( $settings );
			$checked  = WPCPM_Institution_Import::check_against_base( $rows, $institution, $airtable, $settings );
		}

		if ( is_wp_error( $checked ) ) {
			// The base being unreachable is not a refusal, and saying so keeps a school from
			// looking for a permissions fault that does not exist.
			self::refuse( 'unreadable', array(), $institution );
		}

		WPCPM_Institution_Import::note_unimportable(
			$institution,
			get_current_user_id(),
			$checked,
			current_user_can( WPCPM_Roles::CAP_MANAGE ) ? WPCPM_Institution_Audit::GROUND_MANAGER : WPCPM_Institution_Audit::GROUND_MEMBER
		);

		// The corrected list takes the place of the one it corrects, and only now that it was checked: every refusal
		// above left that one as it was. One that has started being created meanwhile keeps its place.
		if ( $correct > 0 && ! WPCPM_Institution_Import::cancel( $correct ) && WPCPM_Institution_Import::active_for( $institution ) > 0 ) {
			self::refuse( 'already-staged', array(), $institution );
		}

		$staged = WPCPM_Institution_Import::stage( $institution, get_current_user_id(), $batch['values'], $checked, $parsed['unknown'], self::typed_now( $page, $sent['text'], $parsed ) );

		if ( ! $staged ) {
			self::refuse( 'not-staged', array(), $institution );
		}

		self::leave( 'checked', array( 'batch' => $staged ), $institution );
	}

	/**
	 * The checked list a posted form corrects, or 0: the one the form names, while it is the school's own, still checked
	 * and waiting.
	 *
	 * @param string $institution Institutions record ID the press acts for.
	 * @return int
	 */
	private static function correcting( $institution ): int {
		$asked = absint( WPCPM_Request::posted_text( self::ARG_CORRECT ) );

		return $asked > 0 && WPCPM_Institution_Import::active_for( $institution ) === $asked && array() !== WPCPM_Institution_Import::typed( $asked ) ? $asked : 0;
	}

	/**
	 * What was typed, as the checked list keeps it for a correction: the page's own boxes alone, since the program, the
	 * dates and the tick are the list's own values. A list with a column this import does not read is kept without it, so
	 * the site holds no more about a student than it reads; a file's list is kept as the paste box would hold it.
	 *
	 * @param string $page   The page of the form, a key of `pages()`.
	 * @param string $text   The list as it was sent.
	 * @param array  $parsed What `WPCPM_Institution_Import::parse()` read in it.
	 * @return array{page:string,values:array<string,string>}
	 */
	private static function typed_now( $page, $text, array $parsed ): array {
		$values = array();

		if ( WPCPM_Institutions_Dashboard::PAGE_ONE === $page ) {
			foreach ( array_keys( self::single_fields() ) as $field ) {
				$values[ $field ] = WPCPM_Request::posted_text( $field );
			}
		} elseif ( $parsed['whole'] ) {
			$values['paste'] = trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', $text ) );
		} else {
			$rows    = $parsed['rows'];
			$columns = array_values( array_intersect( WPCPM_Institution_Import::columns(), array_keys( $rows[0] ) ) );
			$lines   = array( $columns );

			foreach ( $rows as $row ) {
				$lines[] = array_map(
					static function ( $column ) use ( $row ) {
						return (string) ( $row[ $column ] ?? '' );
					},
					$columns
				);
			}

			$values['paste'] = trim( self::csv( $lines ) );
		}

		return array(
			'page'   => (string) $page,
			'values' => $values,
		);
	}

	/**
	 * Discard a staged batch.
	 */
	public static function handle_cancel() {
		$batch_id = (int) WPCPM_Request::posted_text( 'batch' );

		check_admin_referer( self::ACTION_CANCEL . '_' . $batch_id );

		$batch = WPCPM_Institution_Import::batch( $batch_id );

		if ( ! is_array( $batch ) ) {
			self::bounce( 'no-batch' );
		}

		// **The institution comes off the batch, never off the form.** A member of one school
		// posting another school's batch ID is decided against the school that batch belongs
		// to, and gets the one refusal.
		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_ADD_STUDENT,
			WPCPM_Institution_Policy::subject_institution( $batch['institution'] )
		);

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		self::bounce( WPCPM_Institution_Import::cancel( $batch_id ) ? 'cancelled' : 'not-cancelled', array(), (string) $batch['institution'] );
	}

	/**
	 * Create the clean rows of one staged batch.
	 *
	 * **The order is the module's rule.** The batch is read first because everything else is
	 * derived from it: the institution comes off `_wpcpm_batch_institution` and never off the
	 * form, so a member of one school posting another's batch ID is decided against the school
	 * that batch belongs to; the decision is cheap and is made before the nonce; the nonce is
	 * keyed to the batch and to what the batch says; and only then does anything reach the
	 * network. A cross-site post costs this site one post read.
	 *
	 * The account that pressed this is written onto the batch before the first record is
	 * created, because every later slice re-asks the policy about that account and the ones
	 * running under cron have no other way to know who to ask about.
	 */
	public static function handle_confirm() {
		if ( ! self::enabled() ) {
			self::bounce( 'off' );
		}

		$batch_id = (int) WPCPM_Request::posted_text( 'batch' );
		$batch    = WPCPM_Institution_Import::batch( $batch_id );

		if ( ! is_array( $batch ) ) {
			self::bounce( 'no-batch' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_ADD_STUDENT,
			WPCPM_Institution_Policy::subject_institution( $batch['institution'] )
		);

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( WPCPM_Institution_Create::confirm_action( $batch_id ) );

		// The batch's institution is where every way out from here goes back to, as it is the
		// one the decision above was made about.
		$record = (string) $batch['institution'];

		// **While the record is frozen for the move no batch is started.** The list stays checked and waiting, and
		// its retention clock is started again, so it outlives the freeze and its day after
		// (`WPCPM_People_Freeze::kept_for()`, never much above three days, against `KEEP_STAGED_DAYS`): the member
		// finds it as they left it and confirms it then, which is what the freeze's sentence promises.
		if ( self::frozen() ) {
			if ( WPCPM_Institution_Import::STATE_STAGED === $batch['state'] ) {
				WPCPM_Institution_Import::settle( $batch_id );
				self::bounce( 'frozen', array(), $record );
			}

			// A batch already being created, or done (the browser's back button): nothing was typed to keep.
			self::bounce( 'frozen-continue', array(), $record );
		}

		// A second Confirm of a batch that has been created, or that stopped, creates nothing.
		// This is the browser's back button, and it has to be free.
		if ( WPCPM_Institution_Import::STATE_STAGED !== $batch['state'] ) {
			self::bounce( 'not-staged-now', array(), $record );
		}

		// A program may have been unticked between staging and confirming, which this phase's
		// gating made reachable. Every row would fail with the generic refusal if we let
		// create_slice proceed, while the staging step named the program clearly. Check here
		// and give that reason instead (decision 10, and 2.4 for the automation itself).
		$status = isset( $batch['values'], $batch['values']['status'] ) ? (string) $batch['values']['status'] : '';
		if ( '' !== $status && ! isset( WPCPM_Institutions::offered_programs()[ $status ] ) ) {
			self::bounce( 'program-ungated', array(), $record );
		}

		WPCPM_Institution_Create::claim( $batch_id, get_current_user_id(), $decision['ground'] );

		self::report( WPCPM_Institution_Create::create_slice( $batch_id ), $batch_id, $record );
	}

	/**
	 * Carry on with a batch already being created.
	 *
	 * The same order, and the nonce keyed to the batch alone: a batch part way through changes
	 * on every slice, so a fingerprint of its rows would invalidate this button as soon as the
	 * first student existed.
	 *
	 * **The batch is not re-claimed here.** The account the guard holds to the rule on every
	 * slice is the one that confirmed, and letting a second member take that over by pressing
	 * Continue would let a revoked confirmer's batch be carried on under somebody else's name.
	 * This reader is checked in their own right, above, and that is all pressing this buys.
	 */
	public static function handle_continue() {
		if ( ! self::enabled() ) {
			self::bounce( 'off' );
		}

		$batch_id = (int) WPCPM_Request::posted_text( 'batch' );
		$batch    = WPCPM_Institution_Import::batch( $batch_id );

		if ( ! is_array( $batch ) ) {
			self::bounce( 'no-batch' );
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_ADD_STUDENT,
			WPCPM_Institution_Policy::subject_institution( $batch['institution'] )
		);

		if ( empty( $decision['allowed'] ) ) {
			self::bounce( 'refused' );
		}

		check_admin_referer( WPCPM_Institution_Create::continue_action( $batch_id ) );

		$record = (string) $batch['institution'];

		// While the record is frozen for the move nothing is created; the import goes on by itself once it is lifted.
		// The slice is asked all the same: it creates nothing under the freeze and books the batch's next tick, so the
		// batch goes on after the lift without a second press.
		if ( self::frozen() ) {
			WPCPM_Institution_Create::create_slice( $batch_id );
			self::bounce( 'frozen-continue', array(), $record );
		}

		if ( WPCPM_Institution_Import::STATE_CREATING !== $batch['state'] ) {
			self::bounce( 'not-creating-now', array(), $record );
		}

		self::report( WPCPM_Institution_Create::create_slice( $batch_id ), $batch_id, $record );
	}

	/**
	 * Whether the students' and mentors' record is frozen for the move.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Say what a slice did, and go back to the dashboard.
	 *
	 * The batch ID travels with the message so the page can show which rows did not simply get
	 * created; the counts travel with it so the sentence can name them rather than saying that
	 * something happened.
	 *
	 * @param array  $outcome  From `WPCPM_Institution_Create::create_slice()`.
	 * @param int    $batch_id The batch.
	 * @param string $record   Institutions record ID the batch belongs to.
	 */
	private static function report( array $outcome, $batch_id, $record ) {
		$detail = array(
			'batch'     => (int) $batch_id,
			'created'   => (int) $outcome['created'],
			'blocked'   => (int) $outcome['blocked'],
			'failed'    => (int) $outcome['failed'],
			'remaining' => (int) $outcome['remaining'],
		);

		// The count of rows not enrolled from here, carried only when there are some, for the summary's one sentence.
		if ( ! empty( $outcome['held'] ) ) {
			$detail['held'] = (int) $outcome['held'];
		}

		// A freeze that began during the slice is told in the card's line: the batch is being created and nothing was
		// typed to keep.
		$problem = 'frozen' === (string) $outcome['problem'] ? 'frozen-continue' : (string) $outcome['problem'];

		self::leave( $problem, array( 'detail' => $detail ), $record );
	}

	/**
	 * The batch-wide answers, cleaned, or a problem key and the control it is about.
	 *
	 * @return array{values:array,problem:string,field:string}
	 */
	private static function batch_values() {
		$status = WPCPM_Request::posted_text( 'program' );

		// The map is the server's. A posted value outside it is not a program this site offers,
		// whatever the form said, and typecast is off in the base so it would be a 422 anyway.
		// It is the gated map, so a track whose automation item is not ticked is refused here
		// even if the select was drawn before somebody unticked it (decision 10).
		if ( ! isset( WPCPM_Institutions::offered_programs()[ $status ] ) ) {
			return array(
				'values'  => array(),
				'problem' => 'bad-program',
				'field'   => self::FIELD_PROGRAM,
			);
		}

		$start = self::date( WPCPM_Request::posted_text( 'start' ) );

		if ( '' === $start ) {
			return array(
				'values'  => array(),
				'problem' => 'bad-start',
				'field'   => self::FIELD_START,
			);
		}

		// A year either side. A term starting next autumn is ordinary; one starting in 2036 is
		// a finger on the wrong digit, and a whole cohort filed under it is a mess somebody has
		// to unpick a record at a time.
		$today = (int) strtotime( gmdate( 'Y-m-d' ) );
		$away  = abs( (int) strtotime( $start ) - $today );

		if ( $away > 365 * DAY_IN_SECONDS ) {
			return array(
				'values'  => array(),
				'problem' => 'start-far',
				'field'   => self::FIELD_START,
			);
		}

		$end = self::date( WPCPM_Request::posted_text( 'end' ) );

		if ( '' !== $end ) {
			$span = (int) strtotime( $end ) - (int) strtotime( $start );

			if ( $span <= 0 || $span > 365 * DAY_IN_SECONDS ) {
				return array(
					'values'  => array(),
					'problem' => 'bad-end',
					'field'   => self::FIELD_END,
				);
			}
		}

		if ( '1' !== WPCPM_Request::posted_text( 'notified' ) ) {
			return array(
				'values'  => array(),
				'problem' => 'not-notified',
				'field'   => self::FIELD_NOTIFIED,
			);
		}

		return array(
			'values'  => array(
				'status'   => $status,
				'start'    => $start,
				'end'      => $end,
				'notified' => true,
			),
			'problem' => '',
			'field'   => '',
		);
	}

	/**
	 * A posted date, or ''.
	 *
	 * Pattern and `checkdate()` both, so 2026-02-31 is refused rather than becoming March.
	 *
	 * @param string $raw As posted.
	 * @return string `Y-m-d`, or ''.
	 */
	private static function date( $raw ) {
		$raw = trim( (string) $raw );

		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $parts ) ) {
			return '';
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $raw : '';
	}

	/**
	 * The rows the reader sent, as CSV text, from whichever of the three routes was used, and the
	 * control that route is: the file input, the paste box, or '' for the one-student fields.
	 *
	 * **A chosen file is the file's answer.** Too big for the import, or refused by PHP for its size,
	 * it is `parse-too_large` at the file input (1.123.58, INS-05); chosen and not readable for any
	 * other reason, a partial upload, no temporary directory, a failed write, an extension, or nothing
	 * read from it, it is `file-unreadable` there. The paste box and the one-student fields are read
	 * only when no file was chosen, so a paste kept from an earlier refusal is never checked in place
	 * of the file the reader chose. The page the check was sent from decides which of them are read: One student its own
	 * fields, A list the file and the box (1.123.145).
	 *
	 * @param string $page The page of the form, as `posted_page()` gives it.
	 * @return array{text:string,field:string}|WP_Error The text and its control, or
	 *                                                  `parse-too_large` or `file-unreadable`.
	 */
	private static function submitted_text( $page ) {
		if ( WPCPM_Institutions_Dashboard::PAGE_ONE === $page ) {
			return array(
				'text'  => self::single_row_text(),
				'field' => '',
			);
		}

		// The upload as PHP described it. The nonce is checked in `handle_check()`, several steps
		// before this private method is reached, and it has no other caller; `uploaded_file()`
		// reads the two pieces it needs from it and cleans the one that is a string.
		//
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$file = isset( $_FILES['list'] ) && is_array( $_FILES['list'] ) ? $_FILES['list'] : array();
		$read = self::uploaded_file( $file );

		if ( is_wp_error( $read ) ) {
			return $read;
		}

		if ( '' !== trim( $read ) ) {
			return array(
				'text'  => $read,
				'field' => self::FIELD_FILE,
			);
		}

		if ( self::file_chosen() ) {
			return new WP_Error( 'file-unreadable' );
		}

		// Lines, not text: the text reader strips them and a CSV becomes one line.
		$paste = WPCPM_Request::posted_lines( 'paste' );

		if ( '' !== trim( $paste ) ) {
			return array(
				'text'  => $paste,
				'field' => self::FIELD_PASTE,
			);
		}

		return array(
			'text'  => '',
			'field' => '',
		);
	}

	/**
	 * The text of an uploaded list, '' when there is none to read, or `parse-too_large`.
	 *
	 * **The file is read and never stored.** `wp_handle_upload()` would move a list of names and
	 * addresses into the uploads directory, which this site serves over the web; this reads the
	 * temporary file and lets PHP discard it; the list in it is kept with the checked list alone
	 * (`typed_now()`), where its students are. The size is checked before the read, so a large file
	 * costs the memory of nothing, and a file PHP itself refused for its size (`UPLOAD_ERR_INI_SIZE`,
	 * `UPLOAD_ERR_FORM_SIZE`), which arrives with no temporary file at all, is too large as well.
	 *
	 * Any other upload error is `file-unreadable`.
	 *
	 * @param array $file The upload's entry in `$_FILES`.
	 * @return string|WP_Error
	 */
	private static function uploaded_file( array $file ) {
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;

		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return new WP_Error( 'parse-too_large' );
		}

		if ( UPLOAD_ERR_NO_FILE !== $error && UPLOAD_ERR_OK !== $error ) {
			return new WP_Error( 'file-unreadable' );
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;

		// Before the read, and before anything else is asked of the path.
		if ( $size > self::MAX_BYTES ) {
			return new WP_Error( 'parse-too_large' );
		}

		$path = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? sanitize_text_field( $file['tmp_name'] ) : '';

		// **`is_uploaded_file()` is the check that matters, and it is PHP's own.** It answers yes
		// only for a path this request's upload handler created, so a posted `tmp_name` naming
		// `/etc/passwd` reads nothing: the sanitizing above satisfies a linter, this line is the
		// control.
		if ( '' === $path || ! is_uploaded_file( $path ) ) {
			return '';
		}

		// A PHP upload's temporary file, read once and never moved. WP_Filesystem is for writing
		// into the site's own directories, which is the thing this deliberately does not do.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$read = file_get_contents( $path );

		return is_string( $read ) ? $read : '';
	}

	/**
	 * Whether the post carried a chosen file, read or not: the one answer a form drawn again cannot
	 * hold, so its input asks for it again.
	 *
	 * @return bool
	 */
	private static function file_chosen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle_check() verified the nonce before any refusal reaches here.
		$error = isset( $_FILES['list']['error'] ) ? (int) $_FILES['list']['error'] : UPLOAD_ERR_NO_FILE;

		return UPLOAD_ERR_NO_FILE !== $error;
	}

	/**
	 * The one-student fields as a two-line CSV.
	 *
	 * **One shape reaches the checking, not two.** The single-student route could have been a
	 * second path with its own cleaning and its own duplicate checks, and it would have drifted
	 * from the file route within a release. Turning the five boxes into the file they describe
	 * means every rule is written once and every test covers both.
	 *
	 * @return string
	 */
	private static function single_row_text() {
		$values = array();

		foreach ( array_keys( self::single_fields() ) as $field ) {
			$values[ $field ] = WPCPM_Request::posted_text( $field );
		}

		if ( '' === trim( $values['name'] ) && '' === trim( $values['email'] ) ) {
			return '';
		}

		return self::csv( array( array_keys( $values ), array_values( $values ) ) );
	}

	/**
	 * Lines of cells as CSV text, a cell in quotes only where it needs them, since a person may read and correct it.
	 *
	 * @param array[] $lines The lines, the headings first.
	 * @return string
	 */
	private static function csv( array $lines ) {
		$out = '';

		foreach ( $lines as $line ) {
			$cells = array();

			foreach ( $line as $cell ) {
				$cell    = (string) $cell;
				$cells[] = 1 === preg_match( '/[",;|\t\r\n]/', $cell ) ? '"' . str_replace( '"', '""', $cell ) . '"' : $cell;
			}

			$out .= implode( ',', $cells ) . "\n";
		}

		return $out;
	}

	/**
	 * Leave a message and go back to the dashboard.
	 *
	 * `$record` is the institution the press acted on: the one the page resolved, or the one the
	 * batch belongs to, and never the switcher the form happened to carry. It is added to the
	 * address for a viewer who holds `CAP_MANAGE` and for nobody else, because
	 * `resolve_institution()` reads the argument on that branch alone: an administrator comes
	 * back to the institution they were viewing instead of to the first one with a member, and
	 * a member's address names no school. A press that acted on nothing, such as one on a
	 * batch that is gone, passes none, and `return_record()` says where an administrator goes.
	 *
	 * @param string $status What happened.
	 * @param array  $extra  Anything the message needs, such as the batch to open.
	 * @param string $record Institutions record ID the press acted on, or ''.
	 * @param string $page   The form's page to come back to, a key of `pages()`, or '' for none.
	 */
	private static function leave( $status, array $extra = array(), $record = '', $page = '' ) {
		WPCPM_Flash::set(
			self::FLASH,
			array_merge( array( 'status' => (string) $status ), $extra )
		);

		// The Enroll students view, at the form (`card_url()`), with the batch to open and, for an Administrator, the
		// school: the page draws one view at a time, and the form that prints the message is on this one.
		$view = current_user_can( WPCPM_Roles::CAP_MANAGE ) ? self::return_record( $record ) : '';
		$args = ! empty( $extra['batch'] ) ? array( self::ARG_BATCH => (string) (int) $extra['batch'] ) : array();
		$args = '' !== $page ? array( WPCPM_Institutions_Dashboard::PAGE_ARG => $page ) + $args : $args;
		// A refused check of a corrected list comes back to its form, for as long as there is the list to correct.
		$correct = '' !== $page ? self::correcting( $record ) : 0;
		$args    = $correct > 0 ? $args + array( self::ARG_CORRECT => (string) $correct ) : $args;
		$url     = WPCPM_Institutions_Dashboard::card_url( 'import', $view, '', $args );

		wp_safe_redirect( '' !== $url ? $url : '#wpcpm-import' );
		exit;
	}

	/**
	 * The institution an administrator's way back names, or ''.
	 *
	 * What the press acted on, when the handler named it, and then only if it is a record ID: a
	 * press that acted on something goes back to the thing it acted on, and the switcher the
	 * form carried is not asked. A press that acted on nothing, such as one on a batch that is
	 * gone or one refused before anything was read, has no institution of its own, so its way
	 * back is navigation and takes the institution the request says the administrator was
	 * viewing, read where `resolve_institution()` reads it. It is used only if it is a record ID
	 * the pipeline index holds, and the next page load checks it again, so a value that is
	 * stale or made up lands nobody anywhere they could not already open.
	 *
	 * @param string $record Institutions record ID the press acted on, or ''.
	 * @return string
	 */
	private static function return_record( $record ) {
		$record = trim( (string) $record );

		if ( '' !== $record ) {
			return WPCPM_Mentors_Sync::is_record_id( $record ) ? $record : '';
		}

		$asked = trim( WPCPM_Request::text( WPCPM_Institution_Roster::ARG_VIEW ) );

		if ( '' === $asked ) {
			$asked = trim( WPCPM_Request::posted_text( WPCPM_Institution_Roster::ARG_VIEW ) );
		}

		return ( WPCPM_Mentors_Sync::is_record_id( $asked ) && WPCPM_Institutions_Index::has( $asked ) ) ? $asked : '';
	}

	/**
	 * Refuse a check that got past the nonce: keep what was posted, then leave the refusal on the page it was sent from.
	 *
	 * @param string $status Why.
	 * @param array  $detail Anything the sentence needs.
	 * @param string $record Institutions record ID the press acted on.
	 * @param string $field  The control the refusal is about, or '' for the form as a whole.
	 */
	private static function refuse( $status, array $detail, $record, $field = '' ) {
		self::keep_posted( $status, $record, $field );
		self::leave( $status, empty( $detail ) ? array() : array( 'detail' => $detail ), $record, self::posted_page() );
	}

	/**
	 * The page of the form a check was sent from, always one of `pages()`. A form drawn before the pages, still open in a
	 * browser, names none and posts every field: it is the list's when it carried a file or a pasted list, which
	 * `submitted_text()` reads first too, and one student's otherwise. Read only after the nonce.
	 *
	 * @return string
	 */
	private static function posted_page() {
		$page = WPCPM_Request::posted_text( WPCPM_Institutions_Dashboard::PAGE_ARG );

		if ( array_key_exists( $page, self::pages() ) ) {
			return $page;
		}

		return self::file_chosen() || '' !== trim( WPCPM_Request::posted_lines( 'paste' ) )
			? WPCPM_Institutions_Dashboard::PAGE_LIST
			: WPCPM_Institutions_Dashboard::PAGE_ONE;
	}

	/**
	 * Keep every answer the check was posted with, and why each refused control was refused, for the
	 * one time the form is drawn again (1.123.58, INS-02).
	 *
	 * One reason a control: the refusal's own sentence at its control; a pasted list over
	 * `WPCPM_Flash::KEPT_MAX` characters is not kept at all, and its box asks for the paste again; a
	 * chosen file, which no form can hand back, asks to be chosen again unless the file itself was
	 * the refusal.
	 *
	 * @param string $status The refusal.
	 * @param string $record Institutions record ID.
	 * @param string $field  The control the refusal is about, or ''.
	 */
	private static function keep_posted( $status, $record, $field ) {
		$values = array(
			'program'  => WPCPM_Request::posted_text( 'program' ),
			'start'    => WPCPM_Request::posted_text( 'start' ),
			'end'      => WPCPM_Request::posted_text( 'end' ),
			'notified' => WPCPM_Request::posted_text( 'notified' ),
			'paste'    => WPCPM_Request::posted_lines( 'paste' ),
		);

		foreach ( array_keys( self::single_fields() ) as $name ) {
			$values[ $name ] = WPCPM_Request::posted_text( $name );
		}

		$said     = self::messages();
		$problems = array();

		if ( '' !== $field ) {
			$problems[ $field ] = isset( $said[ $status ] ) ? $said[ $status ] : $said['unknown'];
		}

		if ( mb_strlen( $values['paste'], 'UTF-8' ) > WPCPM_Flash::KEPT_MAX ) {
			unset( $values['paste'] );
			$problems[ self::FIELD_PASTE ] = $said['paste-too-long'];
		}

		if ( ! isset( $problems[ self::FIELD_FILE ] ) && self::file_chosen() ) {
			$problems[ self::FIELD_FILE ] = WPCPM_Form_Errors::file_again();
		}

		WPCPM_Flash::keep( self::KEPT_FORM . $record, $values, $problems );
	}

	/**
	 * Leave a refusal and go back.
	 *
	 * @param string $status Why.
	 * @param array  $detail Anything the sentence needs.
	 * @param string $record Institutions record ID the press acted on, or ''; see `leave()`.
	 */
	private static function bounce( $status, array $detail = array(), $record = '' ) {
		self::leave( $status, empty( $detail ) ? array() : array( 'detail' => $detail ), $record );
	}

	/**
	 * Print whatever the last import left to say.
	 *
	 * @param array $flash The flash `render()` read, or an empty array for nothing to say.
	 */
	private static function render_message( array $flash ) {
		$key = ! empty( $flash['status'] ) ? (string) $flash['status'] : '';

		if ( '' === $key ) {
			return;
		}

		$text = self::outcome_sentence( $key, isset( $flash['detail'] ) && is_array( $flash['detail'] ) ? $flash['detail'] : array() );

		// A sentence worded by the freeze is filled as it is printed, and is empty once the freeze is lifted: then it
		// is not drawn at all.
		if ( '' === $text ) {
			return;
		}

		// Toned, heard and focused as every card's outcome is (1.123.58, IDB-09).
		echo WPCPM_Dashboard_Card::message( self::tone( $key ), $text, 'wpcpm-import__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
	}

	/**
	 * The tone an outcome is printed in: done is a success, under way or already so is news, and
	 * everything else is a refusal.
	 *
	 * @param string $key The status.
	 * @return string `success`, `info` or `error`.
	 */
	private static function tone( $key ) {
		if ( in_array( $key, array( 'checked', 'created', 'cancelled' ), true ) ) {
			return 'success';
		}

		if ( in_array( $key, array( 'progress', 'locked', 'create-unreadable', 'create-waiting', 'not-staged-now', 'not-creating-now' ), true ) ) {
			return 'info';
		}

		return 'error';
	}

	/**
	 * What an outcome says: its sentence, or the one that carries its numbers.
	 *
	 * @param string $key    The status.
	 * @param array  $detail What the handler counted.
	 * @return string
	 */
	public static function outcome_sentence( $key, array $detail = array() ) {
		$said = self::messages();
		$sums = self::summary_sentence( (string) $key, $detail );

		if ( '' !== $sums ) {
			return $sums;
		}

		return isset( $said[ $key ] ) ? $said[ $key ] : $said['unknown'];
	}

	/**
	 * The one sentence that has to carry numbers, or ''.
	 *
	 * **Created, blocked and failed, named separately, because they are three different jobs
	 * for the reader.** Created is nothing to do; blocked is a row to ask a program manager
	 * about; failed is a row to send again. A single total would hide the two that need doing
	 * behind the one that does not.
	 *
	 * @param string $key    The status.
	 * @param array  $detail What the handler counted.
	 * @return string
	 */
	private static function summary_sentence( $key, array $detail ) {
		$count = function ( $name ) use ( $detail ) {
			return number_format_i18n( isset( $detail[ $name ] ) ? (int) $detail[ $name ] : 0 );
		};

		if ( 'created' === $key ) {
			$done = sprintf(
				/* translators: 1: students created, 2: rows not created, 3: rows the program records refused. */
				__( 'Done: %1$s students created, %2$s blocked, %3$s failed. Nobody has been emailed.', 'wpcredits-program-manager' ),
				$count( 'created' ),
				$count( 'blocked' ),
				$count( 'failed' )
			);

			// Rows the site knows from outside this school, made nothing: one sentence whatever the reason, and no row
			// named. Only a list checked once the site keeps the record has any.
			$kept_back = isset( $detail['held'] ) ? (int) $detail['held'] : 0;

			if ( $kept_back < 1 ) {
				return $done;
			}

			return $done . ' ' . sprintf(
				/* translators: %d: how many students of the list were not enrolled. */
				_n(
					'%d student was not enrolled from here. An Administrator has been told and will write to you.',
					'%d students were not enrolled from here. An Administrator has been told and will write to you.',
					$kept_back,
					'wpcredits-program-manager'
				),
				$kept_back
			);
		}

		// The creating stage's own hiccup, apart from the check's `unreadable`: records were
		// created, and the rest carry on by themselves (1.123.58, INS-09).
		if ( 'create-unreadable' === $key ) {
			$created = isset( $detail['created'] ) ? (int) $detail['created'] : 0;

			return sprintf(
				/* translators: %s: how many student records were created before the program records stopped answering. */
				_n(
					'The program records stopped answering partway. %s student record was created, and the rest are created by themselves as soon as the records answer again. Nothing needs to be sent again.',
					'The program records stopped answering partway. %s student records were created, and the rest are created by themselves as soon as the records answer again. Nothing needs to be sent again.',
					$created,
					'wpcredits-program-manager'
				),
				number_format_i18n( $created )
			);
		}

		// The same stop on the site, where nothing waits for Airtable: a person's lock held by another insert, or a key
		// that could not be made.
		if ( 'create-waiting' === $key ) {
			$created = isset( $detail['created'] ) ? (int) $detail['created'] : 0;

			return sprintf(
				/* translators: %s: how many student records were created before the import paused. */
				_n(
					'The import paused partway. %s student record was created, and the rest are created by themselves in a moment. Nothing needs to be sent again.',
					'The import paused partway. %s student records were created, and the rest are created by themselves in a moment. Nothing needs to be sent again.',
					$created,
					'wpcredits-program-manager'
				),
				number_format_i18n( $created )
			);
		}

		if ( 'progress' === $key ) {
			return sprintf(
				/* translators: 1: students created so far, 2: how many are still to come. */
				__( '%1$s students created so far, %2$s still to go. This carries on by itself, and Continue picks it up now.', 'wpcredits-program-manager' ),
				$count( 'created' ),
				$count( 'remaining' )
			);
		}

		return '';
	}

	/**
	 * Every sentence this screen can say about what just happened.
	 *
	 * In one map so that a refusal cannot be written twice in two wordings, and so that the
	 * ones an outsider can trigger can be read together and checked for saying too much.
	 *
	 * @return array<string, string>
	 */
	public static function messages() {
		return array(
			'checked'              => __( 'The list was checked. Nothing has been created yet.', 'wpcredits-program-manager' ),
			// Both of these are replaced by `summary_sentence()`, which has the counts. They
			// are here so that a status can never reach the screen without a sentence behind
			// it, which is what the "unknown" fallback would otherwise have to say.
			'created'              => __( 'The import finished.', 'wpcredits-program-manager' ),
			'progress'             => __( 'The import is running.', 'wpcredits-program-manager' ),
			'not-staged-now'       => __( 'That list has already been created, or it stopped. Nothing was created again.', 'wpcredits-program-manager' ),
			'not-creating-now'     => __( 'That import is not running, so there was nothing to carry on with.', 'wpcredits-program-manager' ),
			'locked'               => __( 'This import is already running. Give it a moment and look again.', 'wpcredits-program-manager' ),
			'wrong-state'          => __( 'That list is not one that can be created.', 'wpcredits-program-manager' ),
			// The three ways a slice can be stopped by the guard that runs before every one of
			// them. Named separately because a school can act on the first and only a program
			// manager can act on the other two.
			'agreement'            => __( 'The import stopped: this institution\'s agreement is no longer settled. Students created before it stopped are on your roster.', 'wpcredits-program-manager' ),
			'not-allowed'          => __( 'The import stopped: the account that started it can no longer add students here. Ask an Administrator.', 'wpcredits-program-manager' ),
			'no-actor'             => __( 'The import stopped: it has no record of who started it. Ask an Administrator.', 'wpcredits-program-manager' ),
			'no-institution'       => __( 'That list is not attached to an institution, so nothing was created.', 'wpcredits-program-manager' ),
			'cancelled'            => __( 'The checked list was discarded. No student record was created or deleted.', 'wpcredits-program-manager' ),
			'not-cancelled'        => __( 'That list could not be discarded. It may have been created already.', 'wpcredits-program-manager' ),
			'off'                  => __( 'This site is not taking imports right now.', 'wpcredits-program-manager' ),
			'refused'              => __( 'That is not something you can do here.', 'wpcredits-program-manager' ),
			'no-batch'             => __( 'That list is no longer here.', 'wpcredits-program-manager' ),
			'already-staged'       => __( 'There is already a list here. Finish with it before you send another.', 'wpcredits-program-manager' ),
			'too_often'            => __( 'That is several checks in a short time. Try again in an hour.', 'wpcredits-program-manager' ),
			'rows_today'           => __( 'That is more students than this site checks for one institution in a day. Try again tomorrow, or send fewer.', 'wpcredits-program-manager' ),
			// A member's own two limits, beside the school's: the hour's sentence is the school's,
			// which is as true of one person, and the day's says it is the person's, with rows that
			// may still be left for a shorter list.
			'member_too_often'     => __( 'That is several checks in a short time. Try again in an hour.', 'wpcredits-program-manager' ),
			'member_rows_today'    => __( 'That is more students than one person can check in a day. Try again tomorrow, or send fewer.', 'wpcredits-program-manager' ),
			// The same two days when they are already full: no list fits, so neither says to send fewer.
			'rows_full'            => __( 'That is more students than this site checks for one institution in a day. Try again tomorrow.', 'wpcredits-program-manager' ),
			'member_rows_full'     => __( 'That is more students than one person can check in a day. Try again tomorrow.', 'wpcredits-program-manager' ),
			'bad-program'          => __( 'Choose the program they are joining.', 'wpcredits-program-manager' ),
			// Once the site keeps the record no automation gates a program, so the sentence names none; chosen when the map
			// is read, by the mode alone.
			'program-ungated'      => class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()
				? __( 'The program you chose is no longer being offered. Choose another and try again.', 'wpcredits-program-manager' )
				: __( 'The program you chose is no longer being offered, because the Reports and Feedback automation for it is not active. Ask an Administrator to tick it and try again.', 'wpcredits-program-manager' ),
			'bad-start'            => __( 'Give the start date, as a date.', 'wpcredits-program-manager' ),
			'start-far'            => __( 'That start date is more than a year away. Check the year.', 'wpcredits-program-manager' ),
			'bad-end'              => __( 'The end date has to be after the start date, and within a year of it.', 'wpcredits-program-manager' ),
			'not-notified'         => __( 'Confirm that the students have been notified of what is shared.', 'wpcredits-program-manager' ),
			// One for each page of the form, at its first box or over the form.
			'no-student'           => __( 'Give the student\'s full name and email address.', 'wpcredits-program-manager' ),
			'no-list'              => __( 'Nothing was sent. Choose a file or paste a list.', 'wpcredits-program-manager' ),
			'unreadable'           => __( 'The program records could not be reached just now, so the list was not checked. Nothing was created. Try again shortly.', 'wpcredits-program-manager' ),
			'not-staged'           => __( 'The list was read but could not be kept. Nothing was created.', 'wpcredits-program-manager' ),
			// Said at the paste box, never as an outcome: a list too long to keep is pasted again.
			'paste-too-long'       => __( 'The pasted list was too long to keep here: paste it again.', 'wpcredits-program-manager' ),
			'parse-empty'          => __( 'That list is empty.', 'wpcredits-program-manager' ),
			'parse-too_large'      => __( 'That file is too big. Send it in two halves.', 'wpcredits-program-manager' ),
			'file-unreadable'      => __( 'That file could not be read. Choose it again.', 'wpcredits-program-manager' ),
			'parse-not_utf8'       => __( 'That file is not UTF-8, and converting it would spell somebody\'s name wrong. Export it again as UTF-8 and send it back.', 'wpcredits-program-manager' ),
			'parse-no_header'      => __( 'That list has no header row.', 'wpcredits-program-manager' ),
			'parse-no_columns'     => __( 'That list needs a name column and an email column.', 'wpcredits-program-manager' ),
			'parse-no_rows'        => __( 'That list has a header and no students under it.', 'wpcredits-program-manager' ),
			'parse-too_many_rows'  => __( 'That list is longer than one import may carry. Send it in halves.', 'wpcredits-program-manager' ),
			'parse-batch_mismatch' => __( 'That list carries a start date or a program of its own that disagrees with the ones chosen above. Make them agree, or take those columns out.', 'wpcredits-program-manager' ),
			'unknown'              => __( 'Something about that list could not be read.', 'wpcredits-program-manager' ),
			// A confirm while the record is frozen for the move: the list stays checked and waiting, kept for as long
			// as the freeze and a day after it, so the promise that what was sent is kept holds. A Continue keeps
			// nothing that was typed: the import goes on by itself once saving comes back. Each is filled when it is
			// printed, in the reader's own time, and is empty once the freeze is lifted.
			'frozen'               => class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::sentence() : '',
			'frozen-continue'      => class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line() : '',
		);
	}
}
