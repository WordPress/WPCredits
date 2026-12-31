<?php
/**
 * A track's certificate: what a student has to do for it, its code, and where the code is shown.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the Track Builder knows of a track's certificate.
 *
 * Three things make one: the rule, which the track's definition holds (`WPCPM_Track_Store::write_certificate()`); the code,
 * which `WPCPM_Certificate_Codes` keeps sealed; and a question of the form that shows it, filled in by the program. The
 * commands `wp wpcredits track_certificate` and `certificate_code` write the same two.
 *
 * The code is a secret of the program. A student who did what the rule asks sees it on their Student Report Card, and so
 * does an Administrator who opens that card (`WPCPM_Certificate_Codes::for_enrollment()`); nobody else does. Nothing here
 * answers it: whether there is one, how many students read it and how many wait for it is all that is asked. The presses are
 * `WPCPM_Track_Certificate_Press`'s, the page's part `WPCPM_Track_Certificate_View`'s.
 */
final class WPCPM_Track_Certificate {
	/** The press that saves what a student has to do. */
	const ACTION_RULE = 'wpcpm_track_certificate_rule';

	/** The press that takes the certificate off a track: what a student has to do, not the code. */
	const ACTION_REMOVE = 'wpcpm_track_certificate_remove';

	/** The press that sets the code or replaces it. */
	const ACTION_CODE = 'wpcpm_track_certificate_code';

	/** The press that takes the code away. */
	const ACTION_CODE_REMOVE = 'wpcpm_track_certificate_code_remove';

	/** The press that gives the code a place on the form: a question of the draft. */
	const ACTION_PLACE = 'wpcpm_track_certificate_place';

	/** The press that shows the code to the students who had done what it asks before anybody chose it. */
	const ACTION_SHOW = 'wpcpm_track_certificate_show';

	/** The code as typed. Drawn empty on every page, and read once by the press that keeps it. */
	const FIELD_CODE = 'wpcpm_certificate_code';

	/** The box to tick before a code that is set is replaced. */
	const FIELD_SURE = 'wpcpm_certificate_sure';

	/** Which code the page was drawn from (`WPCPM_Certificate_Codes::mark()`). */
	const FIELD_MARK = 'wpcpm_certificate_mark';

	/** The hours a student has to reach, as typed. */
	const FIELD_HOURS = 'wpcpm_certificate_hours';

	/** The questions a student has to answer, each by its `token()`. */
	const FIELD_ASKED = 'wpcpm_certificate_asked';

	/**
	 * What the page's message of a refused press holds beside its words: which form it was (`part`, `rule` or `code`), what
	 * was typed (`typed`, never for the code) and why not (`problems`).
	 */
	const KEPT = 'certificate';

	/**
	 * A live track's certificate, as its page says it.
	 *
	 * The rule is the published copy's, which is the one a student is measured by. A rule with hours counts them only on a
	 * track with an hours target, as `WPCPM_Certificate_Codes::rule_met()` does.
	 *
	 * @param int $track The track.
	 * @return array `key`, the track's; `target`, its hours target, 0 for none; `rule`, whether it has a rule; `hours`, the
	 *               hours the rule asks, 0 for none; `asked`, the columns it asks; `code`, whether a code is kept; `place`,
	 *               the words of the question that shows the code, '' for none; `waits`, the same for a question that is
	 *               saved and not published; `loses`, whether the live form has such a question and the draft has none.
	 */
	public static function of( int $track ): array {
		$live   = (array) WPCPM_Track_Store::published( $track );
		$rule   = $live['certificate'] ?? null;
		$key    = (string) ( $live['key'] ?? '' );
		$target = (int) ( $live['hours_target'] ?? 0 );
		$hours  = is_array( $rule ) && is_numeric( $rule['hours'] ?? null ) && $target > 0 ? (int) $rule['hours'] : 0;
		$place  = self::place( $live );
		$draft  = self::place( (array) WPCPM_Track_Store::get( $track ) );

		return array(
			'key'    => $key,
			'target' => $target,
			'rule'   => null !== $rule,
			'hours'  => $hours,
			'asked'  => is_array( $rule ) ? WPCPM_Track_Definition::certificate_questions( $live ) : array(),
			'code'   => WPCPM_Certificate_Codes::has( $key ),
			'place'  => $place,
			'waits'  => '' === $place ? $draft : '',
			'loses'  => '' !== $place && '' === $draft,
		);
	}

	/**
	 * The words of the question that shows a student the code: one line of text the program fills in, whose name starts as a
	 * code's does, which is how the Student Report Card knows it. One of another kind would show something else than the
	 * code: a tick box, for one, only Yes or No.
	 *
	 * @param array $definition A copy of the track.
	 * @return string '' when the copy has none.
	 */
	private static function place( array $definition ): string {
		foreach ( (array) ( $definition['questions'] ?? array() ) as $column => $spec ) {
			if ( 'text' === ( $spec['type'] ?? '' ) && ! empty( $spec['read_only'] ) && WPCPM_Student_Report_Form::is_code_column( (string) $column ) ) {
				return self::words( (array) $definition['questions'], (string) $column );
			}
		}

		return '';
	}

	/**
	 * A question's words, or its column's name for one that has none or is not there.
	 *
	 * @param array  $questions The questions, by column.
	 * @param string $column    The question.
	 * @return string
	 */
	private static function words( array $questions, string $column ): string {
		$words = trim( (string) ( $questions[ $column ]['label'] ?? '' ) );

		return '' !== $words ? $words : $column;
	}

	/**
	 * A copy's questions as a student reads them, under the headings they stand under.
	 *
	 * @param array $definition A copy of the track.
	 * @return array[] In the form's order, each `group`, one of `WPCPM_Track_Definition::GROUPS`; `title`, the heading's
	 *                 words, '' for none; and `questions`, column => words.
	 */
	public static function headings( array $definition ): array {
		$fields = WPCPM_Track_Definition::compile_fields( $definition );
		$found  = array();

		foreach ( WPCPM_Student_Report_Form::proof_runs( $fields, true ) as $run ) {
			$first = $fields[ $run['names'][0] ];
			$title = empty( $first['lead'] ) && empty( $first['subgroup'] ) ? '' : (string) $run['title'];
			$words = array();

			foreach ( $run['names'] as $column ) {
				$words[ $column ] = self::words( $fields, (string) $column );
			}

			$last = array_key_last( $found );

			// The form gives each question before a group's first heading a run of its own: here they are one.
			if ( '' === $title && null !== $last && '' === $found[ $last ]['title'] && $found[ $last ]['group'] === (string) $run['group'] ) {
				$found[ $last ]['questions'] += $words;

				continue;
			}

			$found[] = array(
				'group'     => (string) $run['group'],
				'title'     => $title,
				'questions' => $words,
			);
		}

		return $found;
	}

	/**
	 * A question as the form posts it. A column's name can hold any character, one a box or a browser would change on the
	 * way among them, so the form says which question it is without its name.
	 *
	 * @param string $column The question.
	 * @return string
	 */
	public static function token( string $column ): string {
		return 'q' . substr( md5( $column ), 0, 12 );
	}

	/**
	 * The questions a rule can ask, under their headings: those both copies have, since both hold the rule. Not one the
	 * program fills in, which no student answers; not Hours, which have a box of their own; and not one whose answer is kept
	 * for after the program, apart from the answers a rule reads (`WPCPM_Student_Report_Form::after_columns()`). What the
	 * rule asks already is offered whatever it is, so that a Save does not drop it unseen.
	 *
	 * @param int $track The track, live.
	 * @return array[] As `headings()`, without a heading that has none.
	 */
	public static function offered( int $track ): array {
		$live  = (array) WPCPM_Track_Store::published( $track );
		$saved = (array) WPCPM_Track_Store::get( $track );
		$asked = isset( $live['certificate'] ) ? WPCPM_Track_Definition::certificate_questions( $live ) : array();
		$apart = array_merge( array( WPCPM_Track_Definition::HOURS_COLUMN ), WPCPM_Student_Report_Form::after_columns() );
		$found = array();

		foreach ( self::headings( $live ) as $heading ) {
			foreach ( array_keys( $heading['questions'] ) as $column ) {
				$spec = $live['questions'][ $column ];
				$free = empty( $spec['read_only'] ) && ! in_array( (string) $column, $apart, true );

				if ( ! isset( $saved['questions'][ $column ] ) || ( ! $free && ! in_array( (string) $column, $asked, true ) ) ) {
					unset( $heading['questions'][ $column ] );
				}
			}

			if ( array() !== $heading['questions'] ) {
				$found[] = $heading;
			}
		}

		return $found;
	}

	/**
	 * What the form holds before anybody types: the rule, or for a track without one the questions marked required.
	 *
	 * @param int $track The track, live.
	 * @return array `hours`, as the box shows them, and `asked`, the tokens of the questions chosen.
	 */
	public static function drawn( int $track ): array {
		$has  = self::of( $track );
		$live = (array) WPCPM_Track_Store::published( $track );

		return array(
			'hours' => $has['hours'] > 0 ? (string) $has['hours'] : '',
			'asked' => array_map( array( __CLASS__, 'token' ), WPCPM_Track_Definition::certificate_questions( $live ) ),
		);
	}

	/**
	 * The words of some questions of a live track, in the form's order. Two questions of the track with the same words are
	 * told apart by their heading.
	 *
	 * @param int      $track   The track.
	 * @param string[] $columns The questions.
	 * @return string[]
	 */
	public static function named( int $track, array $columns ): array {
		$headings = self::headings( (array) WPCPM_Track_Store::published( $track ) );
		$times    = array_count_values( array_merge( array(), ...array_map( 'array_values', array_column( $headings, 'questions' ) ) ) );
		$named    = array();

		foreach ( $headings as $heading ) {
			foreach ( $heading['questions'] as $column => $words ) {
				if ( in_array( (string) $column, $columns, true ) ) {
					$named[ $column ] = $times[ $words ] > 1 && '' !== $heading['title']
						/* translators: 1: a heading of the report form, 2: the words of a question under it. */
						? sprintf( __( '%1$s: %2$s', 'wpcredits-program-manager' ), $heading['title'], $words )
						: $words;
				}
			}
		}

		// A question the track no longer has is still asked, so it is not left out.
		foreach ( $columns as $column ) {
			$named += array( $column => $column );
		}

		return array_values( $named );
	}

	/**
	 * How many students see a code today, or would as soon as one is set: none while no question of the live form shows it.
	 *
	 * @param array $has `of()`.
	 * @return int
	 */
	public static function seen_by( array $has ): int {
		return '' === $has['place'] ? 0 : WPCPM_Certificate_Codes::readers( $has['key'] );
	}

	/**
	 * What is said of a certificate, in one place: the card on the track's own page and Publish say the same.
	 *
	 * @param string $what `draft`, a track that is not live; `none`, no certificate; `rule`, a code and no rule; `empty`, a
	 *                     rule that asks for nothing; `code`, no code; `place`, no question that shows it; `waits`, one that
	 *                     is not live; `loses`, one that is live and not in the draft.
	 * @param array  $has  `of()`, whose question `waits` names.
	 * @return string
	 */
	public static function says( string $what, array $has = array() ): string {
		switch ( $what ) {
			case 'draft':
				return __( 'Set the certificate once the track is live.', 'wpcredits-program-manager' );
			case 'rule':
				return __( 'The code is kept, but no more students get it until you choose what they have to do.', 'wpcredits-program-manager' );
			case 'empty':
				return __( 'Nothing is chosen, so no student gets the code.', 'wpcredits-program-manager' );
			case 'code':
				return __( 'The code is not set.', 'wpcredits-program-manager' );
			case 'place':
				return __( 'The form has no place for the code yet.', 'wpcredits-program-manager' );
			case 'waits':
				/* translators: %s: the words of a question. */
				return sprintf( __( 'The question "%s" is saved, but it is not live yet.', 'wpcredits-program-manager' ), (string) ( $has['waits'] ?? '' ) );
			case 'loses':
				return __( 'The draft has no place for the code any more. Once you publish it, no student sees the code.', 'wpcredits-program-manager' );
			default:
				return __( 'This track gives no certificate.', 'wpcredits-program-manager' );
		}
	}

	/**
	 * What a certificate still lacks before a student sees its code, or would lack once its draft is published.
	 *
	 * @param array $has `of()`.
	 * @return string[] Words `says()` knows, in the order they are done; none when it lacks nothing.
	 */
	public static function lacks( array $has ): array {
		$lacks = array();

		if ( ! $has['rule'] ) {
			$lacks[] = $has['code'] ? 'rule' : 'none';
		} elseif ( self::asks_nothing( $has ) ) {
			$lacks[] = 'empty';
		}

		if ( ! $has['code'] ) {
			$lacks[] = 'code';
		}

		if ( '' === $has['place'] ) {
			$lacks[] = '' === $has['waits'] ? 'place' : 'waits';
		} elseif ( $has['loses'] ) {
			$lacks[] = 'loses';
		}

		return $lacks;
	}

	/**
	 * How far a certificate is. A track may do without one, so with neither a rule nor a code nothing is to do.
	 *
	 * @param array $has `of()`.
	 * @return string `done`, `todo` or `optional`.
	 */
	public static function state( array $has ): string {
		if ( ! $has['rule'] && ! $has['code'] ) {
			return 'optional';
		}

		return array() === self::lacks( $has ) ? 'done' : 'todo';
	}

	/**
	 * Whether a rule asks for no question and no hours, which no student meets.
	 *
	 * @param array $has `of()`.
	 * @return bool
	 */
	public static function asks_nothing( array $has ): bool {
		return $has['rule'] && array() === $has['asked'] && 0 === $has['hours'];
	}

	/**
	 * Whether a student who has done what is asked sees a code: there is a rule, the code is set and the live form has a
	 * place for it. A draft that lost the place changes nothing of that until it is published.
	 *
	 * @param array $has `of()`.
	 * @return bool
	 */
	public static function ready( array $has ): bool {
		return array() === array_diff( self::lacks( $has ), array( 'loses' ) );
	}

	/**
	 * How many students have done what is asked and hold no code day.
	 *
	 * @param array $has `of()`.
	 * @return int
	 */
	public static function waiting( array $has ): int {
		return count( self::who_waits( $has ) );
	}

	/**
	 * The students who have done what is asked and hold no code day: those who had done it before the rule was saved and
	 * are there to read the code.
	 *
	 * @param array $has `of()`.
	 * @return int[] The post IDs of their enrollments.
	 */
	public static function who_waits( array $has ): array {
		return $has['rule'] ? WPCPM_Certificate_Codes::waiting( $has['key'] ) : array();
	}

	/**
	 * What is said of those who wait for the code, on the track's own page and on Publish.
	 *
	 * @param int $many How many wait.
	 * @return string
	 */
	public static function waiting_words( int $many ): string {
		/* translators: %s: a number of students. */
		return sprintf( _n( '%s student has done what the certificate asks and does not see the code yet.', '%s students have done what the certificate asks and do not see the code yet.', $many, 'wpcredits-program-manager' ), number_format_i18n( $many ) );
	}

	/**
	 * What is asked before the code is shown to those who wait for it.
	 *
	 * @param int $many How many wait.
	 * @return string
	 */
	public static function show_question( int $many ): string {
		return sprintf(
			/* translators: %s: a number of students. */
			_n(
				'Show the certificate code to %s student now? They have done what the certificate asks, and they keep it.',
				'Show the certificate code to %s students now? They have done what the certificate asks. Each of them keeps it.',
				$many,
				'wpcredits-program-manager'
			),
			number_format_i18n( $many )
		);
	}

	/**
	 * What is asked before the code is taken away.
	 *
	 * @param array $has `of()`.
	 * @return string
	 */
	public static function code_question( array $has ): string {
		$many = self::seen_by( $has );

		if ( 0 === $many ) {
			return __( 'Remove the certificate code? No student can see it today. The site keeps no copy.', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: %s: a number of students. */
			_n(
				'Remove the certificate code? %s student can see it today, and would no longer see it. The site keeps no copy.',
				'Remove the certificate code? %s students can see it today, and would no longer see it. The site keeps no copy.',
				$many,
				'wpcredits-program-manager'
			),
			number_format_i18n( $many )
		);
	}

	/**
	 * What is asked before the certificate is taken off a track.
	 *
	 * @param array $has `of()`.
	 * @return string
	 */
	public static function remove_question( array $has ): string {
		$many = $has['code'] ? self::seen_by( $has ) : 0;
		$asks = __( 'Remove the certificate from this track? No more students get the code after that.', 'wpcredits-program-manager' );

		if ( 0 === $many ) {
			return $asks . ' ' . __( 'No student can see it today.', 'wpcredits-program-manager' );
		}

		/* translators: %s: a number of students. */
		return $asks . ' ' . sprintf( _n( '%s student can see it today and keeps it.', '%s students can see it today and keep it.', $many, 'wpcredits-program-manager' ), number_format_i18n( $many ) );
	}

	/**
	 * The question that shows a student the code: its name, by which the Student Report Card knows it, and what it is. Its
	 * words are the form's, which is written in English on every site. The help says why the row is empty before that: it
	 * is all a student finds there until then.
	 *
	 * @param array $definition The track's draft.
	 * @return array{0: string, 1: array}
	 */
	public static function place_question( array $definition ): array {
		return array(
			'Certificate code (' . ( $definition['label'] ?? '' ) . ')',
			array(
				'type'                  => 'text',
				'group'                 => 'wrapup',
				'label'                 => 'Certificate code',
				'read_only'             => true,
				'hide_from_institution' => true,
				'help'                  => 'The code appears here once you have done everything the certificate asks. You do not type anything here.',
				'airtable_type'         => WPCPM_Track_Columns::TYPES['text'],
			),
		);
	}
}
