<?php
/**
 * A program track as data: what the Track Builder stores and what the live site runs.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One track's definition: its shape, its rules, and the two things compiled from it.
 *
 * **A question is exactly a `WPCPM_Student_Report_Form::fields()` entry, keyed by its
 * Airtable column,** plus three properties the form never sees (`AUTHORING`). That is the
 * whole design. The program's four original forms, written in PHP until the Track Builder
 * replaced them, were passed through `json_encode()` and back on 10 September 2026 and came
 * back identical, so a definition holds everything a form holds, and everything downstream of
 * `fields()` - the renderer, `WPCPM_Field_Value`, `handle_save()`, the screenshot store - runs a
 * definition's form unchanged.
 *
 * The rules were set from what those four forms use, a probe of all 115 questions, and the
 * suites hold them to it: every rule here accepts the four seed definitions
 * (bin/test-track-definitions.php) and their compiled forms (bin/test-report-form.php).
 *
 * Nothing here reads WordPress state. What a rule needs from the site - the other tracks,
 * the statuses that mean something else, the columns the syncs own - arrives as `$context`,
 * which `WPCPM_Tracks::validation_context()` builds, so each rule is a function of its
 * arguments and the suite can ask every one of them. The four original tracks' statuses and
 * keys are the plugin's rather than the site's, so the two rules that keep them read constants:
 * `status_reserved` reads `WPCPM_Tracks::RESERVED_PAIRS` whatever the context holds, and
 * `key_reserved` reads `RESERVED_KEYS`, passing only the key the context's `locked` names.
 */
final class WPCPM_Track_Definition {

	/** The version of this shape; a stored definition says which one it was written in. */
	const SCHEMA_VERSION = 1;

	/** The ten controls `WPCPM_Student_Report_Form::render_field()` draws. */
	const TYPES = array( 'text', 'textarea', 'richtext', 'url', 'email', 'number', 'checkbox', 'select', 'image', 'team' );

	/**
	 * The form's groups, as `WPCPM_Student_Report_Form::groups()` keys them.
	 *
	 * Written out rather than read from that class, which would make these rules load the whole
	 * form; `bin/test-report-form.php` asserts that the two lists are the same.
	 */
	const GROUPS = array( 'hours', 'onboarding', 'project', 'wrapup' );

	/**
	 * Keys no new track may take: the four original tracks' (`WPCPM_Tracks::RESERVED_PAIRS`) and
	 * the other modifiers `badge()` already emits. A key is also a class name the stylesheets paint.
	 */
	const RESERVED_KEYS = array( '150h', '50h', 'dev', 'design', 'sensei', 'paused', 'pending' );

	/** Every property a track may have. */
	const TRACK_PROPERTIES = array( 'schema_version', 'status', 'key', 'label', 'course_url', 'learn_course_id', 'hours_target', 'hue', 'questions', 'sponsors', 'partners_narrative', 'certificate' );

	/**
	 * The properties of a track's certificate rule: the columns a student must have answered and the
	 * hours they must have reached before the track's certificate code is shown to them. Both are
	 * optional; with no `questions` the rule asks for the questions the track marks required
	 * (`certificate_questions()`), and with no `hours` it asks for none.
	 */
	const CERTIFICATE_PROPERTIES = array( 'questions', 'hours' );

	/**
	 * The most sponsors one track names as partners. A track is one program's course of study and a
	 * partner co-brands it; more than a handful would be a listing, not a partnership.
	 */
	const MAX_SPONSORS = 10;

	/** The shape of a sponsor key, the twin of `WPCPM_Sponsors_Index::KEY_PATTERN` (this class never loads the store). */
	const SPONSOR_KEY = '/^(rec|spo)[A-Za-z0-9]{14}\z/';

	/**
	 * The longest partners' narrative a track holds, in characters: the sponsor report's own cap on
	 * a narrative (`WPCPM_Sponsor_Report::MAX_TEXT`), so the text a partner's report is drafted with
	 * fits its block whole.
	 */
	const MAX_NARRATIVE = 5000;

	/** Every property a question may have. */
	const QUESTION_PROPERTIES = array( 'type', 'label', 'group', 'help', 'lead', 'subgroup', 'note', 'row', 'stack', 'one_answer', 'required', 'optional', 'min', 'max', 'step', 'maxlength', 'mono', 'options', 'hide_from_institution', 'read_only', 'airtable_type', 'learn_lesson_id', 'why' );

	/** The properties the form never sees; compiling strips them. */
	const AUTHORING = array( 'airtable_type', 'learn_lesson_id', 'why' );

	/** Properties that are `true` or absent. */
	const FLAGS = array( 'stack', 'one_answer', 'required', 'optional', 'mono', 'hide_from_institution', 'read_only' );

	/**
	 * The controls a question filled in by the program (`read_only`) may have.
	 *
	 * The Student Report Card draws such a question as the label-and-value row a reader of the card
	 * sees, so a student reads the value and copies it, and the form holds nothing that posts it
	 * (1.123.46, after the certificate code test of 28 October 2026). These eight are the controls
	 * that row can show. The team list and the screenshot have renderers of their own, which the row
	 * cannot stand in for, and the Hours question is the hours box; each of the three is a control of
	 * its own on the card, so none of them can be one.
	 */
	const READ_ONLY_TYPES = array( 'text', 'textarea', 'richtext', 'url', 'email', 'number', 'checkbox', 'select' );

	/** Properties holding words, other than the label. */
	const TEXTS = array( 'help', 'lead', 'subgroup', 'note', 'why' );

	/**
	 * The one column a `team` question may write.
	 *
	 * The team control is written for it: its choices are the rows of `Contribution areas`, and
	 * every link column in the base carries a reverse field in the table it points at, so a
	 * second link column would reach into a second table.
	 */
	const TEAM_COLUMN = 'Main Contribution Team';

	/**
	 * The Airtable types a question may be bound to.
	 *
	 * Computed types (formula, lookup, rollup, count and the rest) are missing because Airtable
	 * refuses every write to them; a link is allowed for the team question alone.
	 */
	const WRITABLE_TYPES = array( 'singleLineText', 'multilineText', 'richText', 'url', 'email', 'number', 'checkbox', 'singleSelect', 'multipleAttachments', 'multipleRecordLinks' );

	/**
	 * The one column the Total hours group holds: the hours box writes it (TRACKS-3).
	 *
	 * Verbatim, as `WPCPM_Student_Report_Form::render_hours()` reads it: the box draws the question
	 * keyed `Hours` and nothing else, whatever group it is in.
	 */
	const HOURS_COLUMN = 'Hours';

	/** The longest status: one line of the "Currently mentoring" box, and a chip that still reads. */
	const MAX_STATUS = 100;

	/** The longest column name Airtable accepts. */
	const MAX_COLUMN = 255;

	/**
	 * The definition in its one canonical shape, ready to validate and store.
	 *
	 * Trims the status and the name (the plugin trims a status everywhere it reads one), never
	 * a column name: `key()` hashes the name, and an Airtable name can end in a space. An empty
	 * hours target is removed rather than stored as 0, because no target and an explicit 0
	 * already mean the same thing (decision 1.9 of the design), and so is an empty partners'
	 * narrative, which is trimmed and keeps each line break as one `\n`. Every `email` question is
	 * kept off the institution's view, and a flag that is `false` or `null` is dropped, so two
	 * definitions that mean the same thing are the same bytes.
	 *
	 * @param array $definition Track definition.
	 * @return array
	 */
	public static function normalize( array $definition ) {
		if ( ! isset( $definition['schema_version'] ) ) {
			$definition['schema_version'] = self::SCHEMA_VERSION;
		}

		foreach ( array( 'status', 'label' ) as $property ) {
			if ( isset( $definition[ $property ] ) && is_string( $definition[ $property ] ) ) {
				$definition[ $property ] = trim( $definition[ $property ] );
			}
		}

		if ( array_key_exists( 'hours_target', $definition ) && ( null === $definition['hours_target'] || '' === $definition['hours_target'] ) ) {
			unset( $definition['hours_target'] );
		}

		// The partners are a list or nothing: an empty list, a list with holes or a repeated key
		// all read as the keys they hold, in the picker's order, and no keys at all reads as no
		// property, the way an empty hours target does.
		if ( array_key_exists( 'sponsors', $definition ) ) {
			$sponsors = is_array( $definition['sponsors'] ) ? array_values( array_unique( array_filter( array_map( 'strval', $definition['sponsors'] ), 'strlen' ) ) ) : $definition['sponsors'];

			if ( is_array( $sponsors ) && empty( $sponsors ) ) {
				unset( $definition['sponsors'] );
			} elseif ( is_array( $sponsors ) ) {
				$definition['sponsors'] = $sponsors;
			}
		}

		// The partners' narrative is text or nothing, as the partners are a list or nothing: each
		// line break is kept as one `\n`, whichever the browser posted, so the save measures the
		// length the box counted, and a text of spaces and line breaks alone reads as no property.
		// A value that is not text is left as it is, for the save's rule to refuse.
		if ( array_key_exists( 'partners_narrative', $definition ) ) {
			$narrative = is_string( $definition['partners_narrative'] ) ? self::narrative_text( $definition['partners_narrative'] ) : $definition['partners_narrative'];

			if ( null === $narrative || '' === $narrative ) {
				unset( $definition['partners_narrative'] );
			} else {
				$definition['partners_narrative'] = $narrative;
			}
		}

		// The certificate rule keeps its two properties only when they say something: an emptied
		// list of questions reads as none given, so the default applies, and empty hours as none, the
		// way an empty hours target does. A column given twice is kept once, as a partner is, so a
		// rule of repeats cannot grow the stored copies, and the two properties are kept in one order,
		// so two rules that say the same thing are the same bytes. Anything that is not a rule, a
		// list of questions written as an object among it, is left for `validate()`.
		if ( isset( $definition['certificate'] ) && is_array( $definition['certificate'] ) ) {
			$certificate = $definition['certificate'];

			if ( array_key_exists( 'questions', $certificate ) && is_array( $certificate['questions'] ) ) {
				$columns = $certificate['questions'];

				if ( array() === $columns ) {
					unset( $certificate['questions'] );
				} elseif ( array_values( $columns ) === $columns && count( array_filter( $columns, 'is_string' ) ) === count( $columns ) ) {
					$certificate['questions'] = array_values( array_unique( $columns ) );
				}
			}

			if ( array_key_exists( 'hours', $certificate ) && ( null === $certificate['hours'] || '' === $certificate['hours'] ) ) {
				unset( $certificate['hours'] );
			}

			$ordered = array();

			foreach ( self::CERTIFICATE_PROPERTIES as $property ) {
				if ( array_key_exists( $property, $certificate ) ) {
					$ordered[ $property ] = $certificate[ $property ];
				}
			}

			$definition['certificate'] = $ordered + $certificate;
		}

		if ( isset( $definition['questions'] ) && is_array( $definition['questions'] ) ) {
			foreach ( $definition['questions'] as $column => $spec ) {
				if ( ! is_array( $spec ) ) {
					continue;
				}

				if ( isset( $spec['type'] ) && 'email' === $spec['type'] ) {
					$spec['hide_from_institution'] = true;
				}

				foreach ( self::FLAGS as $flag ) {
					if ( array_key_exists( $flag, $spec ) && ( false === $spec[ $flag ] || null === $spec[ $flag ] ) ) {
						unset( $spec[ $flag ] );
					}
				}

				$definition['questions'][ $column ] = $spec;
			}
		}

		return $definition;
	}

	/**
	 * A definition whose questions say in their properties what their words already say: a row headed "Complete one of
	 * the following" needs one answer, and a question that stands under a heading starting with "Optional", or says in a
	 * sentence of its own that it is optional or to leave it empty, may stay empty.
	 *
	 * For the tracks made before the two properties were (`WPCPM_Track_Store::say_optional()`), so the words are the ones
	 * those tracks use. Never a question marked required or filled in by the program. Nothing else changes, and asked
	 * again it answers the same. The headings are read as the form prints them (`proof_runs()`).
	 *
	 * @param array $definition Track definition.
	 * @return array
	 */
	public static function say_optional( array $definition ): array {
		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();
		$subgroup  = array();
		$under     = array();

		foreach ( $questions as $column => $spec ) {
			if ( ! is_array( $spec ) ) {
				continue;
			}

			$text = static function ( $property ) use ( $spec ) {
				return isset( $spec[ $property ] ) && is_string( $spec[ $property ] ) ? trim( $spec[ $property ] ) : '';
			};

			$group   = $text( 'group' );
			$heading = '';

			if ( '' !== $text( 'subgroup' ) && $text( 'subgroup' ) !== ( $subgroup[ $group ] ?? '' ) ) {
				$subgroup[ $group ] = $text( 'subgroup' );
				$heading            = $subgroup[ $group ];
			}

			if ( '' !== $text( 'lead' ) ) {
				$heading = $text( 'lead' );
			}

			if ( '' !== $heading ) {
				$under[ $group ] = 1 === preg_match( '/^optional\b/i', $heading );

				if ( 1 === preg_match( '/^complete one of the following\b/i', $heading ) ) {
					$spec['one_answer'] = true;
				}
			}

			$says = ! empty( $under[ $group ] )
				|| 1 === preg_match( '/^optional:|\(optional\)$/i', $text( 'label' ) )
				|| 1 === preg_match( '/^(?:\(optional\)|optional\s*(?:[.:;,-]|$))|(?:^|[.!?]\s+)leave (?:it )?empty if\b/i', $text( 'help' ) );

			if ( $says && empty( $spec['required'] ) && empty( $spec['read_only'] ) ) {
				$spec['optional'] = true;
			}

			$questions[ $column ] = $spec;
		}

		if ( array() !== $questions ) {
			$definition['questions'] = $questions;
		}

		return $definition;
	}

	/**
	 * Everything wrong with a definition, as a list a screen can print.
	 *
	 * @param array $definition Track definition, after `normalize()`.
	 * @param array $context    `tracks` (every other track, status => key), `labels` (every
	 *                          other track, status => name), `refused_statuses` (statuses that
	 *                          mean something else), `reserved_columns` (the columns the syncs
	 *                          own) and `locked` (the status and key the track may not change: a
	 *                          published track's, or the pair of the original track whose status
	 *                          it holds; or null).
	 * @return array[] Each with a `code`, a `where` (a column, or empty for the track) and a
	 *                 `message`. Empty when the definition may be stored.
	 */
	public static function validate( array $definition, array $context = array() ) {
		$context = array_merge(
			array(
				'tracks'           => array(),
				'labels'           => array(),
				'refused_statuses' => array(),
				'reserved_columns' => array(),
				'locked'           => null,
			),
			$context
		);

		$errors = array();

		foreach ( array_keys( $definition ) as $property ) {
			if ( ! in_array( $property, self::TRACK_PROPERTIES, true ) ) {
				$errors[] = self::error( 'unknown_property', '', sprintf( /* translators: %s: a property name. */ __( 'The track has a property this version does not know: %s.', 'wpcredits-program-manager' ), $property ) );
			}
		}

		if ( ! isset( $definition['schema_version'] ) || self::SCHEMA_VERSION !== $definition['schema_version'] ) {
			$errors[] = self::error( 'schema_version', '', __( 'The track was written in a version of this format the site does not read.', 'wpcredits-program-manager' ) );
		}

		$errors = array_merge( $errors, self::validate_status( $definition, $context ), self::validate_key( $definition, $context ) );

		if ( ! isset( $definition['label'] ) || ! is_string( $definition['label'] ) || '' === trim( $definition['label'] ) ) {
			$errors[] = self::error( 'label_empty', '', __( 'The track needs a name.', 'wpcredits-program-manager' ) );
		} elseif ( self::name_taken( $definition['label'], $context ) ) {
			$errors[] = self::error( 'label_taken', '', __( 'Another track already goes by this name, or has it as its status. The institution import finds a track by either, so two tracks cannot share one.', 'wpcredits-program-manager' ) );
		}

		// The twin of `WPCPM_Learn::COURSE_LINK`, byte for byte but for its capture group, the cap
		// on the slug's repeat included (the final review of T3c).
		if ( isset( $definition['course_url'] ) && '' !== $definition['course_url'] && ( ! is_string( $definition['course_url'] ) || 1 !== preg_match( '#^https://learn\.wordpress\.org/course/[a-z0-9-]{1,120}/?$#', $definition['course_url'] ) ) ) {
			$errors[] = self::error( 'course_url', '', __( 'The course link must be the address of a Learn WordPress course: https://learn.wordpress.org/course/ and its name.', 'wpcredits-program-manager' ) );
		}

		if ( isset( $definition['learn_course_id'] ) && ( ! is_int( $definition['learn_course_id'] ) || $definition['learn_course_id'] < 0 ) ) {
			$errors[] = self::error( 'course_id', '', __( 'The Learn course ID must be a whole number.', 'wpcredits-program-manager' ) );
		}

		if ( isset( $definition['hours_target'] ) && ( ! is_int( $definition['hours_target'] ) || $definition['hours_target'] < 0 ) ) {
			$errors[] = self::error( 'hours_target', '', __( 'The hours target must be a whole number of hours, or empty for none.', 'wpcredits-program-manager' ) );
		}

		if ( ! isset( $definition['hue'] ) || ! WPCPM_Track_Palette::is_hue( $definition['hue'] ) ) {
			$errors[] = self::error( 'hue', '', __( 'Its tag has one of these colors: blue, cyan, teal, green, red, pink or purple.', 'wpcredits-program-manager' ) );
		}

		if ( isset( $definition['sponsors'] ) ) {
			$errors = array_merge( $errors, self::validate_sponsors( $definition['sponsors'] ) );
		}

		if ( isset( $definition['certificate'] ) ) {
			$errors = array_merge( $errors, self::validate_certificate( $definition ) );
		}

		if ( ! isset( $definition['questions'] ) || ! is_array( $definition['questions'] ) ) {
			$errors[] = self::error( 'questions_shape', '', __( 'The track\'s questions could not be read.', 'wpcredits-program-manager' ) );

			return $errors;
		}

		$teams = 0;

		foreach ( $definition['questions'] as $column => $spec ) {
			$errors = array_merge( $errors, self::validate_question( $column, $spec, $context ) );

			if ( is_array( $spec ) && isset( $spec['type'] ) && 'team' === $spec['type'] ) {
				++$teams;
			}
		}

		if ( $teams > 1 ) {
			$errors[] = self::error( 'team_twice', '', __( 'A track asks for the contribution team once.', 'wpcredits-program-manager' ) );
		}

		return $errors;
	}

	/**
	 * The hours rule: Total hours holds the `Hours` question alone, and `Hours` sits there alone
	 * (TRACKS-3).
	 *
	 * The Student Report Card draws the group one way only, as the hours box, which holds the
	 * column named `Hours` and nothing else whatever group that column is in. So another question
	 * in the group would reach no student, the preview included, though publishing creates its
	 * column; and `Hours` in another group would be drawn twice, as the box and in its group.
	 *
	 * **Not one of `validate()`'s rules, on purpose.** `validate()` runs in every `compile()`, where
	 * a new refusal would silently leave out a track already published that breaks it.
	 * `WPCPM_Track_Store::check()` asks this one, the question editor offers Total hours to the
	 * Hours question alone, and so nothing can be saved or published that breaks it, while what is
	 * live keeps compiling.
	 *
	 * @param array $definition Track definition, after `normalize()`.
	 * @return array[] As `validate()` answers them, each `where` the question's column.
	 */
	public static function check_hours( array $definition ) {
		$errors    = array();
		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();

		foreach ( $questions as $column => $spec ) {
			if ( ! is_array( $spec ) || ! isset( $spec['group'] ) ) {
				continue;
			}

			$in_group = 'hours' === $spec['group'];
			$is_hours = self::HOURS_COLUMN === (string) $column;

			if ( $in_group && ! $is_hours ) {
				$errors[] = self::error( 'hours_only', (string) $column, __( 'Total hours holds the Hours question alone. The Student Report Card draws that group as the hours box, which shows nothing else, so this question would reach no student. Put it in Onboarding, Project or Wrap-up.', 'wpcredits-program-manager' ) );
			} elseif ( $is_hours && ! $in_group ) {
				$errors[] = self::error( 'hours_group', (string) $column, __( 'The Hours question belongs in Total hours. The Student Report Card draws it as the hours box whatever its group, so anywhere else it would be drawn twice.', 'wpcredits-program-manager' ) );
			}
		}

		return $errors;
	}

	/**
	 * The partners' narrative rule: text of at most `MAX_NARRATIVE` characters, counted as
	 * `normalize()` stores it, so a line break the browser posted as two characters counts once, as
	 * the box counted it.
	 *
	 * **Not one of `validate()`'s rules, on purpose,** as `check_hours()` is not: `validate()` runs in
	 * every `compile()`, where a refusal would leave a published track out of the live site, and the
	 * narrative is nothing the live site draws. `WPCPM_Track_Store::check()` asks this one, so
	 * nothing longer can be published or saved from a track's own screen.
	 *
	 * @param array $definition Track definition.
	 * @return array[] As `validate()` answers them: one `narrative_shape`, or none.
	 */
	public static function check_narrative( array $definition ) {
		if ( ! isset( $definition['partners_narrative'] ) ) {
			return array();
		}

		$narrative = $definition['partners_narrative'];

		if ( is_string( $narrative ) && self::length( self::narrative_text( $narrative ) ) <= self::MAX_NARRATIVE ) {
			return array();
		}

		return array(
			self::error(
				'narrative_shape',
				'',
				sprintf(
					/* translators: %d: the most characters a track's partners' narrative may hold. */
					_n( 'The partners\' narrative must be text of at most %d character.', 'The partners\' narrative must be text of at most %d characters.', self::MAX_NARRATIVE, 'wpcredits-program-manager' ),
					self::MAX_NARRATIVE
				)
			),
		);
	}

	/**
	 * The certificate's rule and who answers: a question the rule asks is one students answer among the others. Nobody
	 * would meet a rule that asks for one the program fills in, or for Hours, which are kept apart from the answers and
	 * which a rule asks for with its `hours`: named by the rule or, when it names none, marked required.
	 *
	 * **Not one of `validate()`'s rules, on purpose,** as `check_hours()` is not: a live track that holds such a rule already
	 * stays on the site. `WPCPM_Track_Store::check()` asks this one, and so does the store when it writes a rule.
	 *
	 * @param array $definition Track definition.
	 * @return array[] As `validate()` answers them, each `where` the question's column; none for a rule it cannot read.
	 */
	public static function check_certificate( array $definition ) {
		$errors    = array();
		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();

		foreach ( isset( $definition['certificate'] ) && is_array( $definition['certificate'] ) ? self::certificate_questions( $definition ) : array() as $column ) {
			if ( self::HOURS_COLUMN === $column ) {
				/* translators: %s: a column name, "Hours". */
				$errors[] = self::error( 'certificate_hours_question', $column, sprintf( __( 'The certificate has a box of its own for the hours, so it cannot ask for the question "%s" as well.', 'wpcredits-program-manager' ), $column ) );
			} elseif ( ! empty( $questions[ $column ]['read_only'] ) ) {
				/* translators: %s: a column name. */
				$errors[] = self::error( 'certificate_filled', $column, sprintf( __( 'The certificate asks for this question, so a student has to be able to answer it: %s.', 'wpcredits-program-manager' ), $column ) );
			}
		}

		return $errors;
	}

	/**
	 * A definition's partners' narrative, or '' for none.
	 *
	 * For the Track Builder's box, and for a sponsor report's draft, which hands over a track's
	 * published copy as the store answers it: null for a track never published.
	 *
	 * @param mixed $definition A track definition, or anything else, which holds none.
	 * @return string
	 */
	public static function narrative( $definition ) {
		return is_array( $definition ) && isset( $definition['partners_narrative'] ) && is_string( $definition['partners_narrative'] ) ? $definition['partners_narrative'] : '';
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`), which only words the
	 * refusals here. False when the reader is not loaded.
	 *
	 * @return bool
	 */
	private static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The status rules: one line, none of the four original tracks' unless under that track's key,
	 * not taken, not another track's name, not a status that means something else, and kept once
	 * the track is published.
	 *
	 * @param array $definition Track definition.
	 * @param array $context    See `validate()`.
	 * @return array[]
	 */
	private static function validate_status( array $definition, array $context ) {
		$status = isset( $definition['status'] ) && is_string( $definition['status'] ) ? $definition['status'] : '';

		if ( '' === $status ) {
			$sentence = self::site_mode()
				? __( 'The track needs its status.', 'wpcredits-program-manager' )
				: __( 'The track needs its Airtable status.', 'wpcredits-program-manager' );

			return array( self::error( 'status_empty', '', $sentence ) );
		}

		$errors = array();

		if ( self::length( $status ) > self::MAX_STATUS || 1 === preg_match( '/[\r\n]/', $status ) ) {
			$errors[] = self::error( 'status_shape', '', sprintf( /* translators: %d: a number of characters. */ __( 'The status must be one line of at most %d characters.', 'wpcredits-program-manager' ), self::MAX_STATUS ) );
		}

		// Refused by name, whatever the context holds (the design's decision 37). The store locks a
		// definition holding one of the four statuses to that status's pair, which takes the status
		// off the context's list, so on a site whose seeded posts are gone `status_taken` would say
		// nothing. The sentence names the key the original track keeps because two people read it:
		// somebody giving a new track the status, and a manager who typed another key on the
		// original track's own page, where "A published track keeps its key" is not said beside it
		// (`validate_key()`). Before `status_taken`, so a screen that shows the first refusal shows
		// this one.
		$pair = self::original_key( $definition );

		if ( '' !== $pair && ( ! isset( $definition['key'] ) || $pair !== $definition['key'] ) ) {
			$errors[] = self::error(
				'status_reserved',
				'',
				sprintf(
					/* translators: %s: the key the original track keeps, such as 150h. */
					__( 'This status belongs to one of the program\'s four original tracks, which keeps the key %s; a new track needs a status of its own.', 'wpcredits-program-manager' ),
					$pair
				)
			);
		}

		$folded = self::fold( $status );

		foreach ( array_keys( (array) $context['tracks'] ) as $other ) {
			if ( self::fold( $other ) === $folded ) {
				$errors[] = self::error( 'status_taken', '', __( 'Another track already has this status.', 'wpcredits-program-manager' ) );
				break;
			}
		}

		// The mirror of `label_taken` (the final review of T2a, its M1): the institution import
		// finds a track by its status or its name, so without this the refusal would depend on
		// which of the two tracks was published first.
		foreach ( array_values( (array) $context['labels'] ) as $other ) {
			if ( self::fold( (string) $other ) === $folded ) {
				$errors[] = self::error( 'status_named', '', __( 'This status is another track\'s name. The institution import finds a track by its status or its name, so one track\'s status cannot be another\'s name.', 'wpcredits-program-manager' ) );
				break;
			}
		}

		if ( self::is_refused_status( $status, (array) $context['refused_statuses'] ) ) {
			$errors[] = self::error( 'status_refused', '', __( 'This status already means something else to the program, such as a student who has finished or paused.', 'wpcredits-program-manager' ) );
		}

		if ( is_array( $context['locked'] ) && isset( $context['locked']['status'] ) && $status !== $context['locked']['status'] ) {
			$errors[] = self::error( 'status_locked', '', __( 'A published track keeps its status: every student on it is found by that exact value.', 'wpcredits-program-manager' ) );
		}

		return $errors;
	}

	/**
	 * The key rules: its shape, not a key the stylesheets already paint, not taken, and kept
	 * once the track is published.
	 *
	 * A reserved key passes for the track locked to it, which is how an original track's own
	 * definition keeps `design`: the store locks a definition holding one of the four original
	 * statuses to that status's key (`WPCPM_Tracks::RESERVED_PAIRS`), published or not.
	 *
	 * @param array $definition Track definition.
	 * @param array $context    See `validate()`.
	 * @return array[]
	 */
	private static function validate_key( array $definition, array $context ) {
		$key = isset( $definition['key'] ) && is_string( $definition['key'] ) ? $definition['key'] : '';

		if ( 1 !== preg_match( WPCPM_Track_Palette::KEY_PATTERN, $key ) ) {
			return array( self::error( 'key_shape', '', __( 'The key is 2 to 20 lowercase letters, digits or hyphens.', 'wpcredits-program-manager' ) ) );
		}

		$errors = array();
		$own    = is_array( $context['locked'] ) && isset( $context['locked']['key'] ) ? (string) $context['locked']['key'] : null;
		$pair   = self::original_key( $definition );

		if ( $key !== $own && in_array( $key, self::RESERVED_KEYS, true ) ) {
			$errors[] = self::error( 'key_reserved', '', __( 'This key belongs to one of the program\'s original tracks or to a tag the site already colors.', 'wpcredits-program-manager' ) );
		} elseif ( in_array( $key, array_map( 'strval', array_values( (array) $context['tracks'] ) ), true ) ) {
			$errors[] = self::error( 'key_taken', '', __( 'Another track already has this key.', 'wpcredits-program-manager' ) );
		}

		// Not said where the lock is the pair of the original track whose status the definition
		// holds: the store locks such a definition whether or not it was ever published, so "A
		// published track keeps its key" could be untrue of it, and another key there is what
		// `status_reserved` has already refused, with the sentence the design's decision 37 gives
		// it, which names the key the track keeps.
		if ( null !== $own && $key !== $own && ( '' === $pair || $own !== $pair ) ) {
			$errors[] = self::error( 'key_locked', '', __( 'A published track keeps its key.', 'wpcredits-program-manager' ) );
		}

		return $errors;
	}

	/**
	 * The partners: a list of sponsor keys, each of the store's shape, no repeats, at most
	 * MAX_SPONSORS. Whether a key names an Approved sponsor of the right tier is not this
	 * class's question: the Track Builder decides that at save and every reader at render, so a
	 * partner whose term lapsed keeps its place here and simply stops rendering.
	 *
	 * @param mixed $sponsors The property as stored.
	 * @return array[] Errors, `error()`-shaped.
	 */
	private static function validate_sponsors( $sponsors ) {
		if ( ! is_array( $sponsors ) ) {
			return array( self::error( 'sponsors_shape', '', __( 'The track\'s partners could not be read as a list.', 'wpcredits-program-manager' ) ) );
		}

		$errors = array();
		$seen   = array();

		foreach ( $sponsors as $key ) {
			if ( ! is_string( $key ) ) {
				return array( self::error( 'sponsors_shape', '', __( 'The track\'s partners could not be read as a list.', 'wpcredits-program-manager' ) ) );
			}

			if ( 1 !== preg_match( self::SPONSOR_KEY, $key ) ) {
				$errors[] = self::error( 'sponsors_key', '', sprintf( /* translators: %s: what was stored. */ __( 'A partner must be a sponsor of this site, not %s.', 'wpcredits-program-manager' ), $key ) );
				continue;
			}

			if ( isset( $seen[ $key ] ) ) {
				$errors[] = self::error( 'sponsors_repeat', '', __( 'A sponsor is named twice among the track\'s partners.', 'wpcredits-program-manager' ) );
			}

			$seen[ $key ] = true;
		}

		if ( count( $sponsors ) > self::MAX_SPONSORS ) {
			$errors[] = self::error( 'sponsors_count', '', sprintf( /* translators: %d: the most partners a track may name. */ __( 'A track names at most %d partners.', 'wpcredits-program-manager' ), self::MAX_SPONSORS ) );
		}

		return $errors;
	}

	/**
	 * The certificate rule: a list of `questions` and `hours`, each optional; every question one the
	 * track asks; the hours a whole number, and only on a track with an hours target.
	 *
	 * A track with no hours target, or a target of 0, counts no hours toward anything, so an hours
	 * condition on its certificate could never be read against what its students report (the design's
	 * 11.2).
	 *
	 * @param array $definition Track definition, holding a `certificate`.
	 * @return array[] Errors, `error()`-shaped.
	 */
	private static function validate_certificate( array $definition ) {
		$certificate = $definition['certificate'];
		$shape       = array( self::error( 'certificate_shape', '', __( 'The certificate rule could not be read.', 'wpcredits-program-manager' ) ) );

		if ( ! is_array( $certificate ) || array() !== array_diff( array_map( 'strval', array_keys( $certificate ) ), self::CERTIFICATE_PROPERTIES ) ) {
			return $shape;
		}

		$columns = array();

		if ( array_key_exists( 'questions', $certificate ) ) {
			if ( ! is_array( $certificate['questions'] ) || array_values( $certificate['questions'] ) !== $certificate['questions'] ) {
				return $shape;
			}

			foreach ( $certificate['questions'] as $column ) {
				if ( ! is_string( $column ) ) {
					return $shape;
				}

				$columns[] = $column;
			}
		}

		$errors    = array();
		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();

		foreach ( $columns as $column ) {
			if ( ! array_key_exists( $column, $questions ) ) {
				$errors[] = self::error(
					'certificate_question',
					$column,
					sprintf(
						/* translators: %s: a column name. */
						__( 'The certificate asks for a question this track does not have: %s.', 'wpcredits-program-manager' ),
						$column
					)
				);
			}
		}

		if ( array_key_exists( 'hours', $certificate ) ) {
			$target = isset( $definition['hours_target'] ) && is_int( $definition['hours_target'] ) ? $definition['hours_target'] : 0;

			if ( ! is_int( $certificate['hours'] ) || $certificate['hours'] < 0 ) {
				$errors[] = self::error( 'certificate_hours_number', '', __( 'The certificate\'s hours must be a whole number of hours, or empty for none.', 'wpcredits-program-manager' ) );
			} elseif ( $target <= 0 ) {
				$errors[] = self::error( 'certificate_hours', '', __( 'A track with no hours target has no hours condition for its certificate.', 'wpcredits-program-manager' ) );
			}
		}

		// A rule that asks for nothing is met by every enrollment, which would give every student the
		// code: an empty rule is the default only on a track that marks a question required. So a Save
		// that takes away the last required mark of a track relying on the default is refused too.
		// Hours of 0 are no hours at all: every enrollment has reached them.
		$no_hours = ! array_key_exists( 'hours', $certificate ) || 0 === $certificate['hours'];

		if ( $no_hours && array() === self::certificate_questions( $definition ) ) {
			$errors[] = self::error( 'certificate_empty', '', __( 'The certificate rule asks for nothing: give at least one question or the hours.', 'wpcredits-program-manager' ) );
		}

		return $errors;
	}

	/**
	 * The columns a track's certificate asks to be answered.
	 *
	 * The rule's own `questions` when it gives them; else every column whose question is marked
	 * `required`, in the order the track asks them, which is the design's default (11.2). A track
	 * with no rule answers that default too, for a reader that asks before a rule is written.
	 *
	 * @param array $definition Track definition.
	 * @return string[]
	 */
	public static function certificate_questions( array $definition ): array {
		$certificate = isset( $definition['certificate'] ) && is_array( $definition['certificate'] ) ? $definition['certificate'] : array();

		if ( isset( $certificate['questions'] ) && is_array( $certificate['questions'] ) && array() !== $certificate['questions'] ) {
			return array_values( array_map( 'strval', $certificate['questions'] ) );
		}

		$required  = array();
		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();

		foreach ( $questions as $column => $spec ) {
			if ( is_array( $spec ) && ! empty( $spec['required'] ) ) {
				$required[] = (string) $column;
			}
		}

		return $required;
	}

	/**
	 * The key of the original track whose status a definition holds.
	 *
	 * @param array $definition Track definition.
	 * @return string `150h`, `50h`, `dev` or `design` (`WPCPM_Tracks::RESERVED_PAIRS`), or an empty
	 *                string for a definition holding none of the four statuses.
	 */
	private static function original_key( array $definition ) {
		return isset( $definition['status'] ) && is_string( $definition['status'] ) ? WPCPM_Tracks::reserved_key( $definition['status'] ) : '';
	}

	/**
	 * The rules of one question.
	 *
	 * The column arrives as the array keyed it, before any cast: PHP turns a key written as a
	 * whole number, `-1` as well as `2024`, into an integer, and that change is what the numeric
	 * rule exists for. `007` stays a string and keeps its meaning, so it passes.
	 *
	 * @param int|string $column  Airtable column name, as the questions array keyed it.
	 * @param mixed      $spec    The question.
	 * @param array      $context See `validate()`.
	 * @return array[]
	 */
	private static function validate_question( $column, $spec, array $context ) {
		$errors  = array();
		$numeric = is_int( $column );
		$column  = (string) $column;

		if ( '' === trim( $column ) || self::length( $column ) > self::MAX_COLUMN ) {
			$errors[] = self::error( 'column_shape', $column, sprintf( /* translators: %d: a number of characters. */ __( 'The name a question is saved under must hold more than spaces, and at most %d characters.', 'wpcredits-program-manager' ), self::MAX_COLUMN ) );
		} elseif ( $numeric ) {
			$errors[] = self::error( 'column_numeric', $column, __( 'The name a question is saved under cannot be a number alone: the form finds the question by it, and a number changes meaning there.', 'wpcredits-program-manager' ) );
		}

		$folded_column = self::fold_column( $column );

		foreach ( (array) $context['reserved_columns'] as $reserved ) {
			if ( self::fold_column( (string) $reserved ) === $folded_column ) {
				$sentence = self::site_mode()
					? __( 'The program keeps data of its own under this name. A question saved under it would let a student change that data.', 'wpcredits-program-manager' )
					: __( 'This column belongs to the syncs. A question writing it would let a student change it.', 'wpcredits-program-manager' );

				$errors[] = self::error( 'column_reserved', $column, $sentence );
				break;
			}
		}

		if ( ! is_array( $spec ) ) {
			$errors[] = self::error( 'question_shape', $column, __( 'This question could not be read.', 'wpcredits-program-manager' ) );

			return $errors;
		}

		foreach ( array_keys( $spec ) as $property ) {
			if ( ! in_array( $property, self::QUESTION_PROPERTIES, true ) ) {
				$errors[] = self::error( 'unknown_property', $column, sprintf( /* translators: %s: a property name. */ __( 'The question has a property this version does not know: %s.', 'wpcredits-program-manager' ), $property ) );
			}
		}

		$type = isset( $spec['type'] ) ? $spec['type'] : '';

		if ( ! in_array( $type, self::TYPES, true ) ) {
			$errors[] = self::error( 'type_unknown', $column, __( 'The question needs one of the ten kinds of answer.', 'wpcredits-program-manager' ) );
		}

		if ( ! isset( $spec['label'] ) || ! is_string( $spec['label'] ) || '' === trim( $spec['label'] ) ) {
			$errors[] = self::error( 'label_empty', $column, __( 'The question needs the words a student reads.', 'wpcredits-program-manager' ) );
		}

		if ( ! isset( $spec['group'] ) || ! in_array( $spec['group'], self::GROUPS, true ) ) {
			$errors[] = self::error( 'group_unknown', $column, __( 'The question needs a group: Total hours, Onboarding, Project or Wrap-up.', 'wpcredits-program-manager' ) );
		}

		foreach ( self::TEXTS as $property ) {
			if ( isset( $spec[ $property ] ) && ! is_string( $spec[ $property ] ) ) {
				$errors[] = self::error( 'text_shape', $column, sprintf( /* translators: %s: a property name. */ __( '%s must be text.', 'wpcredits-program-manager' ), $property ) );
			}
		}

		foreach ( self::FLAGS as $flag ) {
			if ( array_key_exists( $flag, $spec ) && true !== $spec[ $flag ] ) {
				$errors[] = self::error( 'flag_shape', $column, sprintf( /* translators: %s: a property name. */ __( '%s is either on or absent.', 'wpcredits-program-manager' ), $flag ) );
			}
		}

		if ( isset( $spec['row'] ) && ( ! is_string( $spec['row'] ) || 1 !== preg_match( '/^[a-z0-9-]+$/', $spec['row'] ) ) ) {
			$errors[] = self::error( 'row_shape', $column, __( 'A row is named with lowercase letters, digits or hyphens.', 'wpcredits-program-manager' ) );
		}

		if ( ! empty( $spec['stack'] ) && empty( $spec['row'] ) ) {
			$errors[] = self::error( 'stack_without_row', $column, __( 'Only a question in a row can share a column of it.', 'wpcredits-program-manager' ) );
		}

		if ( ! empty( $spec['optional'] ) && ! empty( $spec['required'] ) ) {
			$errors[] = self::error( 'optional_required', $column, __( 'A question is marked required or may be left empty, not both.', 'wpcredits-program-manager' ) );
		}

		if ( ! empty( $spec['one_answer'] ) && empty( $spec['lead'] ) && empty( $spec['subgroup'] ) ) {
			$errors[] = self::error( 'one_answer_heading', $column, __( 'Only a question with a heading or a subheading before it can say that one answer is enough.', 'wpcredits-program-manager' ) );
		}

		$errors = array_merge( $errors, self::validate_control( $column, $type, $spec ) );

		if ( isset( $spec['airtable_type'] ) ) {
			if ( ! in_array( $spec['airtable_type'], self::WRITABLE_TYPES, true ) ) {
				$sentence = self::site_mode()
					? __( 'A form cannot save an answer in this kind of column.', 'wpcredits-program-manager' )
					: __( 'A form cannot write this kind of Airtable column.', 'wpcredits-program-manager' );
				$errors[] = self::error( 'airtable_type', $column, $sentence );
			} elseif ( ( 'multipleRecordLinks' === $spec['airtable_type'] ) !== ( 'team' === $type ) ) {
				$errors[] = self::error( 'airtable_link', $column, __( 'The contribution team question writes a linked-record column, and no other question does.', 'wpcredits-program-manager' ) );
			}
		}

		if ( isset( $spec['learn_lesson_id'] ) && ( ! is_int( $spec['learn_lesson_id'] ) || $spec['learn_lesson_id'] < 0 ) ) {
			$errors[] = self::error( 'lesson_shape', $column, __( 'The Learn lesson ID must be a whole number.', 'wpcredits-program-manager' ) );
		}

		return $errors;
	}

	/**
	 * The rules that belong to one control: numbers have bounds, selects have choices, and a
	 * property that means something to one control appears on that control only.
	 *
	 * @param string $column Airtable column name.
	 * @param mixed  $type   The question's control.
	 * @param array  $spec   The question.
	 * @return array[]
	 */
	private static function validate_control( $column, $type, array $spec ) {
		$errors = array();

		if ( 'number' === $type ) {
			// `is_finite()` as well: `is_numeric()` accepts INF, which no JSON can hold, so a track
			// bounded by it could never be stored.
			$bounded = isset( $spec['min'], $spec['max'], $spec['step'] ) && is_numeric( $spec['min'] ) && is_numeric( $spec['max'] ) && is_numeric( $spec['step'] )
				&& is_finite( (float) $spec['min'] ) && is_finite( (float) $spec['max'] ) && is_finite( (float) $spec['step'] );

			if ( ! $bounded || (float) $spec['min'] > (float) $spec['max'] || (float) $spec['step'] <= 0 ) {
				$errors[] = self::error( 'number_bounds', $column, __( 'A number needs a lowest value, a highest value at least as high, and a step above zero.', 'wpcredits-program-manager' ) );
			}
		} elseif ( isset( $spec['min'] ) || isset( $spec['max'] ) || isset( $spec['step'] ) ) {
			$errors[] = self::error( 'number_only', $column, __( 'Only a number has a lowest value, a highest value and a step.', 'wpcredits-program-manager' ) );
		}

		if ( 'select' === $type ) {
			if ( ! self::is_choice_list( isset( $spec['options'] ) ? $spec['options'] : null ) ) {
				$errors[] = self::error( 'options_shape', $column, __( 'A select needs its choices, each written once and none of them empty.', 'wpcredits-program-manager' ) );
			}
		} elseif ( isset( $spec['options'] ) ) {
			$errors[] = self::error( 'options_only', $column, __( 'Only a select has choices.', 'wpcredits-program-manager' ) );
		}

		// Text only, settled 12 September 2026 (open item 7). A textarea already draws
		// `maxlength="5000"` and saves capped at the same figure, so honoring a spec value would
		// lower a limit rather than add one, and a browser `maxlength` on a prose box stops
		// typing with no message on the questions students write most in.
		if ( isset( $spec['maxlength'] ) && ( 'text' !== $type || ! is_int( $spec['maxlength'] ) || $spec['maxlength'] < 1 ) ) {
			$errors[] = self::error( 'maxlength_shape', $column, __( 'A length limit is a whole number above zero, on a single-line text box.', 'wpcredits-program-manager' ) );
		}

		if ( ! empty( $spec['mono'] ) && 'textarea' !== $type ) {
			$errors[] = self::error( 'mono_only', $column, __( 'Only a text area can be set in monospace.', 'wpcredits-program-manager' ) );
		}

		if ( 'team' === $type && self::TEAM_COLUMN !== $column ) {
			$errors[] = self::error( 'team_column', $column, sprintf( /* translators: %s: the contribution team column's name. */ __( 'The contribution team question is saved under %s and no other name.', 'wpcredits-program-manager' ), self::TEAM_COLUMN ) );
		}

		// One of `validate()`'s rules, unlike the hours rule (`check_hours()`): no published track
		// held the flag before it existed, so refusing it here leaves no track out of a compile.
		if ( ! empty( $spec['read_only'] ) && ( ! in_array( $type, self::READ_ONLY_TYPES, true ) || self::HOURS_COLUMN === $column ) ) {
			$errors[] = self::error( 'read_only_control', $column, __( 'A screenshot, the contribution team and the Hours box cannot be filled in by the program: each has a box of its own on the Student Report Card.', 'wpcredits-program-manager' ) );
		}

		return $errors;
	}

	/**
	 * Whether a select's choices are a list of words, each written once.
	 *
	 * @param mixed $options The choices.
	 * @return bool
	 */
	private static function is_choice_list( $options ) {
		if ( ! is_array( $options ) || array() === $options || array_values( $options ) !== $options ) {
			return false;
		}

		foreach ( $options as $option ) {
			if ( ! is_string( $option ) || '' === trim( $option ) ) {
				return false;
			}
		}

		return count( array_unique( $options ) ) === count( $options );
	}

	/**
	 * The stored form of a definition.
	 *
	 * Unicode and slashes unescaped, so the typographic apostrophe of `Site’s` is stored as the
	 * character it is and a course address reads as one. The caller slashes the result before
	 * `update_post_meta()`, which unslashes what it is given.
	 *
	 * @param array $definition Track definition.
	 * @return string JSON.
	 */
	public static function encode( array $definition ) {
		return (string) wp_json_encode( $definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * A stored definition, read back.
	 *
	 * @param mixed $json What was stored.
	 * @return array|null The definition, or null for anything that is not one.
	 */
	public static function decode( $json ) {
		if ( ! is_string( $json ) || '' === $json ) {
			return null;
		}

		$definition = json_decode( $json, true );

		return is_array( $definition ) ? $definition : null;
	}

	/**
	 * The form the live site draws: the questions, with the properties it never sees removed.
	 *
	 * @param array $definition Track definition.
	 * @return array Column => the spec `WPCPM_Student_Report_Form::fields()` returns for it.
	 */
	public static function compile_fields( array $definition ) {
		$questions = isset( $definition['questions'] ) && is_array( $definition['questions'] ) ? $definition['questions'] : array();
		$fields    = array();

		foreach ( $questions as $column => $spec ) {
			if ( ! is_array( $spec ) ) {
				continue;
			}

			foreach ( self::AUTHORING as $property ) {
				unset( $spec[ $property ] );
			}

			$fields[ $column ] = $spec;
		}

		return $fields;
	}

	/**
	 * The track's row in the compiled index the program map reads.
	 *
	 * No `source`: every track runs from its definition, so a row has nothing to say about where
	 * it runs from. The rows a site compiled before still carry one, which `WPCPM_Tracks::live()`
	 * does not read. No partners' narrative either: the index is autoloaded, read on every request,
	 * and the one reader of the text outside the Track Builder, a sponsor report's draft, reads it
	 * from the track's published copy.
	 *
	 * @param array $definition Track definition.
	 * @param int   $post_id    The definition's post.
	 * @param bool  $automation Whether the reports automation item is ticked, by a person or by the
	 *                          site when it published one of the four original tracks.
	 * @return array
	 */
	public static function row( array $definition, $post_id, $automation = false ) {
		return array(
			'key'        => isset( $definition['key'] ) ? (string) $definition['key'] : '',
			'label'      => isset( $definition['label'] ) ? (string) $definition['label'] : '',
			'course_url' => isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '',
			'course_id'  => isset( $definition['learn_course_id'] ) ? (int) $definition['learn_course_id'] : 0,
			'hours'      => isset( $definition['hours_target'] ) ? (int) $definition['hours_target'] : null,
			'hue'        => isset( $definition['hue'] ) ? (string) $definition['hue'] : '',
			'sponsors'   => isset( $definition['sponsors'] ) && is_array( $definition['sponsors'] ) ? array_values( array_map( 'strval', $definition['sponsors'] ) ) : array(),
			'automation' => (bool) $automation,
			'post'       => (int) $post_id,
		);
	}

	/**
	 * Whether a track's name is another track's name or status, compared as statuses are.
	 *
	 * The institution import matches a spreadsheet's program cell against a track's status and
	 * its name alike, and the Administrator Dashboard's Programs running card draws its tiles by
	 * name, so a name two tracks share would put students on the wrong one. A track's own status
	 * is not in the context, so a name equal to it, the Developer Track's way, passes.
	 *
	 * @param string $label   The track's name.
	 * @param array  $context See `validate()`.
	 * @return bool
	 */
	private static function name_taken( $label, array $context ) {
		$folded = self::fold( $label );

		foreach ( array_merge( array_keys( (array) $context['tracks'] ), array_values( (array) $context['labels'] ) ) as $other ) {
			if ( self::fold( (string) $other ) === $folded ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a status is among the statuses that mean something else to the program, as the
	 * `status_refused` rule compares them: folded, so case and spacing do not tell them apart.
	 *
	 * The rule's own comparison, which the Settings save asks of "Past students" as well, so a past
	 * status that would leave a live track out of the next compile is caught by the very test the
	 * compile applies (`WPCPM_Settings::tracks_ended_by()`).
	 *
	 * @param string   $status  Status.
	 * @param string[] $refused The statuses refused to a track: the past statuses and the states.
	 * @return bool
	 */
	public static function is_refused_status( $status, array $refused ) {
		$folded = self::fold( $status );

		foreach ( $refused as $other ) {
			if ( self::fold( (string) $other ) === $folded ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A status as the comparisons see it: trimmed, one space for any run of them, the
	 * typographic apostrophe read as the plain one, and lower case in any alphabet.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function fold( $status ) {
		$status = str_replace( array( "\u{2019}", "\u{2018}" ), "'", (string) $status );

		return self::lower( trim( (string) preg_replace( '/\s+/', ' ', $status ) ) );
	}

	/**
	 * A column name as the reserved-column rule compares it: trimmed and in lower case.
	 *
	 * For that rule only. A question keeps its column verbatim, but a name one space or one
	 * capital away from `Status` is refused all the same: nothing is lost by it, and whether
	 * Airtable would match such a name to the sync's column on a write is not a thing to find out
	 * on the live base.
	 *
	 * @param string $column Column name.
	 * @return string
	 */
	private static function fold_column( $column ) {
		return self::lower( trim( (string) $column ) );
	}

	/**
	 * Lower case in any alphabet where PHP can, ASCII where it cannot.
	 *
	 * WordPress provides `mb_strlen()` where PHP lacks it, but not `mb_strtolower()`, so the plain
	 * lower-casing stays as the fallback rather than a fatal error on a host without the extension.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}

	/**
	 * A partners' narrative as it is stored: each line break one `\n`, the whole trimmed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function narrative_text( $text ) {
		return trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
	}

	/**
	 * A length in characters, as the rules and their messages count it.
	 *
	 * `strlen()` counts bytes, and would refuse a status of sixty accented letters as longer than
	 * a hundred.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * One entry of `validate()`'s list.
	 *
	 * @param string $code    What was wrong, for code to act on.
	 * @param string $where   The column, or empty for the track.
	 * @param string $message What was wrong, for a person.
	 * @return array
	 */
	private static function error( $code, $where, $message ) {
		return array(
			'code'    => $code,
			'where'   => (string) $where,
			'message' => $message,
		);
	}
}
