<?php
/**
 * Where a question of a track stands in the student's form.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A question's place as one choice: at the start of a group, or after one of its questions.
 *
 * The choice travels as `start-` and the group's name, or `after-`, a mark of the question's column and the group's name,
 * since a column is any text and a list's value is none that survives every browser. The group is in both: a question that
 * was moved to another one meanwhile is no longer the place somebody chose. A heading goes with the question that carries it, as it
 * does when an arrow moves that question (`WPCPM_Track_Headings`).
 */
final class WPCPM_Track_Place {
	/** The list, and the place that was chosen in it when it was drawn. */
	const FIELD       = 'wpcpm_place';
	const FIELD_DRAWN = 'wpcpm_place_drawn';

	/** The most characters of a heading, and of a question's words, in the list. */
	const LONGEST = 80;

	/**
	 * The place at the start of a group.
	 *
	 * @param string $group The group.
	 * @return string
	 */
	public static function start( string $group ): string {
		return 'start-' . $group;
	}

	/**
	 * The place after a question.
	 *
	 * @param string $column The question's column.
	 * @param string $group  The group it is in.
	 * @return string
	 */
	public static function after( string $column, string $group ): string {
		return 'after-' . md5( $column ) . '-' . $group;
	}

	/**
	 * The end of a heading's row, by the question that carries the heading. An address holds it, and it is read when the page
	 * is drawn (`behind()`), so that it leads there after the questions were moved too. No form sends one.
	 *
	 * @param string $column That question's column.
	 * @return string
	 */
	public static function under( string $column ): string {
		return 'under-' . md5( $column );
	}

	/**
	 * The place an address names: the end of a heading's row as the place after the row's last question, any other as it is.
	 *
	 * @param array  $questions Column => spec, in order.
	 * @param string $place     The place.
	 * @return string '' when the heading is gone.
	 */
	public static function behind( array $questions, string $place ): string {
		if ( 0 !== strpos( $place, 'under-' ) ) {
			return $place;
		}

		$under = WPCPM_Track_Headings::under( array( 'questions' => $questions ) );
		$last  = '';

		foreach ( $under as $column => $at ) {
			if ( isset( $under[ $at['first'] ] ) && self::under( $at['first'] ) === $place ) {
				$last = self::after( (string) $column, (string) ( $questions[ $column ]['group'] ?? '' ) );
			}
		}

		return $last;
	}

	/**
	 * The place behind the last question of a group.
	 *
	 * @param array  $questions Column => spec, in order.
	 * @param string $group     The group.
	 * @return string
	 */
	public static function end( array $questions, string $group ): string {
		$columns = self::of_group( $questions, $group );

		return array() === $columns ? self::start( $group ) : self::after( end( $columns ), $group );
	}

	/**
	 * Where a question stands.
	 *
	 * @param array  $questions Column => spec, in order.
	 * @param string $column    The question's column.
	 * @return string '' when it is not one of them.
	 */
	public static function of( array $questions, string $column ): string {
		if ( ! isset( $questions[ $column ] ) ) {
			return '';
		}

		$group   = (string) ( $questions[ $column ]['group'] ?? '' );
		$columns = self::of_group( $questions, $group );
		$at      = (int) array_search( $column, $columns, true );

		return 0 === $at ? self::start( $group ) : self::after( $columns[ $at - 1 ], $group );
	}

	/**
	 * Where a question that comes back to the draft goes: where it stands on the live site, when the question before it there
	 * is on the draft, in the group this one goes in.
	 *
	 * @param array  $live   The live copy's questions, column => spec, in order.
	 * @param string $column The question.
	 * @param array  $draft  The draft's, without it.
	 * @param string $group  The group it goes in.
	 * @return string '' for no such place.
	 */
	public static function again( array $live, string $column, array $draft, string $group ): string {
		$place = self::of( $live, $column );
		$at    = self::at( $draft, $place );

		return null === $at || $at['group'] !== $group ? '' : $place;
	}

	/**
	 * The questions in the live copy's order, when that moves none of them inside its group. Which group comes first is no
	 * part of the form, so a question that comes back as the only one of its group leaves nothing to publish.
	 *
	 * @param array $live      The live copy's questions, column => spec, in order.
	 * @param array $questions The draft's.
	 * @return array The draft's, in one order or the other.
	 */
	public static function as_live( array $live, array $questions ): array {
		if ( array() !== array_diff_key( $live, $questions ) || array() !== array_diff_key( $questions, $live ) ) {
			return $questions;
		}

		$ordered = array_replace( $live, $questions );

		foreach ( WPCPM_Track_Definition::GROUPS as $group ) {
			if ( self::of_group( $ordered, $group ) !== self::of_group( $questions, $group ) ) {
				return $questions;
			}
		}

		return $ordered;
	}

	/**
	 * The group a place is in, and the question it comes after.
	 *
	 * @param array  $questions Column => spec, in order.
	 * @param string $place     The place.
	 * @return array{group: string, after: string}|null `after` is '' at the start; null when there is no such place, as when
	 *                                                  its question is gone, or in another group.
	 */
	public static function at( array $questions, string $place ): ?array {
		foreach ( WPCPM_Track_Definition::GROUPS as $group ) {
			if ( self::start( $group ) === $place ) {
				return array(
					'group' => $group,
					'after' => '',
				);
			}
		}

		foreach ( $questions as $column => $spec ) {
			$group = (string) ( $spec['group'] ?? '' );

			if ( self::after( (string) $column, $group ) === $place ) {
				return array(
					'group' => $group,
					'after' => (string) $column,
				);
			}
		}

		return null;
	}

	/**
	 * Put a question in a place, in that place's group, and leave every other where it is.
	 *
	 * @param array  $questions Column => spec, in order.
	 * @param string $column    The question's column.
	 * @param string $place     The place.
	 * @return array|null The questions, unchanged when it stands there; null when there is no such place.
	 */
	public static function put( array $questions, string $column, string $place ): ?array {
		$rest = array_diff_key( $questions, array( $column => true ) );
		$at   = self::at( $rest, $place );

		if ( null === $at || ! isset( $questions[ $column ] ) ) {
			return null;
		}

		if ( self::of( $questions, $column ) === $place ) {
			return $questions;
		}

		$question          = $questions[ $column ];
		$question['group'] = $at['group'];
		$first             = self::of_group( $rest, $at['group'] )[0] ?? null;
		$placed            = array();

		foreach ( $rest as $name => $spec ) {
			if ( '' === $at['after'] && (string) $name === $first ) {
				$placed[ $column ] = $question;
			}

			$placed[ $name ] = $spec;

			if ( '' !== $at['after'] && (string) $name === $at['after'] ) {
				$placed[ $column ] = $question;
			}
		}

		// A group without a question has no order of its own yet.
		return $placed + array( $column => $question );
	}

	/**
	 * The list of places, by group, as `WPCPM_UI::field()` takes a select's options.
	 *
	 * @param array    $questions Column => spec, in order.
	 * @param string[] $groups    The groups the question may be in, name => words.
	 * @param string   $mine      The question's column, which is no place for itself; '' for one that is being added.
	 * @return array[]
	 */
	public static function options( array $questions, array $groups, string $mine = '' ): array {
		$options = array();
		$now     = (string) ( $questions[ $mine ]['group'] ?? '' );

		// A draft saved before the rule about Total hours may hold a question where none like it may stay.
		if ( '' !== $now && ! isset( $groups[ $now ] ) ) {
			$options[] = array(
				'label'   => WPCPM_Track_Editor_Screen::groups()[ $now ] ?? $now,
				'options' => array( self::of( $questions, $mine ) => __( 'Where it is now', 'wpcredits-program-manager' ) ),
			);
		}

		foreach ( $groups as $group => $label ) {
			$places = array( self::start( $group ) => __( 'At the start', 'wpcredits-program-manager' ) );

			foreach ( array_diff_key( self::words( $questions, $group ), array( $mine => '' ) ) as $column => $words ) {
				/* translators: %s: a question's words. One of the places another question can be put in. */
				$places[ self::after( (string) $column, (string) $group ) ] = sprintf( __( 'After %s', 'wpcredits-program-manager' ), $words );
			}

			$options[] = array(
				'label'   => $label,
				'options' => $places,
			);
		}

		return $options;
	}

	/**
	 * What each question of a group is called in the list: its words, with the heading above it when another one has the same,
	 * and the name its answers are kept under when that does not tell them apart either.
	 *
	 * @param array  $questions Column => spec, in order.
	 * @param string $group     The group.
	 * @return array<string, string> Column => words.
	 */
	private static function words( array $questions, string $group ): array {
		$columns = self::of_group( $questions, $group );
		$under   = WPCPM_Track_Headings::under( array( 'questions' => $questions ) );
		$words   = array();

		foreach ( $columns as $column ) {
			$words[ $column ] = self::cut( (string) ( $questions[ $column ]['label'] ?? '' ) );
		}

		foreach ( self::repeated( $words ) as $column => $said ) {
			$heading = self::cut( (string) ( $under[ $column ]['words'] ?? '' ) );

			$words[ $column ] = '' === $heading ? $said : $heading . ' - ' . $said;
		}

		foreach ( self::repeated( $words ) as $column => $said ) {
			$words[ $column ] = $said . ' (' . $column . ')';
		}

		return $words;
	}

	/**
	 * The ones that read as another one does.
	 *
	 * @param string[] $words Column => words.
	 * @return string[]
	 */
	private static function repeated( array $words ): array {
		$times = array_count_values( $words );

		return array_filter(
			$words,
			static function ( string $said ) use ( $times ): bool {
				return $times[ $said ] > 1;
			}
		);
	}

	/**
	 * Words short enough for a list.
	 *
	 * @param string $words The words, as they are stored.
	 * @return string
	 */
	private static function cut( string $words ): string {
		$words = trim( WPCPM_Typed_Text::typed_text( $words ) );

		return mb_strlen( $words ) > self::LONGEST ? rtrim( mb_substr( $words, 0, self::LONGEST ) ) . '...' : $words;
	}

	/**
	 * The columns of a group, in order.
	 *
	 * @param array  $questions Column => spec, in order.
	 * @param string $group     The group.
	 * @return string[]
	 */
	private static function of_group( array $questions, string $group ): array {
		$columns = array();

		foreach ( $questions as $column => $spec ) {
			if ( is_array( $spec ) && isset( $spec['group'] ) && $spec['group'] === $group ) {
				$columns[] = (string) $column;
			}
		}

		return $columns;
	}
}
