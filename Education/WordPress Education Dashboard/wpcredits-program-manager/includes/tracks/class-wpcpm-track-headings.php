<?php
/**
 * What the questions of a track stand under.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which questions stand under another heading than before, and which count where one answer is enough.
 *
 * A heading belongs to the first question under it, and goes where that question goes: moved past the next one, or
 * removed, it leaves that one to the heading before. The student's form reads what is asked of a student off the same
 * headings (`WPCPM_Student_Report_Form::proof_runs()`), so a change of order can change what counts as done. The page
 * Publish names those questions (`WPCPM_Track_History_Screen::heading_lines()`), and nothing here changes one.
 */
final class WPCPM_Track_Headings {
	/**
	 * The questions both copies have that would stand under another heading, or count towards another "one answer is enough".
	 *
	 * @param array $before The older copy of the track.
	 * @param array $after  The newer one.
	 * @return array[] Each `what` (`heading`, or `one` for "one answer is enough"), `was` and `is`, a heading's words with ''
	 *                 for none, and `columns`, the questions it is so for.
	 */
	public static function between( array $before, array $after ): array {
		$old   = self::under( $before );
		$new   = self::under( $after );
		$lines = array();

		foreach ( array( 'heading', 'one' ) as $what ) {
			foreach ( array_intersect_key( $new, $old ) as $column => $is ) {
				$was = $old[ $column ];

				if ( self::stays( $what, $was, $is, $new ) ) {
					continue;
				}

				$from = 'one' === $what && ! $was['one'] ? '' : $was['words'];
				$to   = 'one' === $what && ! $is['one'] ? '' : $is['words'];
				$line = $what . "\n" . $from . "\n" . $to;

				$lines[ $line ]              = $lines[ $line ] ?? array(
					'what'    => $what,
					'was'     => $from,
					'is'      => $to,
					'columns' => array(),
				);
				$lines[ $line ]['columns'][] = (string) $column;
			}
		}

		return array_values( $lines );
	}

	/**
	 * Whether a question stands where it stood.
	 *
	 * Two headings can hold the same words, and one can be handed to the next question when its first one goes. So the same
	 * words are the same heading, unless the question that held them leads questions of its own still, without this one.
	 *
	 * @param string  $what What is asked: `heading`, or `one`.
	 * @param array   $was  Where the question stood, as `under()` gives it.
	 * @param array   $is   Where it stands.
	 * @param array[] $new  Where every question of the newer copy stands.
	 * @return bool
	 */
	private static function stays( string $what, array $was, array $is, array $new ): bool {
		$same_words = $was['words'] === $is['words'];
		$same_first = $was['first'] === $is['first'];

		if ( 'heading' === $what ) {
			$leads_now   = $new[ $was['first'] ]['first'] ?? null;
			$leads_still = $leads_now === $was['first'];

			return $same_words && ( '' === $is['words'] || $same_first || ! $leads_still );
		}

		// Between two headings in the same words, the line of the heading names the question.
		return $was['one'] === $is['one'] && ( ! $is['one'] || $same_words || $same_first );
	}

	/**
	 * What each question of a copy stands under, by the student's form's own rule.
	 *
	 * @param array $definition The copy.
	 * @return array<string, array{first: string, words: string, one: bool}> Column => the question its heading stands on, the
	 *         heading's words ('' for none), and whether one answer is enough for those under it.
	 */
	public static function under( array $definition ): array {
		$fields = WPCPM_Track_Definition::compile_fields( $definition );
		$under  = array();

		foreach ( WPCPM_Student_Report_Form::proof_runs( $fields, true ) as $run ) {
			$first = (string) $run['names'][0];
			$spec  = $fields[ $first ];
			$place = array(
				'first' => $first,
				'words' => empty( $spec['lead'] ) && empty( $spec['subgroup'] ) ? '' : (string) $run['title'],
				'one'   => ! empty( $spec['one_answer'] ),
			);

			foreach ( $run['names'] as $column ) {
				$under[ $column ] = $place;
			}
		}

		return $under;
	}
}
