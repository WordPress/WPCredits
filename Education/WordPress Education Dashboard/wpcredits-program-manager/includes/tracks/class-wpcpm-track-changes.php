<?php
/**
 * What changed in a track, in the words its questions have.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two copies of a track in, what an Administrator reads of the difference out: on Publish with the old and the new text of
 * what a student reads, on History as short lines.
 *
 * `WPCPM_Track_Diff` and `WPCPM_Track_Headings` find the changes; this class says them, for the dashboard's Track Builder
 * alone. A question is called by its own words, with its heading when several have the same ones. The name its answers are
 * kept under stands only for a question that has no words yet. The old screen in wp-admin has its own lines
 * (`WPCPM_Track_History_Screen::diff_lines()`).
 */
final class WPCPM_Track_Changes {
	/** What a student reads of a question: said with the old text and the new one. */
	const TEXTS = array( 'label', 'help', 'note', 'lead', 'subgroup', 'options' );

	/**
	 * What each question of a copy is called.
	 *
	 * @param array $definition The copy.
	 * @return array<string, string> Column => its name, quotes and all, not escaped.
	 */
	public static function names( array $definition ): array {
		$under  = WPCPM_Track_Headings::under( $definition );
		$groups = WPCPM_Student_Report_Form::groups();
		$names  = array();
		$same   = array();

		foreach ( self::questions( $definition ) as $column => $spec ) {
			$words = trim( (string) ( $spec['label'] ?? '' ) );

			if ( '' === $words ) {
				/* translators: %s: the name a question's answers are kept under, in quotes. */
				$names[ $column ] = sprintf( __( '%s (no words yet)', 'wpcredits-program-manager' ), self::quoted( trim( (string) $column ) ) );
			} else {
				$name             = self::quoted( $words );
				$names[ $column ] = $name;
				$same[ $name ][]  = $column;
			}
		}

		foreach ( $same as $name => $columns ) {
			if ( count( $columns ) < 2 ) {
				continue;
			}

			$places = array();

			foreach ( $columns as $column ) {
				$heading = (string) ( $under[ $column ]['words'] ?? '' );
				$group   = (string) ( $definition['questions'][ $column ]['group'] ?? '' );

				if ( '' !== $heading ) {
					/* translators: 1: a question's words, 2: the heading it stands under, both in quotes. */
					$place = sprintf( __( '%1$s under %2$s', 'wpcredits-program-manager' ), $name, self::quoted( $heading ) );
				} else {
					/* translators: 1: a question's words, in quotes, 2: a part of the form, such as Onboarding. */
					$place = sprintf( __( '%1$s in %2$s', 'wpcredits-program-manager' ), $name, $groups[ $group ] ?? $group );
				}

				$places[ $place ][] = $column;
			}

			foreach ( $places as $place => $there ) {
				foreach ( $there as $n => $column ) {
					$names[ $column ] = $place;

					if ( count( $there ) > 1 ) {
						/* translators: 1: a question's words and where it stands, 2: which one of them it is, 3: how many there are. */
						$names[ $column ] = sprintf( __( '%1$s (%2$s of %3$s)', 'wpcredits-program-manager' ), $place, number_format_i18n( $n + 1 ), number_format_i18n( count( $there ) ) );
					}
				}
			}
		}

		return $names;
	}

	/**
	 * What changed, for Publish: the track itself, the questions added and removed, then each question that was changed or
	 * moved, in the order of the form, with what changed of it, and last the ones that would stand under another heading.
	 *
	 * @param array $was The copy that is live.
	 * @param array $is  The draft.
	 * @return string[] Escaped markup, one for each line.
	 */
	public static function lines( array $was, array $is ): array {
		$diff  = WPCPM_Track_Diff::between( $was, $is );
		$names = self::names( $is );
		$lines = array();

		if ( array() !== $diff['track'] ) {
			$lines[] = self::item( __( 'The track', 'wpcredits-program-manager' ), self::of_track( $diff['track'], $was, $is ) );
		}

		$lines = array_merge( $lines, self::come_and_gone( $diff, $names, self::names( $was ) ) );
		$lines = array_merge( $lines, self::anew( $diff, $names, $was, $is ) );
		$old   = self::questions( $was );
		$new   = self::questions( $is );
		$moved = self::moved_in_group( $old, $new );

		foreach ( self::in_order( $is ) as $column ) {
			$about = $diff['changed'][ $column ] ?? array();
			$says  = in_array( $column, $moved, true ) || in_array( 'group', $about, true ) ? array( esc_html( self::moved( $column, $is, $names ) ) ) : array();
			$says  = array_merge( $says, self::of_question( $about, $old[ $column ] ?? array(), $new[ $column ] ) );

			if ( array() !== $says ) {
				$lines[] = self::item( $names[ $column ], $says );
			}
		}

		return self::or_order( array_merge( $lines, WPCPM_Track_History_Screen::heading_lines( WPCPM_Track_Headings::between( $was, $is ), $names ) ), $diff );
	}

	/**
	 * What changed, for History: a line for the track, for the questions added, removed and moved, and for each one changed.
	 *
	 * @param array $was The copy before the save.
	 * @param array $is  The saved one.
	 * @return string[] Escaped markup, one for each line.
	 */
	public static function short_lines( array $was, array $is ): array {
		$diff  = WPCPM_Track_Diff::between( $was, $is );
		$names = self::names( $is );
		$lines = array();

		if ( array() !== $diff['track'] ) {
			$lines[] = esc_html( __( 'The track', 'wpcredits-program-manager' ) . ': ' . implode( ', ', self::labels( $diff['track'], WPCPM_Track_Builder_Screen::track_labels() ) ) );
		}

		$lines = array_merge( $lines, self::come_and_gone( $diff, $names, self::names( $was ) ) );

		$moved = self::moved_in_group( self::questions( $was ), self::questions( $is ) );

		if ( array() !== $moved ) {
			$lines[] = esc_html( __( 'Moved:', 'wpcredits-program-manager' ) . ' ' . self::listed( $moved, $names ) );
		}

		foreach ( $diff['changed'] as $column => $properties ) {
			$lines[] = esc_html( $names[ $column ] . ': ' . implode( ', ', self::labels( $properties, self::words() ) ) );
		}

		return self::or_order( $lines, $diff );
	}

	/**
	 * The questions that stand in another place among those of their group. A copy keeps all its questions in one list, where
	 * one that goes to another group can change places with one that stays; only the order inside a group is the form's.
	 *
	 * @param array[] $was The older copy's questions, column => question.
	 * @param array[] $is  The newer one's.
	 * @return string[] Those that are in one group in both, the fewest that account for it.
	 */
	private static function moved_in_group( array $was, array $is ): array {
		$moved = array();

		foreach ( WPCPM_Track_Definition::GROUPS as $group ) {
			$of    = static function ( array $spec ) use ( $group ): bool {
				return ( $spec['group'] ?? '' ) === $group;
			};
			$old   = array_filter( $was, $of );
			$new   = array_filter( $is, $of );
			$moved = array_merge( $moved, WPCPM_Track_Diff::between( array( 'questions' => array_intersect_key( $old, $new ) ), array( 'questions' => array_intersect_key( $new, $old ) ) )['moved'] );
		}

		return array_map( 'strval', $moved );
	}

	/**
	 * What to say when two copies differ in the order of their list alone, in no part of the form.
	 *
	 * @param string[] $lines What was found.
	 * @param array    $diff  `WPCPM_Track_Diff::between()`.
	 * @return string[] Escaped markup, one for each line.
	 */
	private static function or_order( array $lines, array $diff ): array {
		if ( array() !== $lines || array() === $diff['moved'] ) {
			return $lines;
		}

		return array( esc_html__( 'The questions are stored in another order. Students see the same form.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The new questions in the words of one that is removed. They read as one question that stayed, and are not: each has a
	 * name of its own, so students find the new one empty.
	 *
	 * @param array    $diff  `WPCPM_Track_Diff::between()`.
	 * @param string[] $names What the questions of the draft are called.
	 * @param array    $was   The copy that is live.
	 * @param array    $is    The draft.
	 * @return string[] Escaped, one for each line.
	 */
	private static function anew( array $diff, array $names, array $was, array $is ): array {
		$words = static function ( array $copy, $column ): string {
			return trim( (string) ( $copy['questions'][ $column ]['label'] ?? '' ) );
		};
		$gone  = array();
		$lines = array();

		foreach ( $diff['removed'] as $column ) {
			$gone[] = $words( $was, $column );
		}

		foreach ( $diff['added'] as $column ) {
			if ( '' !== $words( $is, $column ) && in_array( $words( $is, $column ), $gone, true ) ) {
				/* translators: %s: a question's words, in quotes. */
				$lines[] = esc_html( sprintf( __( '%s is a new question, though its words are those of one that is removed: earlier answers do not show in it.', 'wpcredits-program-manager' ), $names[ $column ] ) );
			}
		}

		return $lines;
	}

	/**
	 * The questions added and removed: the new ones by the newer copy's words, the ones that are gone by the older one's.
	 *
	 * @param array    $diff `WPCPM_Track_Diff::between()`.
	 * @param string[] $is   What the questions of the newer copy are called.
	 * @param string[] $was  What the older one's are.
	 * @return string[] Escaped, one for each line.
	 */
	private static function come_and_gone( array $diff, array $is, array $was ): array {
		$lines = array();

		if ( array() !== $diff['added'] ) {
			$lines[] = esc_html( __( 'Added:', 'wpcredits-program-manager' ) . ' ' . self::listed( $diff['added'], $is ) );
		}

		if ( array() !== $diff['removed'] ) {
			$lines[] = esc_html( __( 'Removed:', 'wpcredits-program-manager' ) . ' ' . self::listed( $diff['removed'], $was ) );
		}

		return $lines;
	}

	/**
	 * What changed of the track itself. A partner's key and the words of a long text are not for this list.
	 *
	 * @param string[] $properties The track's properties that changed.
	 * @param array    $was        The older copy.
	 * @param array    $is         The newer one.
	 * @return string[] Escaped markup, one for each line.
	 */
	private static function of_track( array $properties, array $was, array $is ): array {
		$labels = WPCPM_Track_Builder_Screen::track_labels();
		$says   = array();

		foreach ( self::by_order( $properties, $labels ) as $property ) {
			$label = (string) ( $labels[ $property ] ?? '' );

			if ( in_array( $property, array( 'label', 'status' ), true ) ) {
				$says[] = self::text( $label, $was[ $property ] ?? '', $is[ $property ] ?? '' );
			} elseif ( in_array( $property, array( 'key', 'course_url', 'learn_course_id', 'hours_target' ), true ) ) {
				$says[] = esc_html( self::short( $label, $was[ $property ] ?? '', $is[ $property ] ?? '' ) );
			} else {
				/* translators: %s: what a box of a form is called. */
				$says[] = esc_html( '' === $label ? self::something() : sprintf( __( '%s changed.', 'wpcredits-program-manager' ), $label ) );
			}
		}

		return $says;
	}

	/**
	 * What changed of one question: what a student reads with the old text and the new one, the rest in words.
	 *
	 * @param string[] $properties Its properties that changed.
	 * @param array    $was        The question before.
	 * @param array    $is         The question after.
	 * @return string[] Escaped markup, one for each line.
	 */
	private static function of_question( array $properties, array $was, array $is ): array {
		$words = self::words();
		$says  = array();

		foreach ( self::by_order( $properties, $words ) as $property ) {
			if ( in_array( $property, self::TEXTS, true ) ) {
				$line = self::text( $words[ $property ], $was[ $property ] ?? '', $is[ $property ] ?? '' );
			} else {
				$line = esc_html( self::sentence( $property, $was[ $property ] ?? '', $is[ $property ] ?? '' ) );
			}

			// A question's row and its place in that row are one place to a reader.
			$says[ $line ] = $line;
		}

		return array_values( $says );
	}

	/**
	 * What changed of a question that is no text of the form, as a sentence.
	 *
	 * @param string $property The property.
	 * @param mixed  $was      What it was, '' for nothing.
	 * @param mixed  $is       What it is.
	 * @return string Not escaped.
	 */
	private static function sentence( string $property, $was, $is ): string {
		switch ( $property ) {
			case 'optional':
				return $is ? __( 'No longer has to be answered.', 'wpcredits-program-manager' ) : __( 'Has to be answered now.', 'wpcredits-program-manager' );

			case 'required':
				return $is ? __( 'Marked as required now.', 'wpcredits-program-manager' ) : __( 'No longer marked as required.', 'wpcredits-program-manager' );

			case 'hide_from_institution':
				return $is ? __( 'Hidden from institutions now.', 'wpcredits-program-manager' ) : __( 'Institutions can read it now.', 'wpcredits-program-manager' );

			case 'read_only':
				return $is ? __( 'The program fills it in now: students see it and cannot change it.', 'wpcredits-program-manager' ) : __( 'Students fill it in themselves now.', 'wpcredits-program-manager' );

			case 'one_answer':
				return $is ? __( 'One answer is enough now for the questions under its heading.', 'wpcredits-program-manager' ) : __( 'One answer is no longer enough for the questions under its heading.', 'wpcredits-program-manager' );

			case 'mono':
				return $is ? __( 'Its box is set for code now.', 'wpcredits-program-manager' ) : __( 'Its box is no longer set for code.', 'wpcredits-program-manager' );

			case 'row':
			case 'stack':
				return __( 'Its place beside other questions changed.', 'wpcredits-program-manager' );

			case 'why':
				return __( 'Its developer note changed. No student reads it.', 'wpcredits-program-manager' );

			case 'airtable_type':
				return __( 'How its answers are kept changed.', 'wpcredits-program-manager' );

			case 'type':
				$kinds = WPCPM_Track_Editor_Screen::controls();

				return self::short( self::words()['type'], $kinds[ $was ] ?? $was, $kinds[ $is ] ?? $is );

			case 'group':
				$groups = WPCPM_Student_Report_Form::groups();

				return self::short( self::words()['group'], $groups[ $was ] ?? $was, $groups[ $is ] ?? $is );
		}

		return isset( self::words()[ $property ] ) ? self::short( self::words()[ $property ], $was, $is ) : self::something();
	}

	/**
	 * What the parts of a question are called on these two pages, by the words of its form.
	 *
	 * @return array<string, string>
	 */
	private static function words(): array {
		$place = __( 'Its place beside other questions', 'wpcredits-program-manager' );

		return array(
			'label'                 => __( 'Question', 'wpcredits-program-manager' ),
			'help'                  => __( 'Help under the box', 'wpcredits-program-manager' ),
			'note'                  => __( 'Note after it', 'wpcredits-program-manager' ),
			'lead'                  => __( 'Heading above it', 'wpcredits-program-manager' ),
			'subgroup'              => __( 'Subheading above it', 'wpcredits-program-manager' ),
			'options'               => __( 'Choices', 'wpcredits-program-manager' ),
			'type'                  => __( 'Kind of answer', 'wpcredits-program-manager' ),
			'group'                 => __( 'Group', 'wpcredits-program-manager' ),
			'optional'              => __( 'Whether it may stay empty', 'wpcredits-program-manager' ),
			'required'              => __( 'Marked required', 'wpcredits-program-manager' ),
			'one_answer'            => __( 'Whether one answer is enough', 'wpcredits-program-manager' ),
			'hide_from_institution' => __( 'Hidden from institutions', 'wpcredits-program-manager' ),
			'read_only'             => __( 'Who fills it in', 'wpcredits-program-manager' ),
			'row'                   => $place,
			'stack'                 => $place,
			'min'                   => __( 'Lowest value', 'wpcredits-program-manager' ),
			'max'                   => __( 'Highest value', 'wpcredits-program-manager' ),
			'step'                  => __( 'Step', 'wpcredits-program-manager' ),
			'maxlength'             => __( 'Length limit', 'wpcredits-program-manager' ),
			'mono'                  => __( 'Set for code', 'wpcredits-program-manager' ),
			'learn_lesson_id'       => __( 'Learn lesson', 'wpcredits-program-manager' ),
			'why'                   => __( 'Developer note', 'wpcredits-program-manager' ),
			'airtable_type'         => __( 'How its answers are kept', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Properties by what they are called, each once; one nothing is known of is said as such.
	 *
	 * @param string[] $properties The properties.
	 * @param string[] $labels     Property => what it is called.
	 * @return string[]
	 */
	private static function labels( array $properties, array $labels ): array {
		$named = array();

		foreach ( self::by_order( $properties, $labels ) as $property ) {
			$named[] = (string) ( $labels[ $property ] ?? __( 'something else', 'wpcredits-program-manager' ) );
		}

		return array_values( array_unique( $named ) );
	}

	/**
	 * Properties in the order of the words for them, and those without any last.
	 *
	 * @param string[] $properties The properties.
	 * @param string[] $labels     Property => what it is called.
	 * @return string[]
	 */
	private static function by_order( array $properties, array $labels ): array {
		return array_unique( array_merge( array_intersect( array_keys( $labels ), $properties ), $properties ) );
	}

	/**
	 * The words for a change this class knows nothing of.
	 *
	 * @return string
	 */
	private static function something(): string {
		return __( 'Something else about it changed.', 'wpcredits-program-manager' );
	}

	/**
	 * Where a question was moved to.
	 *
	 * @param string   $column The question.
	 * @param array    $is     The newer copy.
	 * @param string[] $names  What its questions are called.
	 * @return string Not escaped.
	 */
	private static function moved( string $column, array $is, array $names ): string {
		$group  = (string) ( $is['questions'][ $column ]['group'] ?? '' );
		$before = '';

		foreach ( self::questions( $is ) as $other => $spec ) {
			if ( (string) $other === $column ) {
				break;
			}

			$before = ( $spec['group'] ?? '' ) === $group ? (string) $other : $before;
		}

		if ( '' === $before ) {
			/* translators: %s: a part of the form, such as Onboarding. */
			return sprintf( __( 'Moved to the start of %s.', 'wpcredits-program-manager' ), WPCPM_Student_Report_Form::groups()[ $group ] ?? $group );
		}

		/* translators: %s: another question's words, in quotes. */
		return sprintf( __( 'Moved after %s.', 'wpcredits-program-manager' ), $names[ $before ] );
	}

	/**
	 * The old text and the new one, each on a line of its own.
	 *
	 * @param string       $label What the text is.
	 * @param string|array $was   The text before, or the choices; '' for none.
	 * @param string|array $is    The text after.
	 * @return string Escaped markup.
	 */
	private static function text( string $label, $was, $is ): string {
		$quote = static function ( $text ): string {
			return implode( ', ', array_map( array( __CLASS__, 'quoted' ), array_map( 'strval', array_filter( (array) $text, 'is_scalar' ) ) ) );
		};
		$was   = '' === $was ? '' : $quote( $was );
		$is    = '' === $is ? '' : $quote( $is );

		$line  = static function ( string $words, string $text, string $more = '' ): string {
			return '<span class="wpcpm-tracks-change__text' . $more . '">' . esc_html( $words . ' ' . $text ) . '</span>';
		};

		if ( '' === $was ) {
			$says = $line( __( 'Added:', 'wpcredits-program-manager' ), $is );
		} elseif ( '' === $is ) {
			$says = $line( __( 'Removed:', 'wpcredits-program-manager' ), $was );
		} else {
			$says = $line( __( 'Before:', 'wpcredits-program-manager' ), $was, ' wpcpm-tracks-change__text--was' ) . $line( __( 'After:', 'wpcredits-program-manager' ), $is );
		}

		return esc_html( $label ) . $says;
	}

	/**
	 * A short value with what it was.
	 *
	 * @param string $label What the value is.
	 * @param mixed  $was   The value before, '' for none.
	 * @param mixed  $is    The value after.
	 * @return string Not escaped.
	 */
	private static function short( string $label, $was, $is ): string {
		$none = __( 'none', 'wpcredits-program-manager' );

		return sprintf(
			/* translators: 1: what a value is, such as Highest value, 2: the value, 3: what it was before. */
			__( '%1$s: %2$s, was %3$s', 'wpcredits-program-manager' ),
			$label,
			is_scalar( $is ) && '' !== (string) $is ? (string) $is : $none,
			is_scalar( $was ) && '' !== (string) $was ? (string) $was : $none
		);
	}

	/**
	 * One name with the lines under it.
	 *
	 * @param string   $name What they are about, not escaped.
	 * @param string[] $says Escaped markup, one for each line.
	 * @return string Escaped markup.
	 */
	private static function item( string $name, array $says ): string {
		$lines = array_map(
			static function ( string $line ): array {
				return array( 'body' => $line );
			},
			$says
		);

		return '<strong>' . esc_html( $name ) . '</strong>' . WPCPM_UI::checklist( $lines );
	}

	/**
	 * Several questions by their names.
	 *
	 * @param string[] $columns The questions.
	 * @param string[] $names   What each is called.
	 * @return string Not escaped.
	 */
	private static function listed( array $columns, array $names ): string {
		return implode( ', ', array_intersect_key( array_replace( array_flip( $columns ), $names ), array_flip( $columns ) ) );
	}

	/**
	 * The questions of a copy in the order of the form: by its parts, and in each as they stand.
	 *
	 * @param array $definition The copy.
	 * @return string[]
	 */
	private static function in_order( array $definition ): array {
		$questions = self::questions( $definition );
		$order     = array_fill_keys( array_keys( WPCPM_Student_Report_Form::groups() ), array() );

		foreach ( $questions as $column => $spec ) {
			$order[ (string) ( $spec['group'] ?? '' ) ][] = (string) $column;
		}

		return array_merge( ...array_values( $order ) );
	}

	/**
	 * The questions of a copy.
	 *
	 * @param array $definition The copy.
	 * @return array[] Column => question.
	 */
	private static function questions( array $definition ): array {
		return array_filter( (array) ( $definition['questions'] ?? array() ), 'is_array' );
	}

	/**
	 * Words in quotes.
	 *
	 * @param string $words The words.
	 * @return string
	 */
	private static function quoted( string $words ): string {
		return '"' . $words . '"';
	}
}
