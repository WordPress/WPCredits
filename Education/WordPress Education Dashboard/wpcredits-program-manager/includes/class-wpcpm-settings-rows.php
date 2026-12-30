<?php
/**
 * The rows a settings form is drawn with.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One setting's row of a settings form, in core's `form-table` markup: a text input, a number, a
 * select, a checkbox list, a list of reviewers or a landing page's switch, each with its one
 * sentence of help and, under it, the Details fold that holds the rest, which a screen reader hears
 * named for its row. A row a form draws by hand in the same markup ends through `close_row()` when
 * it has a fold.
 *
 * Shared by every form that saves settings, the tabs of the Settings screen
 * (`WPCPM_Settings_Screen`) and the Settings section a tool draws on its own screen
 * (`WPCPM_Tool::render_settings()`), so a setting is drawn the same way wherever its row is. Each
 * row posts under its setting's key, which is what `WPCPM_Settings::save()` reads.
 */
final class WPCPM_Settings_Rows {

	/**
	 * The sentence each marked setting is drawn with, by setting: a refusal's, or the one a setting
	 * kept as stored because it changed elsewhere since the page was drawn (1.123.58). Set by
	 * `mark()` for the draw that follows, cleared by `reset_marks()`.
	 *
	 * @var array<string, string>
	 */
	private static $problems = array();

	/**
	 * What was typed into each refused setting, by setting, for the row to draw again.
	 *
	 * @var array<string, string|string[]>
	 */
	private static $values = array();

	/**
	 * Each setting the draw under way printed a control for: the control's id and the row's label, in
	 * the order drawn, which the error summary links by (`drawn_labels()`).
	 *
	 * @var array<string, array{id: string, label: string}>
	 */
	private static $labels = array();

	/**
	 * Mark settings for the draw that follows: each one's sentence, drawn beside its control and
	 * summarized above the form (`WPCPM_Form_Errors`), and, for a refused setting, what was typed,
	 * which its row draws in place of the value saved. A setting kept as stored has a sentence and no
	 * value. Marks add to those already made, until `reset_marks()`.
	 *
	 * @param array<string, string>          $problems Setting => the sentence marked on it.
	 * @param array<string, string|string[]> $values   Setting => what was typed.
	 */
	public static function mark( array $problems, array $values ) {
		foreach ( $problems as $name => $sentence ) {
			if ( is_string( $name ) && is_string( $sentence ) && '' !== trim( $sentence ) ) {
				self::$problems[ $name ] = $sentence;
			}
		}

		foreach ( $values as $name => $value ) {
			if ( is_string( $name ) && ( is_string( $value ) || is_array( $value ) ) ) {
				self::$values[ $name ] = $value;
			}
		}
	}

	/**
	 * Forget every mark and every label, so the next form is drawn clean.
	 */
	public static function reset_marks() {
		self::$problems = array();
		self::$values   = array();
		self::$labels   = array();
	}

	/**
	 * The controls the draw under way printed, by setting, for `WPCPM_Form_Errors::summary()`.
	 *
	 * @return array<string, array{id: string, label: string}>
	 */
	public static function drawn_labels() {
		return self::$labels;
	}

	/**
	 * Record a setting's control as drawn, and answer for its marks: the attributes the control
	 * carries and the paragraph that follows it. A row a form draws by hand in this markup calls it
	 * too, for its own control.
	 *
	 * @param string $name  The setting.
	 * @param string $label The row's label, as text.
	 * @param string $id    The control's id, or '' for `wpcpm-<setting>`.
	 * @return array{attrs: string, problem: string, marked: bool} Escaped markup, to print as it is.
	 */
	public static function control_notes( $name, $label, $id = '' ) {
		$id       = '' === (string) $id ? 'wpcpm-' . $name : (string) $id;
		$sentence = isset( self::$problems[ $name ] ) ? self::$problems[ $name ] : '';

		self::$labels[ $name ] = array(
			'id'    => $id,
			'label' => (string) $label,
		);

		return array(
			'attrs'   => WPCPM_Form_Errors::attrs( $id, $sentence, '' ),
			'problem' => WPCPM_Form_Errors::problem( $id, $sentence ),
			'marked'  => '' !== $sentence,
		);
	}

	/**
	 * What was typed into a refused setting, or null when it was not refused.
	 *
	 * @param string $name The setting.
	 * @return string|string[]|null
	 */
	private static function typing( $name ) {
		return isset( self::$values[ $name ] ) ? self::$values[ $name ] : null;
	}

	/**
	 * One number input row on a settings form.
	 *
	 * @param string          $name        Field name.
	 * @param string          $label       Field label.
	 * @param int             $value       Current value.
	 * @param int             $min         Minimum accepted value.
	 * @param int             $max         Maximum accepted value.
	 * @param string          $description Optional help text, one sentence; may contain <code> tags.
	 * @param string|string[] $details     Optional text for the row's Details fold (`details_after()`).
	 */
	public static function number_row( $name, $label, $value, $min, $max, $description = '', $details = '' ) {
		$notes = self::control_notes( $name, $label );
		$typed = self::typing( $name );

		printf(
			'<tr><th scope="row"><label for="wpcpm-%1$s">%2$s</label></th><td><input type="number" id="wpcpm-%1$s" name="%1$s" value="%3$s" min="%4$d" max="%5$d" step="1" class="small-text"%6$s />%7$s',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( is_string( $typed ) ? $typed : (string) (int) $value ),
			(int) $min,
			(int) $max,
			$notes['attrs'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
			$notes['problem'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().
		);

		if ( $description ) {
			printf( '<p class="description">%s</p>', wp_kses( $description, array( 'code' => array() ) ) );
		}

		self::close_row( $label, $details );
	}

	/**
	 * One text input row on a settings form.
	 *
	 * @param string          $name        Field name.
	 * @param string          $label       Field label.
	 * @param string          $value       Current value.
	 * @param string          $description Optional help text, one sentence; may contain <code> tags.
	 * @param string          $type        Input type.
	 * @param string          $fallback    Optional sentence saying why the field is typed rather than
	 *                                     chosen from a list (`select_row()`); may contain <code> tags.
	 * @param string          $placeholder Optional example of what to type.
	 * @param string|string[] $details     Optional text for the row's Details fold (`details_after()`).
	 */
	public static function text_row( $name, $label, $value, $description = '', $type = 'text', $fallback = '', $placeholder = '', $details = '' ) {
		$notes = self::control_notes( $name, $label );
		$typed = self::typing( $name );

		printf(
			'<tr><th scope="row"><label for="wpcpm-%1$s">%2$s</label></th><td><input type="%3$s" id="wpcpm-%1$s" name="%1$s" value="%4$s" class="regular-text"%5$s%6$s autocomplete="off" />%7$s',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( is_string( $typed ) ? $typed : $value ),
			'' === (string) $placeholder ? '' : ' placeholder="' . esc_attr( $placeholder ) . '"',
			$notes['attrs'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
			$notes['problem'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().
		);

		self::row_notes( $description, $fallback );
		self::close_row( $label, $details );
	}

	/**
	 * One select row on a settings form: a setting whose value is one choice from a known list.
	 *
	 * The value saved is always offered, after the list and marked as the current one when the list
	 * lacks it, so a Save of a list that has changed, or of a value typed before there was a list,
	 * cannot drop it. Each option posts the very string the text input it replaced posted. With no
	 * list to offer, the row is that text input, with the same name and value, and the sentence
	 * saying why.
	 *
	 * @param string          $name        Field name.
	 * @param string          $label       Field label.
	 * @param string          $value       Current value.
	 * @param array           $choices     Value => label, or a group's label => array( value => label ),
	 *                                     drawn as an option group.
	 * @param string          $description Optional help text, one sentence; may contain <code> tags.
	 * @param string|array    $fallback    The sentence or typed-input options when there is no list;
	 *                                     `fixed => true` draws the saved value as plain text.
	 * @param string|string[] $details     Optional text for the row's Details fold (`details_after()`).
	 */
	public static function select_row( $name, $label, $value, array $choices, $description = '', $fallback = '', $details = '' ) {
		$value = (string) $value;

		if ( is_array( $fallback ) && ! empty( $fallback['fixed'] ) ) {
			printf(
				'<tr><th scope="row">%1$s</th><td><span id="wpcpm-%2$s">%3$s</span>',
				esc_html( $label ),
				esc_attr( $name ),
				esc_html( $value )
			);

			self::row_notes( $description );
			self::close_row( $label, $details );

			return;
		}

		if ( array() === $choices ) {
			self::text_row( $name, $label, $value, $description, 'text', $fallback, '', $details );

			return;
		}

		$notes = self::control_notes( $name, $label );

		printf(
			'<tr><th scope="row"><label for="wpcpm-%1$s">%2$s</label></th><td><select id="wpcpm-%1$s" name="%1$s"%3$s>',
			esc_attr( $name ),
			esc_html( $label ),
			$notes['attrs'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
		);

		foreach ( $choices as $key => $choice ) {
			if ( ! is_array( $choice ) ) {
				self::select_option( (string) $key, (string) $choice, $value );

				continue;
			}

			if ( array() === $choice ) {
				continue;
			}

			printf( '<optgroup label="%s">', esc_attr( (string) $key ) );

			foreach ( $choice as $option => $option_label ) {
				self::select_option( (string) $option, (string) $option_label, $value );
			}

			echo '</optgroup>';
		}

		if ( ! in_array( $value, self::choice_values( $choices ), true ) ) {
			self::select_option( $value, self::current_label( $value ), $value );
		}

		echo '</select>';
		echo $notes['problem']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().

		self::row_notes( $description );
		self::close_row( $label, $details );
	}

	/**
	 * One option of a select, chosen when it is the value saved.
	 *
	 * @param string $option The value it posts.
	 * @param string $label  What it says.
	 * @param string $value  The value saved.
	 */
	private static function select_option( $option, $label, $value ) {
		printf(
			'<option value="%1$s"%2$s>%3$s</option>',
			esc_attr( $option ),
			selected( $value, $option, false ),
			esc_html( $label )
		);
	}

	/**
	 * One checkbox list row on a settings form: a setting that holds any number of choices from a
	 * known list, such as the statuses a list of students is made of.
	 *
	 * An empty value is always posted first, so a list with every box unticked is saved as the empty
	 * list it is, not read as a form that never drew it. A value saved that the list lacks is drawn
	 * as a ticked box of its own, after the list and marked as the current one, so a Save cannot drop
	 * it. With no list, the row is the textarea it replaced, one value a line, with the same name, and
	 * the sentence saying why.
	 *
	 * @param string          $name        Field name; the boxes post as `<name>[]`.
	 * @param string          $label       Field label.
	 * @param array           $ticked      The values saved, each as the list stores it.
	 * @param array           $choices     Value => label, or a group's label => array( value => label ),
	 *                                     each group drawn under its name.
	 * @param string          $description Optional help text, one sentence; may contain <code> tags.
	 * @param string          $fallback    The sentence the textarea says when there is no list; may
	 *                                     contain <code> tags.
	 * @param string|string[] $details     Optional text for the row's Details fold (`details_after()`).
	 */
	public static function checklist_row( $name, $label, array $ticked, array $choices, $description = '', $fallback = '', $details = '' ) {
		$typed = self::typing( $name );

		// A refused list is drawn again as it was typed.
		if ( is_array( $typed ) ) {
			$ticked = array_values( array_filter( $typed, 'is_string' ) );
		}

		$ticked = array_values( array_map( 'strval', $ticked ) );

		if ( array() === $choices ) {
			self::textarea_row( $name, $label, $ticked, $description, $fallback, $details );

			return;
		}

		// A refusal is marked on the group of boxes, which the summary's link reaches by its id.
		$marks = self::control_notes( $name, $label );
		$group = $marks['marked'] ? sprintf( ' id="wpcpm-%1$s" aria-describedby="%2$s"', esc_attr( $name ), esc_attr( WPCPM_Form_Errors::problem_id( 'wpcpm-' . $name ) ) ) : '';

		printf(
			'<tr><th scope="row">%1$s</th><td><fieldset%2$s><legend class="screen-reader-text">%1$s</legend><input type="hidden" name="%3$s[]" value="" />',
			esc_html( $label ),
			$group, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			esc_attr( $name )
		);
		self::checklist_boxes( $name, $ticked, $choices );
		echo '</fieldset>';
		echo $marks['problem']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().

		self::row_notes( $description );
		self::close_row( $label, $details );
	}

	/**
	 * The boxes of a checkbox list: each group under its name, then any value saved that the list
	 * lacks (`checklist_row()`).
	 *
	 * @param string $name    Field name; the boxes post as `<name>[]`.
	 * @param array  $ticked  The values saved.
	 * @param array  $choices Value => label, or a group's label => array( value => label ).
	 */
	private static function checklist_boxes( $name, array $ticked, array $choices ) {
		foreach ( $choices as $key => $choice ) {
			if ( ! is_array( $choice ) ) {
				self::checkbox( $name, (string) $key, (string) $choice, $ticked );

				continue;
			}

			if ( array() === $choice ) {
				continue;
			}

			printf( '<fieldset class="wpcpm-settings__group"><legend>%s</legend>', esc_html( (string) $key ) );

			foreach ( $choice as $option => $option_label ) {
				self::checkbox( $name, (string) $option, (string) $option_label, $ticked );
			}

			echo '</fieldset>';
		}

		$known = self::choice_values( $choices );

		foreach ( $ticked as $value ) {
			if ( '' !== $value && ! in_array( $value, $known, true ) ) {
				self::checkbox( $name, $value, self::current_label( $value ), $ticked );
			}
		}
	}

	/**
	 * One box of a checkbox list.
	 *
	 * @param string $name   Field name; the box posts as `<name>[]`.
	 * @param string $value  The value it posts.
	 * @param string $label  What it says.
	 * @param array  $ticked The values saved.
	 */
	private static function checkbox( $name, $value, $label, array $ticked ) {
		printf(
			'<label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> %4$s</label><br />',
			esc_attr( $name ),
			esc_attr( $value ),
			checked( in_array( $value, $ticked, true ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * One textarea row on a settings form, one value a line: the row a checkbox list stands in for
	 * when there is no list (`checklist_row()`).
	 *
	 * @param string          $name        Field name.
	 * @param string          $label       Field label.
	 * @param string[]        $lines       The values saved.
	 * @param string          $description Optional help text, one sentence; may contain <code> tags.
	 * @param string          $fallback    Optional sentence saying why the list is typed; may contain
	 *                                     <code> tags.
	 * @param string|string[] $details     Optional text for the row's Details fold (`details_after()`).
	 * @param string          $warning     Optional sentence under the help, as a warning (`row_notes()`).
	 * @param string          $placeholder Optional text the box shows while it is empty, never saved with the form.
	 */
	public static function textarea_row( $name, $label, array $lines, $description = '', $fallback = '', $details = '', $warning = '', $placeholder = '' ) {
		$notes = self::control_notes( $name, $label );

		printf(
			'<tr><th scope="row"><label for="wpcpm-%1$s">%2$s</label></th><td><textarea id="wpcpm-%1$s" name="%1$s" rows="%3$d" class="regular-text"%5$s%7$s>%4$s</textarea>%6$s',
			esc_attr( $name ),
			esc_html( $label ),
			(int) max( 3, min( 10, count( $lines ) ) ),
			esc_textarea( implode( "\n", $lines ) ),
			$notes['attrs'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::attrs().
			$notes['problem'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Form_Errors::problem().
			'' !== (string) $placeholder ? ' placeholder="' . esc_attr( (string) $placeholder ) . '"' : ''
		);

		self::row_notes( $description, $fallback, $warning );
		self::close_row( $label, $details );
	}

	/**
	 * A row's help, the sentence saying why a field is typed rather than chosen, when it is, and a
	 * warning about what the value saved means, when there is one. Each is its own paragraph, so the
	 * help stays one sentence.
	 *
	 * @param string $description Help text; may contain <code> tags.
	 * @param string $fallback    The sentence; may contain <code> tags.
	 * @param string $warning     The warning, plain text.
	 */
	private static function row_notes( $description, $fallback = '', $warning = '' ) {
		if ( $description ) {
			printf( '<p class="description">%s</p>', wp_kses( $description, array( 'code' => array() ) ) );
		}

		if ( $fallback ) {
			printf( '<p class="description wpcpm-settings__fallback">%s</p>', wp_kses( $fallback, array( 'code' => array() ) ) );
		}

		if ( '' !== (string) $warning ) {
			printf( '<p class="description wpcpm-warning">%s</p>', esc_html( (string) $warning ) );
		}
	}

	/**
	 * End a row: its Details fold, when it has one, named for the row, then the end of the row's cell.
	 * Every row with a fold ends here, a helper's and one a form draws by hand in this markup, so no
	 * row's fold goes without the row's name.
	 *
	 * @param string          $label   The row's label, which the fold is named for.
	 * @param string|string[] $details Optional text for the row's Details fold (`details_after()`).
	 */
	public static function close_row( $label, $details = '' ) {
		self::details_after( $details, $label );

		echo '</td></tr>';
	}

	/**
	 * The word a Details fold's summary shows, which a sentence that sends somebody to the fold names
	 * it by, so a translation cannot call the fold one thing and show it as another.
	 *
	 * @return string
	 */
	public static function details_word() {
		return __( 'Details', 'wpcredits-program-manager' );
	}

	/**
	 * What a screen reader adds to a guide link's or a Details fold's own words: the section or the
	 * row it belongs to, which the eye takes from where it sits. Hidden from sight, so the link still
	 * says Program manager guide and the summary Details, while a tab's list of links, or of its
	 * folds, no longer reads the same words once a section or once a row.
	 *
	 * @param string $name  The heading of the section, or the label of the row, it belongs to.
	 * @param string $after Optional words after the name, such as that the link opens a new tab.
	 * @return string The hidden words, escaped, led by the space that parts them from the words shown.
	 */
	public static function screen_reader_about( $name, $after = '' ) {
		/* translators: %s: the heading of a section, or the label of a setting, that a guide link or a Details fold belongs to, read out after the link's or the fold's own words. */
		$words = sprintf( __( 'about %s', 'wpcredits-program-manager' ), (string) $name );

		return sprintf( '<span class="screen-reader-text"> %s</span>', esc_html( '' === (string) $after ? $words : $words . ' ' . $after ) );
	}

	/**
	 * Open a Details fold: the browser's own disclosure, closed, its summary one word, and, for a
	 * screen reader, what it belongs to. The caller that fills it with markup of its own closes it
	 * with `close_details()`; `details_after()` opens and closes its own.
	 *
	 * @param string $about The row's label, or the section's heading, the fold belongs to.
	 */
	public static function open_details( $about = '' ) {
		printf(
			'<details class="wpcpm-settings__details"><summary>%1$s%2$s</summary>',
			esc_html( self::details_word() ),
			'' === (string) $about ? '' : self::screen_reader_about( $about ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in screen_reader_about().
		);
	}

	/**
	 * Close a Details fold opened by `open_details()`.
	 */
	public static function close_details() {
		echo '</details>';
	}

	/**
	 * A Details fold, closed until somebody opens it: what a row's one sentence of help leaves out, the
	 * reasons and the consequences, as the last thing under the row's control; or what the one
	 * sentence introducing a tool's Settings section leaves out, under that sentence.
	 *
	 * @param string|string[] $details The fold's text, a paragraph a string; may contain <code> tags.
	 *                                 Nothing is drawn for none.
	 * @param string          $about   The row's label, or the section's heading, the fold belongs to,
	 *                                 which a screen reader reads after the summary's word.
	 */
	public static function details_after( $details, $about = '' ) {
		$paragraphs = array_values( array_filter( array_map( 'strval', (array) $details ), 'strlen' ) );

		if ( array() === $paragraphs ) {
			return;
		}

		self::open_details( $about );

		foreach ( $paragraphs as $paragraph ) {
			printf( '<p>%s</p>', wp_kses( $paragraph, array( 'code' => array() ) ) );
		}

		self::close_details();
	}

	/**
	 * Every value a list of choices holds, its groups' included.
	 *
	 * @param array $choices Value => label, or a group's label => array( value => label ).
	 * @return string[]
	 */
	public static function choice_values( array $choices ) {
		$values = array();

		foreach ( $choices as $key => $choice ) {
			if ( is_array( $choice ) ) {
				foreach ( array_keys( $choice ) as $option ) {
					$values[] = (string) $option;
				}
			} else {
				$values[] = (string) $key;
			}
		}

		return $values;
	}

	/**
	 * What a value saved says when the list it is chosen from lacks it.
	 *
	 * @param string $value The value saved.
	 * @return string
	 */
	private static function current_label( $value ) {
		if ( '' === $value ) {
			return __( 'None (current)', 'wpcredits-program-manager' );
		}

		/* translators: %s: a setting's saved value, which the list it is chosen from does not hold. */
		return sprintf( __( '%s (current)', 'wpcredits-program-manager' ), $value );
	}

	/**
	 * What a field drawn as its text input says about its missing list: what to type, then why the
	 * list is not there (`WPCPM_Settings_Choices::why_empty()`).
	 *
	 * @param string $what What is typed: `id`, `column`, `status`, `statuses`, `stage` or `stages`.
	 * @param string $why  Why the list is not there, one sentence; may contain <code> tags.
	 * @return string May contain <code> tags.
	 */
	public static function typed( $what, $why ) {
		$how = array(
			'id'       => __( 'Type the ID.', 'wpcredits-program-manager' ),
			'column'   => __( 'Type the column\'s name.', 'wpcredits-program-manager' ),
			'status'   => __( 'Type the status.', 'wpcredits-program-manager' ),
			'statuses' => __( 'Type one status per line.', 'wpcredits-program-manager' ),
			'stage'    => __( 'Type the stage.', 'wpcredits-program-manager' ),
			'stages'   => __( 'Type one stage per line.', 'wpcredits-program-manager' ),
		);

		return trim( ( isset( $how[ $what ] ) ? $how[ $what ] : '' ) . ' ' . (string) $why );
	}
}
