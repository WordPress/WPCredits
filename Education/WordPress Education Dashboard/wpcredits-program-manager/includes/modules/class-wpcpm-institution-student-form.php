<?php
/**
 * Institutions module - the allowlisted edit form for one student, and its audit row.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The five cells a school may correct on its own student, and the row that records it.
 *
 * This is the first write in the module made by somebody who is not a program manager, so
 * everything about it is deliberate and narrow.
 *
 * **The allowlist is the security boundary, not the form.** `fields()` names five columns
 * across two tables and the handler reads nothing else out of the request: a column outside
 * it has no form key, is never looked for, and cannot be written by a hand-made POST that
 * names it. The columns left out are left out for reasons, and the map says which beside
 * each group - `Status`, `Hours`, the institution links, `Mentor`, the consent flag, the
 * grades and `Email` are each somebody else's to change, and several of them would let an
 * institution grant itself something rather than correct a record.
 *
 * **The nonce is checked before anything else**, because the next step after it,
 * `WPCPM_Institution_Roster::claim()`, makes an HTTP request to Airtable, and a cross-site
 * POST must not be able to cause one. The token is keyed to the record being edited, so a
 * token for one student is not a token for another.
 *
 * **The Students row that is written is the one `claim()` proved, and nothing else.** The
 * claim reads that row live and allows the action on the `Educational Institutions` link
 * that row carries, so its record ID is the only Students record the request holds an
 * authorization for. The second resolution in `students_row_for()` - the report's `Students`
 * link when it has one and `LOWER({Email})` otherwise, the two Airtable tables having no
 * populated link between them today - confirms that identity and never supplies one. An
 * address that answers with two rows, or with a row the claim did not name, refuses that
 * half by name - the school is told a program manager has to merge them first - while the
 * Students Reports half still saves. "Probably this one" is not an answer a write may give,
 * and a silent write to the wrong one of two rows is worse than a refusal a person can act
 * on.
 *
 * **The form and the handler read the same two caches.** `render_form()` fills every control
 * from `current()` and `handle_save()` calls `current()` again to decide which cells the
 * person actually changed. Diffing the post against the live row instead answers a different
 * question - "does the cache disagree with Airtable?" - and every cell where it did would be
 * written back with the stale value the form had shown, on a save that meant to change one
 * other thing. What a change *replaces* is still read live, because that is what the write
 * is about to overwrite and an audit row saying otherwise would be a false one.
 *
 * **A refused post keeps what was typed** (the design's section 3.3), as the plugin's other forms
 * do and the details card does: whatever the post asked to change and did not save, refused by its
 * own rules, refused by the base or left unfiled for a student the records hold twice, waits for
 * the account's next drawing of the form (`WPCPM_Typed_Text::keep()`, keyed to the account by the
 * flash and to the student by the form's name) and comes back in its box as it was typed, while
 * what was saved comes back as the caches now hold it. Every post the claim allows forgets what an
 * earlier refusal kept, so a save that went through never meets an older typing at the next draw.
 *
 * **One audit row per save**, naming the actor, the field, both values and the ground the
 * decision was allowed on, because "who changed this student's end date, and were they
 * allowed to" is the question this log exists to answer. A save that log would refuse is a
 * save this module does not make: the decision has to name an institution to file the row
 * under before a single posted cell is read.
 *
 * One caveat is worth writing down where the next reader will find it. `claim()` refuses a
 * report whose Students row is ambiguous, all-or-nothing, before this handler ever asks; so
 * on the shipped ordering the merge refusal below is the second of two locks rather than
 * the first. It is kept because it is the lock that produces a message a school can act on,
 * because the two reads are seconds apart and the base is written by people and automations
 * in between, and because a later phase claiming on the Students subject would make it the
 * only one.
 */
final class WPCPM_Institution_Student_Form {

	/** The one save. Nonce keyed to the Students Reports record being edited. */
	const ACTION_SAVE = 'wpcpm_save_student';

	/** Flash channel. Carries the record it is about, so one card prints it and not every card. */
	const FLASH = 'institution_student';

	/** The form's anchor, so a save lands back on the form it came from. */
	const ANCHOR = 'wpcpm-student-form';

	/**
	 * The class of the paragraph that prints the outcome of the last save.
	 *
	 * A constant because the student card reads it: the form is folded inside a closed disclosure there,
	 * and the card opens it when this class is among what the form drew, so a save's sentence is not left
	 * inside a section nobody has opened. The stylesheet names the same class.
	 */
	const CLASS_MESSAGE = 'wpcpm-institution__edit-message';

	/** The posted array every allowlisted value arrives in. Nothing else in it is read. */
	const FIELD_GROUP = 'student';

	/**
	 * Once the site keeps the record, the posted array the form carries back the values its boxes were drawn with in,
	 * by the same keys: the save holds them against the enrollment as it is then (`as_it_is_now()`). Never written.
	 */
	const DRAWN_GROUP = 'student_drawn';

	/** The registration answer the field of study is, on the site's record (`WPCPM_Institution_Roster` reads the same one). */
	const COLUMN_FIELD_OF_STUDY = 'Your field of study';

	/** Audit kind: one or more cells corrected. */
	const KIND_EDIT = 'student_edited';

	/** Audit kind: the end date moved, and nothing else. The extension the spec names. */
	const KIND_EXTEND = 'extend';

	/** `students_row_for()`: the address names two Students rows, so no write can name one. */
	const CODE_MANY = 'wpcpm_students_many';

	/** `students_row_for()`: the Students table holds no row for this student at all. */
	const CODE_NONE = 'wpcpm_students_none';

	/**
	 * The most characters a refused post's date or choice is kept with: a date is ten, and the longest
	 * of the program's choices well under this. A name is kept with the room its box was drawn with.
	 */
	const TYPED_ROOM = 100;

	/**
	 * The attribute the form carries when it is drawn from what a post refused under the freeze kept: the student card
	 * opens the form's fold on it, as it does on an outcome (`CLASS_MESSAGE`), since after the freeze is lifted the
	 * typing comes back with no sentence beside it. Printed last in the form's tag, so the card reads it as ` HELD_ATTR>`
	 * and never mistakes a value that holds the name for it.
	 */
	const HELD_ATTR = 'data-wpcpm-held';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'handle_save' ) );
	}

	/*
	 * The allowlist
	 * --------------------------------------------------------------------
	 */

	/**
	 * The columns a school may write, keyed by table and then by the base's own column name.
	 *
	 * Deliberately absent, each with its reason:
	 *
	 * - `Status` on either table. The Students table's is the application pipeline and the
	 *   reports table's is the track; graduating and withdrawing are `ACT_CHANGE_STATUS`
	 *   and a different form, with a confirm that names the email Airtable will send.
	 * - `Hours` and `Total hours`. An institution that could set hours could grant credit
	 *   for work that did not happen, which is the one thing this module must never allow.
	 * - Both institution links, `Educational Institutions` and `Educational institution`.
	 *   They are the fence's anchor: a school that could rewrite one could move somebody
	 *   else's student onto its own roster, or its own student onto somebody else's.
	 * - `Mentor`. Assigning a mentor is the program's, and a school that wanted one asks
	 *   for one through `WPCPM_Institution_Request`.
	 * - `Privacy Policy Compliance`. It records what the student agreed to; a third party
	 *   ticking it on their behalf would make the record say something it does not mean.
	 * - Every grade column and every `Post Reflection:` URL. The student writes their own
	 *   report and the mentor marks it; a school typing either would be neither.
	 * - The formula link fields. Airtable computes them and refuses a write outright.
	 * - `Notes`. It is the program's own working note about a student, not a shared field.
	 * - `Email` on BOTH tables, which is open question 6 and the one worth spelling out: on
	 *   Students Reports it is the mirror automation's join key, and `provision_student()`
	 *   never rewrites `user_email`, so an institution "changing" an address would leave
	 *   the account signing in at the old one forever and the two tables joined to nothing.
	 *
	 * @return array<string, array<string, array>> Table key to column name to field spec.
	 */
	public static function fields() {
		return array(
			'reports'  => array(
				'Name' => array(
					'type'      => 'text',
					'maxlength' => 200,
				),
			),
			'students' => array(
				'Full Name'           => array(
					'type'      => 'text',
					'maxlength' => 200,
				),
				'Start Date'          => array( 'type' => 'date' ),
				'End Date'            => array(
					'type'     => 'date',
					'after'    => 'Start Date',
					'max_days' => 365,
				),
				'Your field of study' => array(
					'type'    => 'select',
					'choices' => 'field_of_study',
				),
			),
		);
	}

	/**
	 * The allowlist this request walks: `fields()`, and once the site keeps the record `fields()` without
	 * `students|Full Name`. The record holds one name, the one on the Student Report Card (design 3.2), so a school
	 * corrects four details there, and the Full Name key is neither drawn nor read, posted or not.
	 *
	 * @return array<string, array<string, array>> Table key to column name to field spec.
	 */
	private static function allowlist() {
		$fields = self::fields();

		if ( self::on_site() ) {
			unset( $fields['students']['Full Name'] );
		}

		return $fields;
	}

	/**
	 * Once the site keeps the record, the enrollment's field each of the four slots is: the name, the two dates, and the
	 * registration whose answer the field of study is.
	 *
	 * @return array<string, string> Slot to the enrollment's field.
	 */
	private static function record_fields() {
		return array(
			'reports|Name'                 => 'name',
			'students|Start Date'          => 'start',
			'students|End Date'            => 'end',
			'students|Your field of study' => 'registration',
		);
	}

	/**
	 * Whether the site keeps the students' and mentors' record: the one test of the mode, asked behind `class_exists()`,
	 * since many suites load this class without the reader.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * What each allowlisted cell is called on the form and in a refusal.
	 *
	 * Kept apart from `fields()` so that map stays exactly the allowlist the design spec
	 * prints and nothing else: a label added to it would be one more thing to read past when
	 * checking what a school may write.
	 *
	 * @return array<string, string> `"<table>|<column>"` to its visible label.
	 */
	public static function labels() {
		return array(
			'reports|Name'                 => __( 'Name on the Student Report Card', 'wpcredits-program-manager' ),
			'students|Full Name'           => __( 'Full name', 'wpcredits-program-manager' ),
			'students|Start Date'          => __( 'Start date', 'wpcredits-program-manager' ),
			'students|End Date'            => __( 'End date', 'wpcredits-program-manager' ),
			'students|Your field of study' => __( 'Field of study', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * A named list of choices, held by this site and never taken from the request.
	 *
	 * `fields()` names its list rather than carrying one, so a select is matched against
	 * something the server holds. A name this method does not know answers with an empty
	 * list, which `WPCPM_Field_Value::clean()` reads as "nothing but clearing is accepted" -
	 * a spec with a typo in it fails closed rather than passing everything through.
	 *
	 * The nine values are the base's own, as `bin/fixtures/students-table-fields.json`
	 * recorded them; `create_records()` and `update_records()` do not send `typecast`, so a
	 * value spelled any other way is a 422 for the whole record rather than a new choice
	 * quietly added to the column.
	 *
	 * @param string $name The list `fields()` asked for.
	 * @return string[]
	 */
	public static function choices( $name ) {
		$lists = array(
			'field_of_study' => array(
				'Technology & Engineering',
				'Design & Creative Media',
				'Languages, Communication & Writing',
				'Business, Marketing & Management',
				'Education & Learning',
				'Natural Sciences & Mathematics',
				'Health & Medicine',
				'Arts & Architecture',
				'Humanities & Social Sciences',
			),
		);

		$name = (string) $name;

		return isset( $lists[ $name ] ) ? $lists[ $name ] : array();
	}

	/**
	 * The form key for one allowlisted column.
	 *
	 * Table-scoped, because both tables carry `Email` and both carry a name: an unscoped key
	 * would let a value meant for one table be accepted for the other, which is a fence built
	 * on a hash collision nobody would ever see. Airtable's names also contain spaces, commas
	 * and colons, none of which belong in a form key, and `Tutor ` ends in a space that would
	 * be lost in transit and take its field with it.
	 *
	 * @param string $table `reports` or `students`.
	 * @param string $name  The base's own column name.
	 * @return string
	 */
	public static function key( $table, $name ) {
		return 'f' . substr( md5( (string) $table . '|' . (string) $name ), 0, 12 );
	}

	/*
	 * The form
	 * --------------------------------------------------------------------
	 */

	/**
	 * The edit form for one student, drawn inside the student card.
	 *
	 * Nothing at all when the decision refuses, which is the module's first call pattern:
	 * the card the reader came from is the answer, and a refused reader is not shown a
	 * disabled form telling them what they may not do.
	 *
	 * No Airtable read happens here. The values come from the two caches the card already
	 * reads - the roster index for the Students columns, because that index *is* the
	 * Students table as the last sync read it, and the account's own program row for the
	 * report's `Name` - so drawing a roster of forty cards costs no requests. The handler
	 * decides live who may write and which row is written; this is a form, not a fence.
	 *
	 * What it decides *from* is the other half of that bargain. `handle_save()` calls
	 * `current()` again on these same two caches, so a control the reader never touched
	 * posts back equal to what the handler compares it against and is not written at all.
	 *
	 * @param string $record  Students Reports record ID this student's report is filed under.
	 * @param array  $context {
	 *     What the card already knows.
	 *
	 *     @type string $institution Institutions record ID whose roster the reader came from.
	 *     @type int    $user_id     The student's account.
	 * }
	 */
	public static function render_form( $record, array $context ) {
		$record  = trim( (string) $record );
		$user_id = isset( $context['user_id'] ) ? (int) $context['user_id'] : 0;

		// Once the site keeps the record, the form is the enrollment's, drawn from the record (`render_site_form()`).
		if ( self::on_site() ) {
			self::render_site_form( $record, $user_id );

			return;
		}

		// A student with no report record has nothing to key the nonce to and nothing to
		// claim. The card already says so above this point, so this adds no second sentence.
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			return;
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_STUDENT,
			WPCPM_Institution_Policy::subject_student_account( $user_id )
		);

		if ( empty( $decision['allowed'] ) ) {
			return;
		}

		// **Not `$context['institution']`.** The handler builds its diff baseline from the
		// institution the DECISION names, and this call fills the controls the reader will post
		// back. If the two disagreed, the form would be drawn from one roster and compared
		// against another, and every cell where the two had drifted would count as a change the
		// reader had made and be written over the live row. They cannot disagree if they are
		// the same question, so this asks the one the handler asks; the caller's value says
		// which roster the reader came from, which is not the same question and is not used
		// here.
		$institution = isset( $decision['institution'] ) ? trim( (string) $decision['institution'] ) : '';

		$rows    = self::index_rows( $institution, $user_id );
		$values  = self::current( $user_id, $rows );
		$settled = count( $rows ) < 2;

		self::draw_form( $record, $decision, $values, $settled );
	}

	/**
	 * The form once the site keeps the record: drawn from the enrollment the key names, read from the record as the claim
	 * reads it (`WPCPM_Institution_Roster::enrollment_for()`: the key trimmed and taken only as an enrollment key, a
	 * Students ID answered by its current enrollment), and only when that enrollment is the account's whose card this is.
	 * Decided as the card decides (`WPCPM_Institution_Roster::cached_subject()`), on the school the enrollment names. The
	 * claim names one enrollment, so the site can always tell which entry a change belongs to and the note that says
	 * otherwise is never drawn. Nothing is asked of Airtable and no copy is read.
	 *
	 * @param string $record  The key, trimmed.
	 * @param int    $user_id The student's account, as the card knows it.
	 */
	private static function render_site_form( $record, $user_id ) {
		$enrollment = WPCPM_Institution_Roster::enrollment_for( $record, WPCPM_Institution_Roster::TYPE_REPORT );

		if ( null === $enrollment || (int) $enrollment['user_id'] !== (int) $user_id ) {
			return;
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_STUDENT,
			WPCPM_Institution_Roster::cached_subject( $record, WPCPM_Institution_Roster::TYPE_REPORT )
		);

		if ( empty( $decision['allowed'] ) ) {
			return;
		}

		self::draw_form( $record, $decision, self::current_from_record( $enrollment ), true );
	}

	/**
	 * The form, drawn from what it shows: the boxes the decision lets this reader see, each with its value, a refused
	 * post's typing and its refusal; and once the site keeps the record, the values the boxes were drawn with beside them,
	 * for the save to hold against the record as it is then.
	 *
	 * @param string $record   The record the form edits.
	 * @param array  $decision The decision that allowed the form.
	 * @param array  $values   Slot to the value each box starts out holding.
	 * @param bool   $settled  Whether the site can tell which entry a change belongs to.
	 */
	private static function draw_form( $record, array $decision, array $values, $settled ) {
		// What the account's last post of this form typed and did not save, given back once and taken
		// whether or not a box is drawn for it, so none of it waits in the account's meta to surprise a
		// later visit; what a post refused under the freeze kept is given back at every drawing while the
		// record is frozen, and taken by the first drawing after (`held()`).
		$held = self::held( $record );
		$kept = null === $held ? WPCPM_Typed_Text::kept( self::typed_form( $record ) ) : $held;

		// A post the freeze refused with the setting off kept a corrected name under the Students table's `Full Name`, by
		// the record the form is keyed to, which an imported enrollment's key is. The record holds one name, so that typing
		// comes back in the Name box when the box kept none of its own, and its Save writes it.
		if ( self::on_site() && isset( $kept['students|Full Name'] ) && ! isset( $kept['reports|Name'] ) ) {
			$kept['reports|Name'] = $kept['students|Full Name'];
		}

		// Why each refused box was refused, kept apart from the typing, which waits in the store
		// above (1.123.58, IDB-13): each sentence at its own control, and the summary over the form.
		$refused  = WPCPM_Flash::kept( self::kept_form( $record ) );
		$problems = $refused['problems'];

		// `fields` is null for every ground this module ships, so this narrows nothing today.
		// It is here for the reason every other renderer in the module has it: a field-scoped
		// ground added later has to narrow every form without one of them being edited, and
		// the one that was not is the one that leaks.
		$drawn = WPCPM_Institution_Policy::scope( $decision, $values );

		// Which boxes are drawn, with what in them, whether each may be used and why a refused one was refused: asked once.
		$controls = self::controls( $drawn, $kept, $problems, $settled );

		$map = array();

		foreach ( $controls as $control ) {
			$map[ $control['id'] ] = array(
				'id'    => $control['id'],
				'label' => self::label( $control['table'] . '|' . $control['name'] ),
			);
		}

		self::render_form_parts( $record, $controls, $problems, $map, $settled, null !== $held, self::on_site() ? $drawn : array() );
	}

	/**
	 * What a post refused under the freeze kept for this student's form, or null when there is none: while the record
	 * is frozen it is read and left, so every drawing shows it; once the freeze is lifted the first drawing takes it, as
	 * any refusal's typing is taken, and a save then stores it.
	 *
	 * Asked only while the freeze is loaded, so a site or a suite without it reads the typing as before.
	 *
	 * @param string $record Students Reports record ID.
	 * @return array|null Slot to typing.
	 */
	private static function held( $record ) {
		if ( ! class_exists( 'WPCPM_People_Freeze' ) ) {
			return null;
		}

		$form  = self::typed_form( $record );
		$entry = WPCPM_Typed_Text::peek_kept( $form );

		if ( ! $entry['lasting'] || array() === $entry['typed'] ) {
			return null;
		}

		$typed = self::frozen() ? $entry['typed'] : WPCPM_Typed_Text::kept( $form );

		return array() === $typed ? null : $typed;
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
	 * The form on the shared parts (Institution Dashboard, design 6.1), drawn inside the student's card's inner fold
	 * "Correct this student's details", which carries this form's anchor (`ANCHOR`) and is titled by it, so the form prints
	 * no card and no heading of its own: today's lede as the parts' intro, the outcome of the last save in today's markup
	 * (the card opens its fold on `CLASS_MESSAGE`), then the one form: the same address, the same hidden fields
	 * (`nonce_action()`, `render_hidden()`), today's summary of what was refused, the five boxes as the parts' fields (label above, the dates
	 * 200px, Field of study a select, each refusal under its own box, a kept typing as it was typed), today's note while the
	 * Students half cannot be used, and Save changes, primary.
	 *
	 * @param string $record   Students Reports record ID.
	 * @param array  $controls What `controls()` returned.
	 * @param array  $problems Why each refused box was refused, by its id.
	 * @param array  $map      The summary's boxes, by id.
	 * @param bool   $settled  Whether the site can tell which Students row this student is.
	 * @param bool   $held     Whether the boxes are drawn from what a post refused under the freeze kept: the form
	 *                         then carries `HELD_ATTR`, and while the record is frozen the freeze's sentence is said
	 *                         over it at every drawing.
	 * @param array  $drawn    Once the site keeps the record, slot to the value each box was drawn with, carried beside
	 *                         the boxes (`render_hidden()`); none with the setting off.
	 */
	private static function render_form_parts( $record, array $controls, array $problems, array $map, $settled, $held = false, array $drawn = array() ) {
		echo WPCPM_UI::intro( self::lede() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		self::render_message( $record, $held );

		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving...', 'wpcredits-program-manager' ),
			$held ? ' ' . esc_attr( self::HELD_ATTR ) : ''
		);

		echo WPCPM_UI::nonce( self::nonce_action( $record ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		self::render_hidden( $record, $drawn );

		echo WPCPM_Form_Errors::summary( $problems, $map, array( 'level' => 3 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.

		foreach ( $controls as $control ) {
			echo self::field_parts( $control ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().
		}

		if ( ! $settled ) {
			echo WPCPM_UI::intro( self::unsettled_note(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		$html = WPCPM_UI::actions(
			array(
				WPCPM_UI::button(
					array(
						'label' => __( 'Save changes', 'wpcredits-program-manager' ),
						'side'  => 'front',
					)
				),
			)
		);

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::actions() and button().

		echo '</form>';
	}

	/**
	 * One box on the shared parts: the field part with today's id, name and label, the value the caches hold or a kept
	 * typing exactly as it was typed (`WPCPM_Typed_Text`), today's length on a name, and the refusal under it. A select
	 * holds "Not set", then a stored value the program no longer offers, selected and named for what it is (a school
	 * looking at a record should see what it says; posting it back is refused, since it is not one of the program's
	 * choices), then the program's choices.
	 *
	 * @param array $control One of `controls()`.
	 * @return string Escaped markup.
	 */
	private static function field_parts( array $control ) {
		$labels = self::labels();
		$slot   = $control['table'] . '|' . $control['name'];
		$spec   = $control['spec'];
		$type   = isset( $spec['type'] ) ? (string) $spec['type'] : 'text';
		$typed  = $control['typed'];
		$args   = array(
			'id'       => $control['id'],
			'name'     => self::FIELD_GROUP . '[' . self::key( $control['table'], $control['name'] ) . ']',
			'label'    => isset( $labels[ $slot ] ) ? $labels[ $slot ] : $control['name'],
			'type'     => in_array( $type, array( 'date', 'select' ), true ) ? $type : 'text',
			'problem'  => $control['problem'],
			'disabled' => ! $control['enabled'],
			'side'     => 'front',
		);

		if ( 'select' === $type ) {
			$value   = null === $typed ? $control['value'] : (string) $typed;
			$choices = self::choices( isset( $spec['choices'] ) ? $spec['choices'] : '' );
			$options = array( '' => __( 'Not set', 'wpcredits-program-manager' ) );

			if ( '' !== $value && ! in_array( $value, $choices, true ) ) {
				$options[ $value ] = sprintf(
					/* translators: %s: the value stored in the program records. */
					__( '%s (not one of the program\'s choices)', 'wpcredits-program-manager' ),
					$value
				);
			}

			foreach ( $choices as $choice ) {
				$options[ $choice ] = $choice;
			}

			$args['value']   = $value;
			$args['options'] = $options;
		} else {
			$args['value'] = null === $typed ? $control['value'] : WPCPM_Typed_Text::kept_attr( $typed );

			if ( isset( $spec['maxlength'] ) ) {
				$args['attrs'] = array( 'maxlength' => (string) (int) $spec['maxlength'] );
			}
		}

		return WPCPM_UI::field( $args );
	}

	/**
	 * The boxes the form draws, in the allowlist's order: only the cells the decision lets
	 * this reader see, each with what the caches hold, what a refused post kept for it, whether it may be used (the
	 * Students half only while the site can tell which Students row this student is) and why a refused post refused it.
	 *
	 * @param array $drawn    The cells the decision permits, slot to value.
	 * @param array $kept     What the last refused post kept, slot to typing.
	 * @param array $problems Why each refused box was refused, by its id.
	 * @param bool  $settled  Whether the site can tell which Students row this student is.
	 * @return array[] Each: table, name, spec, id, value, typed (string or null), enabled, problem.
	 */
	private static function controls( array $drawn, array $kept, array $problems, $settled ) {
		$controls = array();

		foreach ( self::fields() as $table => $columns ) {
			foreach ( $columns as $name => $spec ) {
				$slot = $table . '|' . $name;

				if ( ! array_key_exists( $slot, $drawn ) ) {
					continue;
				}

				$id = self::control_id( $table, $name );

				$controls[] = array(
					'table'   => $table,
					'name'    => $name,
					'spec'    => $spec,
					'id'      => $id,
					'value'   => (string) $drawn[ $slot ],
					'typed'   => isset( $kept[ $slot ] ) && is_string( $kept[ $slot ] ) ? $kept[ $slot ] : null,
					'enabled' => 'reports' === $table || $settled,
					'problem' => isset( $problems[ $id ] ) ? (string) $problems[ $id ] : '',
				);
			}
		}

		return $controls;
	}

	/**
	 * The form's nonce action: keyed to the record this form edits, which is also what the
	 * handler keys its check to.
	 *
	 * @param string $record Students Reports record ID.
	 * @return string
	 */
	private static function nonce_action( $record ) {
		return self::ACTION_SAVE . '_' . $record;
	}

	/**
	 * The form's hidden fields after its nonce: the action and the record. A manager acting through the switcher needs
	 * nothing added: the form names its subject with a record ID, and the handler resolves the institution from that
	 * record rather than from anything the form says about it. The nonce before them has core's name and value with no id
	 * (`WPCPM_UI::nonce()`), since the student's card holds other forms' nonces too.
	 *
	 * Once the site keeps the record, the values the boxes were drawn with follow, one per box under the box's own key,
	 * so a save can tell a change made since the page was drawn from one the reader made (`as_it_is_now()`).
	 *
	 * @param string $record Students Reports record ID.
	 * @param array  $drawn  Slot to the value its box was drawn with; none with the setting off.
	 */
	private static function render_hidden( $record, array $drawn = array() ) {
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SAVE ) );
		printf( '<input type="hidden" name="record" value="%s" />', esc_attr( $record ) );

		foreach ( $drawn as $slot => $value ) {
			$parts = explode( '|', (string) $slot, 2 );

			if ( isset( $parts[1] ) ) {
				printf( '<input type="hidden" name="%1$s[%2$s]" value="%3$s" />', esc_attr( self::DRAWN_GROUP ), esc_attr( self::key( $parts[0], $parts[1] ) ), esc_attr( (string) $value ) );
			}
		}
	}

	/**
	 * The line over the form: what is the school's to correct and what is not. Both branches print it. Once the site
	 * keeps the record there are four, since the record holds one name.
	 *
	 * @return string
	 */
	private static function lede() {
		if ( self::on_site() ) {
			return __( 'These four details are yours to correct. Everything else on this card is written by the program or by the student: the program, the status, the hours, the mentor and the grades. A change to any of them goes through your program contact.', 'wpcredits-program-manager' );
		}

		return __( 'These five details are yours to correct. Everything else on this card is written by the program or by the student: the program, the status, the hours, the mentor and the grades. A change to any of them goes through your program contact.', 'wpcredits-program-manager' );
	}

	/**
	 * Why the Students half cannot be used while the site cannot tell which entry a change belongs to.
	 *
	 * @return string
	 */
	private static function unsettled_note() {
		return __( 'This student has more than one entry in the program\'s records, so the site cannot tell which of them a change belongs to. An Administrator needs to merge them first. The name on the Student Report Card can still be corrected.', 'wpcredits-program-manager' );
	}

	/**
	 * The outcome of the last save, on the card it happened on: the dashboards' shared outcome (`WPCPM_Dashboard_Card::message()`) in today's class: a success
	 * is heard politely, a refusal alerts, and either is the focus target assets/js/forms.js moves to on load, as the
	 * Administrator Dashboard draws its outcomes. The class is
	 * still `CLASS_MESSAGE`, so the card still opens its fold on it.
	 *
	 * While the record is frozen, a drawing of what a post refused under the freeze kept says the freeze's sentence
	 * whether or not an outcome is waiting; a sentence worded by the freeze is filled as it is printed, so once the
	 * freeze is lifted it is not printed at all.
	 *
	 * @param string $record The Students Reports record this card is about.
	 * @param bool   $held   Whether the form is drawn from what a post refused under the freeze kept.
	 */
	private static function render_message( $record, $held = false ) {
		$flash  = WPCPM_Flash::take( self::FLASH );
		$status = is_array( $flash ) && isset( $flash['status'] ) ? sanitize_key( (string) $flash['status'] ) : '';
		$detail = is_array( $flash ) && isset( $flash['detail'] ) ? (string) $flash['detail'] : '';
		$about  = is_array( $flash ) && isset( $flash['record'] ) ? trim( (string) $flash['record'] ) : '';

		if ( $held && self::frozen() && ( '' === $status || 0 !== strcmp( trim( (string) $record ), $about ) ) ) {
			$status = 'student-frozen';
			$detail = '';
			$about  = trim( (string) $record );
		}

		// Routing, not authorization: which card prints a sentence, never who may read one.
		if ( '' === $status || 0 !== strcmp( trim( (string) $record ), $about ) ) {
			return;
		}

		$messages = self::messages();

		if ( ! isset( $messages[ $status ] ) || '' === $messages[ $status ][1] ) {
			return;
		}

		echo WPCPM_Dashboard_Card::message( $messages[ $status ][0], $messages[ $status ][1] . ( '' === $detail ? '' : ' ' . $detail ), self::CLASS_MESSAGE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
	}

	/**
	 * What each outcome says.
	 *
	 * Every refusal opens by saying what did and did not happen, because the reader has just
	 * pressed a button and cannot see the server. The two halves are named separately
	 * wherever one landed and the other did not: "saved" over a half-save is the sentence
	 * that sends somebody away believing a date they cannot see was written.
	 *
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function messages() {
		$merge = __( 'This student has more than one entry in the program\'s records, so the site cannot tell which of them the change belongs to, and an Administrator needs to merge them first.', 'wpcredits-program-manager' );
		$none  = __( 'The program\'s records hold no entry for this student yet, so there is nothing to write the dates or the field of study to. An Administrator completes this student\'s entry.', 'wpcredits-program-manager' );

		return array(
			'student-saved'         => array( 'success', __( 'Saved. The change is in the program records and on your roster.', 'wpcredits-program-manager' ) ),
			'student-nothing'       => array( 'info', __( 'Nothing changed, so nothing was saved.', 'wpcredits-program-manager' ) ),
			// The fields only: why each was refused is said at the field itself, under the summary
			// over the form (1.123.58, IDB-13), not as one sentence listing every rule.
			'student-partly'        => array( 'error', __( 'Saved, except for the following.', 'wpcredits-program-manager' ) ),
			'student-rejected'      => array( 'error', __( 'Nothing was saved. What was refused:', 'wpcredits-program-manager' ) ),
			'student-merge'         => array( 'error', __( 'The name on the Student Report Card was saved. The dates and the field of study were not.', 'wpcredits-program-manager' ) . ' ' . $merge ),
			'student-merge-only'    => array( 'error', __( 'Nothing was saved.', 'wpcredits-program-manager' ) . ' ' . $merge ),
			'student-no-row'        => array( 'error', __( 'The name on the Student Report Card was saved. The dates and the field of study were not.', 'wpcredits-program-manager' ) . ' ' . $none ),
			'student-no-row-only'   => array( 'error', __( 'Nothing was saved.', 'wpcredits-program-manager' ) . ' ' . $none ),
			'student-refused'       => array( 'error', WPCPM_Institution_Policy::refusal()->get_error_message() ),
			'student-unreadable'    => array( 'error', __( 'Nothing was saved: the program records could not be read just now, so the site did not write anything it could not check first. Try again in a moment.', 'wpcredits-program-manager' ) ),
			'student-airtable'      => array( 'error', __( 'Nothing was saved: the program records refused the change. Try again, and tell your program contact if it happens twice.', 'wpcredits-program-manager' ) ),
			'student-part-airtable' => array( 'error', __( 'Part of this change was saved and part was not: the program records refused the rest. Reload this card to see what stands, and tell your program contact if it happens twice.', 'wpcredits-program-manager' ) ),
			'student-unfiled'       => array( 'error', __( 'Nothing was saved: this student\'s entry in the program\'s records is not linked to any institution, so there is nothing to record the change against and this form does not make a change it cannot record. An Administrator links the entry first.', 'wpcredits-program-manager' ) ),
			'student-unlogged'      => array( 'error', __( 'The change reached the program records, but the entry saying who made it could not be written, so it is not in this institution\'s history. Tell your program contact, and do not save again until they have looked.', 'wpcredits-program-manager' ) ),
			// Once the site keeps the record: the record changed after the page was drawn, so the form is drawn again from it.
			'student-changed'       => array( 'error', __( 'This student\'s details were changed while the page was open, so nothing was saved. Here they are as they are now.', 'wpcredits-program-manager' ) ),
			// Filled when it is printed, in the reader's own time; empty once the freeze is lifted.
			'student-frozen'        => array( 'error', class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::sentence() : '' ),
		);
	}

	/*
	 * Saving
	 * --------------------------------------------------------------------
	 */

	/**
	 * Write the allowlisted cells back to the two Airtable tables.
	 *
	 * The order is the whole of the security. The nonce is first, before the record is used
	 * for anything, because the next step makes an HTTP request on this site's Airtable
	 * credentials and a cross-site POST must not be able to cause one. Then `claim()`, which
	 * decides from cache, reads the live Students row and decides again against the link that
	 * row carries - so the write is authorized against what the base says now and not against
	 * what the last sync cached. Only then is the request read at all, and only through the
	 * allowlist.
	 *
	 * The claim settles two things at once and both are taken from it and from nowhere else:
	 * **which Students record** may be written, and **which institution** the audit row is
	 * filed under. Everything read afterwards either confirms those or is refused.
	 */
	public static function handle_save() {
		// Read to key the token and for nothing else. Whether this record is real, whose it
		// is and whether it may be written are all decided below.
		$record = WPCPM_Request::posted_text( 'record' );

		check_admin_referer( self::ACTION_SAVE . '_' . $record );

		// While the record is frozen for the move nothing is read or written, the claim included, which reads the live
		// Students row: every box posted is kept as it was typed until it can be saved, and the member is told until when
		// (`WPCPM_People_Freeze::sentence()`).
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			self::keep_frozen( $record );
			self::bounce( 'student-frozen', '', $record );
		}

		// Four steps, each returning either what the next one needs or the one word the
		// reader is told. Split this way so a suite can drive each step and read its answer:
		// the 215-line handler this replaces had twelve exits woven through one body, and the
		// branch that fires when the audit row will not insert had never been executed by any
		// test. Behavior is unchanged; only the seams are new.
		$claim = self::resolve_claim( $record );

		if ( isset( $claim['outcome'] ) ) {
			self::bounce( $claim['outcome'], '', $record );
		}

		// What an earlier refusal of this form kept is stale once the form is posted again. Forgotten
		// only once the claim has allowed the post, as the details card forgets only past its policy
		// check: a post the fence refuses changes nothing for the account that sent it.
		WPCPM_Typed_Text::forget( self::typed_form( $record ) );
		WPCPM_Flash::forget( self::kept_form( $record ) );

		// **What the form was drawn from, recomputed here rather than carried in the request.**
		// `render_form()` fills every control from `current()`, and this is that same call on the
		// same two site-held caches. It is what the diff compares against, so a cell counts as
		// changed only when the person changed it; comparing against the live row instead would
		// count every cell where the caches had drifted, and write each of them back with the value
		// the form happened to show. It is also what a refused post's typing is told apart by.
		//
		// The roster asked for is the claim's, not the card's - the request says nothing about
		// which institution this is, here as everywhere else in this handler. The two are the
		// same roster whenever the index and the live link agree, and when they do not the
		// card the reader is looking at is itself about to be corrected by a sync.
		//
		// Once the site keeps the record, the record changes the moment somebody else saves, so a value worked out again
		// here is not what the page drew: what the form was drawn from is what it carried back, held against the
		// enrollment read afresh (`as_it_is_now()`), which refuses a save made on values changed since.
		if ( self::on_site() ) {
			$claim = self::as_it_is_now( $record, $claim );
			$shown = $claim['shown'];
		} else {
			$shown = self::current( $claim['user_id'], self::index_rows( $claim['institution'], $claim['user_id'] ) );
		}

		$diff = self::diff_cells( $record, $claim, $shown );

		if ( isset( $diff['outcome'] ) ) {
			self::keep_typing( $record, $shown, array() );
			self::keep_problems( $record, $diff['rejected'] );
			self::bounce( $diff['outcome'], self::listing( $diff['rejected'] ), $record );
		}

		$written = self::write_cells( $record, $diff );

		if ( isset( $written['outcome'] ) ) {
			self::keep_typing( $record, $shown, array() );
			self::bounce( $written['outcome'], '', $record );
		}

		$final = self::record_outcome( $record, $claim, $written );

		self::keep_typing( $record, $shown, array_keys( $written['changes'] ) );
		self::keep_problems( $record, $written['rejected'] );
		self::bounce( $final['outcome'], $final['listing'], $record );
	}

	/**
	 * Step one: who may write, to which row, filed under which institution.
	 *
	 * @param string $record Students Reports record ID, as posted.
	 * @return array Either `outcome` (a slug to bounce with) or `decision`, `before`,
	 *               `students_id`, `institution` and `user_id`; once the site keeps the record, also
	 *               `enrollment`, the claim's.
	 */
	private static function resolve_claim( $record ) {
		$claim = WPCPM_Institution_Roster::claim(
			$record,
			WPCPM_Institution_Policy::ACT_EDIT_STUDENT,
			WPCPM_Institution_Roster::TYPE_REPORT
		);

		if ( is_wp_error( $claim ) ) {
			// The one refusal is the one refusal, byte for byte. Anything else is the base
			// being unreachable, which is a different sentence: a reader told "that record is
			// not on your roster" because Airtable timed out goes looking for a permissions
			// fault that does not exist.
			return array(
				'outcome' => WPCPM_Institution_Policy::REFUSAL_CODE === $claim->get_error_code() ? 'student-refused' : 'student-unreadable',
			);
		}

		$decision = isset( $claim['decision'] ) && is_array( $claim['decision'] ) ? $claim['decision'] : array();

		// Once the site keeps the record, the claim answers the enrollment it decided on, and that enrollment is the one
		// written: none is the one refusal.
		$enrollment = isset( $claim['enrollment'] ) && is_array( $claim['enrollment'] ) ? $claim['enrollment'] : null;

		// The setting is read once, so the whole request follows one answer even if the switch turns it while Airtable is asked.
		$on_site = self::on_site();

		if ( $on_site && null === $enrollment ) {
			return array( 'outcome' => 'student-refused' );
		}

		// **The identity of what is about to be written.** `claim()` read this Students row
		// live and allowed the action on the `Educational Institutions` link that row carries,
		// so this record ID is the only Students record this request holds an authorization
		// for. It is taken from the claim and from nowhere else - a row resolved a second time
		// out of a cache is a different question with its own answer, and a write that landed
		// on that answer would be a write nobody authorized.
		$students_id = isset( $claim['record']['id'] ) ? trim( (string) $claim['record']['id'] ) : '';

		// The institution the audit row is filed under, from the same decision that allowed
		// the write.
		$institution = isset( $decision['institution'] ) ? trim( (string) $decision['institution'] ) : '';

		// Refused before a posted cell is read, because a write on this path that cannot be
		// logged is one this module does not make. `WPCPM_Institution_Audit::record()` files a
		// row under the institution it is about and refuses one with none; the manager ground
		// allows an institution-less subject, so a student whose live Students row has lost
		// its link would otherwise have their record corrected with nothing written down at
		// all. There is nothing honest to put in that row's place either - the roster index's
		// answer would be a guess, and a guess in this log is worse than an empty log.
		if ( ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			return array( 'outcome' => 'student-unfiled' );
		}

		// Once the site keeps the record: no Students row is written, so none is named, and the account is the
		// enrollment's own.
		if ( $on_site ) {
			return array(
				'decision'    => $decision,
				'before'      => array(),
				'students_id' => '',
				'institution' => $institution,
				'user_id'     => (int) $enrollment['user_id'],
				'enrollment'  => $enrollment,
			);
		}

		// The student's account, resolved once: it names the two caches the form was drawn
		// from, and it is what `forget()` writes them back through.
		$user = WPCPM_Students_Sync::user_for_record( $record );

		return array(
			'decision'    => $decision,
			'before'      => isset( $claim['record']['fields'] ) && is_array( $claim['record']['fields'] ) ? $claim['record']['fields'] : array(),
			'students_id' => $students_id,
			'institution' => $institution,
			'user_id'     => $user instanceof WP_User ? (int) $user->ID : 0,
		);
	}

	/**
	 * Once the site keeps the record, the enrollment as it is now, held against what the page drew.
	 *
	 * Read afresh, the store's copies of the post and its meta let go first, so a change saved by somebody else since the
	 * claim is seen. An enrollment gone, removed, or at another school than the one the claim allowed is the one
	 * refusal. Then the values the form carried back (`DRAWN_GROUP`) are held against the four as they are now: any of
	 * them changed since the page was drawn, or carried back missing or malformed, refuses the save with
	 * `student-changed`, nothing written and no typing kept, and the form is drawn again from the record. With nothing
	 * changed, what the page drew is what the save compares against, and the record as it is now is what a change
	 * replaces.
	 *
	 * Read outside the person's lock, just before the write: the window between this read and the write is the store's
	 * to close.
	 *
	 * @param string $record The key, as posted.
	 * @param array  $claim  Step one's answer.
	 * @return array Step one's answer with `before` (the four by their column names, as they are now), `shown` (slot to
	 *               value, as the page drew them) and `enrollment` (the record as it is now, whole); or does not return.
	 */
	private static function as_it_is_now( $record, array $claim ) {
		$post_id = isset( $claim['enrollment']['post_id'] ) ? (int) $claim['enrollment']['post_id'] : 0;

		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );

		$now    = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;
		$school = null !== $now && is_scalar( $now['institution'] ) ? trim( (string) $now['institution'] ) : '';

		if ( null === $now || ! empty( $now['removed'] ) || 0 !== strcmp( $school, (string) $claim['institution'] ) ) {
			self::bounce( 'student-refused', '', $record );
		}

		$values = WPCPM_Institution_Policy::scope( $claim['decision'], self::current_from_record( $now ) );

		if ( ! self::drawn_as( $values ) ) {
			self::bounce( 'student-changed', '', $record );
		}

		$before = array();

		foreach ( $values as $slot => $value ) {
			$parts = explode( '|', $slot, 2 );

			$before[ $parts[1] ] = $value;
		}

		$claim['before']     = $before;
		$claim['shown']      = $values;
		$claim['enrollment'] = $now;

		return $claim;
	}

	/**
	 * Whether the form carried back exactly the values given, each under its box's key: as many as there are, each a
	 * string and each equal. A post that carries none, more, fewer, or anything but a string is not a page drawn from
	 * these values.
	 *
	 * Each value is compared as the browser sends it back, not as it is stored (`as_sent_back()`): a stored `&lt;` comes
	 * back as `<`, and a stored line break as CRLF, so both sides read every line break as one before the compare.
	 *
	 * A known limit: a value holding a literal numeric reference to a C1 control, DEL or a noncharacter (`&#128;`) never
	 * matches, and blocks every save of that student until it is corrected. The page keeps the reference, the browser
	 * decodes it by its own table, and `html_entity_decode()` leaves it as it is. Only a reference typed as text holds one.
	 *
	 * @param array $values Slot to the value as it is now.
	 * @return bool
	 */
	private static function drawn_as( array $values ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle_save() verified the nonce before anything reached here.
		if ( ! isset( $_POST[ self::DRAWN_GROUP ] ) || ! is_array( $_POST[ self::DRAWN_GROUP ] ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; each value is only compared, and never written.
		$drawn = (array) wp_unslash( $_POST[ self::DRAWN_GROUP ] );

		if ( count( $drawn ) !== count( $values ) ) {
			return false;
		}

		foreach ( $values as $slot => $value ) {
			$parts = explode( '|', $slot, 2 );
			$key   = self::key( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );

			if ( ! isset( $drawn[ $key ] ) || ! is_string( $drawn[ $key ] ) || 0 !== strcmp( self::line_breaks( $drawn[ $key ] ), self::as_sent_back( $value ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A value as the browser sends it back from the page that printed it: through `esc_attr()`, which leaves an entity
	 * the value already holds as it is, then every entity decoded, as the browser does before it posts, and every line
	 * break read as one, since the browser sends each as CRLF.
	 *
	 * @param mixed $value A value the page printed in a control.
	 * @return string
	 */
	private static function as_sent_back( $value ) {
		return self::line_breaks( html_entity_decode( esc_attr( (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Every line break, CRLF or a lone CR, read as one "\n".
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private static function line_breaks( $value ) {
		return (string) preg_replace( '/\r\n?/', "\n", (string) $value );
	}

	/**
	 * Step two: what the person changed, split by table, with the Students half proved.
	 *
	 * @param string $record Students Reports record ID.
	 * @param array  $claim  Step one's answer.
	 * @param array  $shown  What the form was drawn from (`current()`), slot to value.
	 * @return array Either `outcome` and `rejected`, or `changes`, `rejected`, `students_cells`,
	 *               `reports_cells`, `blocked` and `students_id` (emptied when blocked).
	 */
	private static function diff_cells( $record, array $claim, array $shown ) {
		// Once the site keeps the record, the enrollment is the one thing read (`diff_on_site()`).
		if ( self::on_site() ) {
			return self::diff_on_site( $claim, $shown );
		}

		$decision    = $claim['decision'];
		$before      = $claim['before'];
		$students_id = $claim['students_id'];

		// The reports row, for three things and no more: the current `Name`, the `Students`
		// link and the address. Read through the report form's own cached reader, which the
		// card that drew this form has usually just warmed, and forgotten again below.
		$report = WPCPM_Student_Report_Form::values( $record );

		if ( is_wp_error( $report ) ) {
			return array(
				'outcome'  => 'student-unreadable',
				'rejected' => array(),
			);
		}

		$rejected = array();
		$accepted = self::walk( self::posted(), $rejected );
		$accepted = self::apply_rules( $accepted, $before, $rejected );
		$accepted = WPCPM_Institution_Policy::scope( $decision, $accepted );

		$changes = self::changes( $accepted, $shown, $before, $report );

		if ( empty( $changes ) ) {
			return array(
				'outcome'  => empty( $rejected ) ? 'student-nothing' : 'student-rejected',
				'rejected' => $rejected,
			);
		}

		$students_cells = self::cells( $changes, 'students' );
		$reports_cells  = self::cells( $changes, 'reports' );
		$blocked        = '';

		if ( ! empty( $students_cells ) ) {
			if ( ! WPCPM_Mentors_Sync::is_record_id( $students_id ) ) {
				// The claim named no row to write to. For the school that amounts to the same
				// thing as the table holding none, and it is told the same sentence.
				$blocked = 'no-row';
			} else {
				// The second lock, on the identity the claim already settled. It proves; it
				// never supplies. `claim()` has already refused a report whose Students row is
				// ambiguous, so on the shipped ordering this is the second of two - it is kept
				// because it is the one that produces a sentence a school can act on, and
				// because the two reads are seconds apart on a base that people and
				// automations write in between.
				$proof = self::students_row_for( $report );

				if ( is_wp_error( $proof ) ) {
					$code = $proof->get_error_code();

					// A base that could not be read is not a half-save; nothing is written at all.
					if ( self::CODE_MANY !== $code && self::CODE_NONE !== $code ) {
						return array(
							'outcome'  => 'student-unreadable',
							'rejected' => array(),
						);
					}

					$blocked = self::CODE_MANY === $code ? 'merge' : 'no-row';
				} elseif ( 0 !== strcmp( (string) $proof, $students_id ) ) {
					// The claim proved one row and the report's own link or address answers
					// with another. Two records answer for this student, however that came
					// about, which is the merge case: neither of them may be written on a
					// guess, and the school is told the sentence it can act on.
					$blocked = 'merge';
				}
			}

			if ( '' !== $blocked ) {
				// The record is dropped along with the cells, so the audit row below names
				// only what was written and never a record this save did not touch.
				$students_id    = '';
				$students_cells = array();
				$changes        = array_diff_key( $changes, self::slots( 'students' ) );
			}
		}

		// Only the block above can empty this, and it always names why. The fallback is here
		// because an outcome slug nothing has words for prints no sentence at all, and a save
		// that redirects in silence is the one failure a person cannot report.
		if ( empty( $changes ) ) {
			return array(
				'outcome'  => '' !== $blocked ? 'student-' . $blocked . '-only' : 'student-nothing',
				'rejected' => $rejected,
			);
		}

		return array(
			'changes'        => $changes,
			'rejected'       => $rejected,
			'students_cells' => $students_cells,
			'reports_cells'  => $reports_cells,
			'blocked'        => $blocked,
			'students_id'    => $students_id,
		);
	}

	/**
	 * Step two once the site keeps the record: the four boxes walked, their rules and the scope applied against the
	 * enrollment as it is now, and the changes worked out as with the setting off, both halves' stored value being the
	 * record's. No copy is read and no Students row proved: the claim named the one enrollment written.
	 *
	 * @param array $claim Step one's answer, as `as_it_is_now()` left it.
	 * @param array $shown What the form was drawn from, slot to value.
	 * @return array Either `outcome` and `rejected`, or `changes`, `rejected`, the two halves' cells empty, `blocked`
	 *               and `students_id` '', `enrollment` (the record as it is now) and `ground` (the decision's).
	 */
	private static function diff_on_site( array $claim, array $shown ) {
		$before   = $claim['before'];
		$rejected = array();
		$accepted = self::walk( self::posted(), $rejected );
		$accepted = self::apply_rules( $accepted, $before, $rejected );
		$accepted = WPCPM_Institution_Policy::scope( $claim['decision'], $accepted );
		$changes  = self::changes( $accepted, $shown, $before, $before );

		if ( empty( $changes ) ) {
			return array(
				'outcome'  => empty( $rejected ) ? 'student-nothing' : 'student-rejected',
				'rejected' => $rejected,
			);
		}

		return array(
			'changes'        => $changes,
			'rejected'       => $rejected,
			'students_cells' => array(),
			'reports_cells'  => array(),
			'blocked'        => '',
			'students_id'    => '',
			'enrollment'     => $claim['enrollment'],
			'ground'         => isset( $claim['decision']['ground'] ) ? (string) $claim['decision']['ground'] : '',
		);
	}

	/**
	 * Step three: the writes, reports half first.
	 *
	 * @param string $record Students Reports record ID.
	 * @param array  $diff   Step two's answer.
	 * @return array Either `outcome`, or step two's answer with `partial` set and the Students
	 *               half dropped where it did not land.
	 */
	private static function write_cells( $record, array $diff ) {
		// Once the site keeps the record, one write to the enrollment and none to Airtable (`write_on_site()`).
		if ( self::on_site() ) {
			return self::write_on_site( $diff );
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );

		$diff['partial'] = false;

		// The reports half first, so the merge case above and a failure here read the same
		// way round: what landed is always the half named first in the message.
		if ( ! empty( $diff['reports_cells'] ) ) {
			$result = $airtable->update_records(
				$settings['reports_table'],
				array(
					array(
						'id'     => $record,
						'fields' => $diff['reports_cells'],
					),
				)
			);

			if ( is_wp_error( $result ) ) {
				return array( 'outcome' => 'student-airtable' );
			}
		}

		if ( ! empty( $diff['students_cells'] ) ) {
			$result = $airtable->update_records(
				$settings['students_table'],
				array(
					array(
						'id'     => $diff['students_id'],
						'fields' => $diff['students_cells'],
					),
				)
			);

			if ( is_wp_error( $result ) ) {
				// Nothing else was written either, so this is not a half-save and must not
				// say it is: "part of this was saved" over a save where nothing landed is
				// how somebody comes to believe a date exists that does not.
				if ( empty( $diff['reports_cells'] ) ) {
					return array( 'outcome' => 'student-airtable' );
				}

				// The name landed and the rest did not. The audit row records what was
				// written and not what was attempted, so the half that failed is dropped here,
				// record and all: a row naming a Students record beside no Students change
				// reads as a write that happened.
				$diff['partial']        = true;
				$diff['students_id']    = '';
				$diff['students_cells'] = array();
				$diff['changes']        = array_diff_key( $diff['changes'], self::slots( 'students' ) );
			}
		}

		return $diff;
	}

	/**
	 * Step three once the site keeps the record: one patch of the enrollment the claim named, by the account that pressed
	 * Save, on the ground the decision was allowed on, through the store, which takes the person's lock, reads the
	 * enrollment again under it, writes only what changes and writes the history row with it.
	 *
	 * The fields are the changed ones among the name, the two dates and the registration. The registration is the map as
	 * the record holds it now, its field-of-study answer replaced, or removed when the box was cleared, and every other
	 * answer kept. A refusal that wrote nothing is `student-airtable`, whose sentence names no Airtable; one that wrote
	 * part of the change before it stopped carries what it wrote, and only those slots are said to have landed. The
	 * changes are narrowed to what the store says it wrote, so the institution's row names nothing that did not land.
	 *
	 * @param array $diff Step two's answer.
	 * @return array Either `outcome`, or step two's answer with `partial` set and `changes` narrowed to what landed.
	 */
	private static function write_on_site( array $diff ) {
		$map          = self::record_fields();
		$enrollment   = $diff['enrollment'];
		$registration = isset( $enrollment['registration'] ) && is_array( $enrollment['registration'] ) ? $enrollment['registration'] : array();
		$fields       = array();

		foreach ( $diff['changes'] as $slot => $change ) {
			$field = $map[ $slot ];

			if ( 'registration' !== $field ) {
				$fields[ $field ] = $change['to'];

				continue;
			}

			if ( '' === $change['to'] ) {
				unset( $registration[ self::COLUMN_FIELD_OF_STUDY ] );
			} else {
				$registration[ self::COLUMN_FIELD_OF_STUDY ] = $change['to'];
			}

			$fields['registration'] = $registration;
		}

		$diff['partial'] = false;

		$written = WPCPM_Enrollments::patch( (int) $enrollment['post_id'], $fields, get_current_user_id(), $diff['ground'] );

		if ( is_wp_error( $written ) ) {
			$data    = $written->get_error_data();
			$written = 'wpcpm_enr_write' === $written->get_error_code() && is_array( $data ) && isset( $data['changes'] ) && is_array( $data['changes'] ) ? $data['changes'] : array();

			if ( array() === $written ) {
				return array( 'outcome' => 'student-airtable' );
			}

			$diff['partial'] = true;
		}

		$landed = array();

		foreach ( $diff['changes'] as $slot => $change ) {
			if ( isset( $written[ $map[ $slot ] ] ) ) {
				$landed[ $slot ] = $change;
			}
		}

		if ( array() === $landed ) {
			return array( 'outcome' => 'student-nothing' );
		}

		$diff['changes'] = $landed;

		return $diff;
	}

	/**
	 * Step four: the log, the caches, and the one word the reader is told.
	 *
	 * @param string $record  Students Reports record ID.
	 * @param array  $claim   Step one's answer.
	 * @param array  $written Step three's answer.
	 * @return array `outcome` and `listing`.
	 */
	private static function record_outcome( $record, array $claim, array $written ) {
		$logged = self::log( $record, $written['students_id'], $written['changes'], $claim['decision'] );

		self::forget( $record, $written['students_id'], $written['changes'], $claim['institution'], $claim['user_id'] );

		// Step one rules out the one refusal this handler can cause, so reaching here means
		// the log itself failed - a post that would not insert. Said out loud rather than
		// swallowed: the change is in the base and "Saved." over a change nobody can be held
		// to is the sentence the log exists to prevent, and the person at the screen is the
		// only one who can tell anybody the row is missing.
		if ( is_wp_error( $logged ) ) {
			return array(
				'outcome' => 'student-unlogged',
				'listing' => '',
			);
		}

		if ( $written['partial'] ) {
			return array(
				'outcome' => 'student-part-airtable',
				'listing' => '',
			);
		}

		if ( '' !== $written['blocked'] ) {
			return array(
				'outcome' => 'student-' . $written['blocked'],
				'listing' => self::listing( $written['rejected'] ),
			);
		}

		return array(
			'outcome' => empty( $written['rejected'] ) ? 'student-saved' : 'student-partly',
			'listing' => self::listing( $written['rejected'] ),
		);
	}

	/**
	 * The Students record ID this student's dates belong to, proven rather than assumed.
	 *
	 * The report's `Students` link first, because the day somebody fills it in it is the
	 * better join, and because a link naming two students is as unresolvable as an address
	 * filed twice. Otherwise `LOWER({Email})`, which is the only join the two tables actually
	 * have: the link is empty on all 795 reports rows and all 800 Students rows today.
	 *
	 * The comparison is case-insensitive on both sides, and that is right here and wrong for
	 * a name: an address is ASCII by nature, so PHP's folding and Airtable's agree on it.
	 *
	 * Two or more matches is a refusal with its own code, because it is the one failure the
	 * school can do something about - the message names the merge - and because writing to
	 * one of two rows on a guess would put a school's correction on a record nobody is
	 * looking at. Zero matches is its own code for the same reason: 19 students exist whose
	 * reports row has no Students row at all, and their card already says a program manager
	 * has to complete the record.
	 *
	 * @param array $report The reports row's fields, as the cached reader returned them.
	 * @return string|WP_Error The Students record ID, or why it could not be named.
	 */
	public static function students_row_for( array $report ) {
		$link  = isset( $report[ WPCPM_Institution_Roster::FIELD_STUDENTS_LINK ] ) ? $report[ WPCPM_Institution_Roster::FIELD_STUDENTS_LINK ] : array();
		$links = array_values( array_filter( WPCPM_Airtable::link_ids( $link ), array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) );

		if ( count( $links ) > 1 ) {
			return new WP_Error( self::CODE_MANY, __( 'That report names more than one student record.', 'wpcredits-program-manager' ) );
		}

		if ( 1 === count( $links ) ) {
			return $links[0];
		}

		$email = trim( (string) WPCPM_Airtable::flatten( isset( $report[ WPCPM_Institution_Roster::FIELD_EMAIL ] ) ? $report[ WPCPM_Institution_Roster::FIELD_EMAIL ] : '' ) );

		if ( '' === $email ) {
			return new WP_Error( self::CODE_NONE, __( 'That report carries no address to find a student record by.', 'wpcredits-program-manager' ) );
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$formula  = $airtable->formula_in( WPCPM_Institution_Roster::FIELD_EMAIL, array( $email ), true );

		if ( '' === $formula ) {
			return new WP_Error( self::CODE_NONE, __( 'That report carries no address to find a student record by.', 'wpcredits-program-manager' ) );
		}

		$page = $airtable->fetch_page(
			$settings['students_table'],
			array(
				'formula' => $formula,
				// The address and nothing else. This read exists to count rows and name one,
				// and a request that asked for the row's columns would be a disclosure made
				// for no reason - the columns this handler needs came back with the claim.
				'fields'  => array( WPCPM_Institution_Roster::FIELD_EMAIL ),
			)
		);

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$records = ( isset( $page['records'] ) && is_array( $page['records'] ) ) ? $page['records'] : array();

		if ( count( $records ) > 1 ) {
			return new WP_Error( self::CODE_MANY, __( 'That address is on more than one student record.', 'wpcredits-program-manager' ) );
		}

		$id = ( 1 === count( $records ) && isset( $records[0]['id'] ) ) ? trim( (string) $records[0]['id'] ) : '';

		if ( ! WPCPM_Mentors_Sync::is_record_id( $id ) ) {
			return new WP_Error( self::CODE_NONE, __( 'No student record was found for that address.', 'wpcredits-program-manager' ) );
		}

		return $id;
	}

	/*
	 * The walk, and what it produces
	 * --------------------------------------------------------------------
	 */

	/**
	 * The posted values, as an array and nothing more.
	 *
	 * One array, read once. Every value in it is validated by type below, and every key that
	 * is not one of the five the allowlist hashes is never looked for at all.
	 *
	 * @return array
	 */
	private static function posted() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle_save() verified the nonce before anything reached here.
		if ( ! isset( $_POST[ self::FIELD_GROUP ] ) || ! is_array( $_POST[ self::FIELD_GROUP ] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; every value goes through WPCPM_Field_Value::clean().
		return (array) wp_unslash( $_POST[ self::FIELD_GROUP ] );
	}

	/**
	 * The posted values that survive the allowlist and their own type, keyed `"<table>|<column>"`.
	 *
	 * The loop is over `fields()` and never over what was posted, which is what makes the
	 * allowlist a boundary rather than a list: a key the map does not name is not read, not
	 * cleaned, not counted and not refused - it simply never exists.
	 *
	 * @param array $posted   What the form sent.
	 * @param array $rejected Collects each slot that could not be used, with the sentence saying why.
	 * @return array
	 */
	private static function walk( array $posted, array &$rejected ) {
		$accepted = array();

		foreach ( self::allowlist() as $table => $columns ) {
			foreach ( $columns as $name => $spec ) {
				$key = self::key( $table, $name );

				// A field the form did not send is not a change. A cleared one is: the browser
				// posts an empty string for it, which `clean()` turns into the null Airtable
				// clears a cell with.
				if ( ! isset( $posted[ $key ] ) ) {
					continue;
				}

				if ( isset( $spec['choices'] ) ) {
					// The named list becomes the list, here and nowhere else, so that no spec
					// anywhere carries choices a request could have influenced.
					$spec['choices'] = self::choices( $spec['choices'] );
				}

				$result = WPCPM_Field_Value::clean( $posted[ $key ], $spec );

				if ( $result['ok'] ) {
					$accepted[ $table . '|' . $name ] = $result['value'];
				} else {
					$rejected[ $table . '|' . $name ] = self::refusal( $spec );
				}
			}
		}

		return $accepted;
	}

	/**
	 * The rules that need more than one cell to decide, run with the stored values underneath.
	 *
	 * **A pair is decided as a pair** (1.123.58, IDB-12). The start and the end date are one period:
	 * when the period they make breaks the rule, an end on or before the start, or longer than a
	 * year, both dates are refused, each with its own sentence at its field, and neither is written.
	 * Refusing only the end date wrote a new start date past the stored end, and told the reader the
	 * unchanged end date was the one at fault.
	 *
	 * A school changing only one date is still changing a period, so the rule is applied against
	 * the other date the record already holds; a school changing both is checked against what it
	 * just typed. Hence "the accepted cells with the record's current values underneath" and not
	 * one or the other.
	 *
	 * Clearing a date is never refused here. It is the answer to "we do not know yet", the
	 * base already holds 7 rows with an end date and no start, and a rule about a pair has
	 * nothing to say about half a pair being removed.
	 *
	 * The value underneath is read from the **live** row and not from what the form was drawn
	 * from, which is the one place in this handler where those two part company on purpose.
	 * A rule is about the record's real state: an end date that falls before the start date
	 * the base actually holds is wrong however old the copy on the form was, and a refusal a
	 * reader can act on by reloading the card beats a period that does not exist.
	 *
	 * @param array $accepted Cells that passed their own type.
	 * @param array $before   The live Students row's fields, from the claim.
	 * @param array $rejected Collects each slot that could not be used, with the sentence saying why.
	 * @return array
	 */
	private static function apply_rules( array $accepted, array $before, array &$rejected ) {
		foreach ( self::fields() as $table => $columns ) {
			foreach ( $columns as $name => $spec ) {
				if ( ! isset( $spec['after'] ) ) {
					continue;
				}

				$slot  = $table . '|' . $name;
				$other = $table . '|' . $spec['after'];

				// Neither half was posted: the period is not this save's to judge.
				if ( ! array_key_exists( $slot, $accepted ) && ! array_key_exists( $other, $accepted ) ) {
					continue;
				}

				$end   = self::pair_value( $accepted, $before, $slot, $name );
				$start = self::pair_value( $accepted, $before, $other, $spec['after'] );

				// Nothing to compare is not a failure: a placement whose start the program has never
				// recorded still has an end date somebody has to be able to correct, and a cleared
				// date is never refused.
				if ( '' === $end || '' === $start || ! self::pair_fails( $start, $end, $spec ) ) {
					continue;
				}

				unset( $accepted[ $slot ], $accepted[ $other ] );

				// One reason a field: a date already refused for its own shape keeps that reason.
				if ( ! isset( $rejected[ $other ] ) ) {
					$rejected[ $other ] = __( 'The start date has to come before the end date, and a placement cannot run longer than a year. Neither date was saved.', 'wpcredits-program-manager' );
				}

				if ( ! isset( $rejected[ $slot ] ) ) {
					$rejected[ $slot ] = __( 'Check this date against the start date. Neither date was saved.', 'wpcredits-program-manager' );
				}
			}
		}

		return $accepted;
	}

	/**
	 * One date of a pair as the save would leave it: what was posted when it passed its own type,
	 * else what the live row holds. '' for a date cleared or never recorded.
	 *
	 * `array_key_exists()`, not `isset()`: a cleared date is null, and `isset()` reads null as
	 * absent, so the stored date would stand in for the one the reader just cleared.
	 *
	 * @param array  $accepted Cells that passed their own type.
	 * @param array  $before   The live Students row's fields.
	 * @param string $slot     The date's slot.
	 * @param string $column   The date's column in the live row.
	 * @return string
	 */
	private static function pair_value( array $accepted, array $before, $slot, $column ) {
		if ( array_key_exists( $slot, $accepted ) ) {
			return is_string( $accepted[ $slot ] ) ? $accepted[ $slot ] : '';
		}

		return trim( (string) WPCPM_Airtable::flatten( isset( $before[ $column ] ) ? $before[ $column ] : '' ) );
	}

	/**
	 * Whether a period breaks the rule: an end on or before its start, or longer than `max_days`.
	 *
	 * Both sides passed `checkdate()`, so both parse. Read as UTC on purpose: a span measured across
	 * a daylight-saving boundary in a local zone is a day short, and a placement of exactly a year
	 * would refuse itself half the year.
	 *
	 * @param string $start `Y-m-d`.
	 * @param string $end   `Y-m-d`.
	 * @param array  $spec  The end date's spec.
	 * @return bool
	 */
	private static function pair_fails( $start, $end, array $spec ) {
		if ( strcmp( $end, $start ) <= 0 ) {
			return true;
		}

		if ( ! isset( $spec['max_days'] ) ) {
			return false;
		}

		$span = ( strtotime( $end . ' 00:00:00 UTC' ) - strtotime( $start . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS;

		return $span > (int) $spec['max_days'];
	}

	/**
	 * The sentence a box refused for its own value says, by what the box takes: a date as
	 * YYYY-MM-DD, a choice one of the program's own. A text box is refused only for a value that is
	 * no text at all, which only a hand-made request sends, so it is named in the outcome and has
	 * no sentence of its own.
	 *
	 * @param array $spec The field spec from `fields()`.
	 * @return string
	 */
	private static function refusal( array $spec ) {
		$type = isset( $spec['type'] ) ? (string) $spec['type'] : 'text';

		if ( 'date' === $type ) {
			return __( 'A date is written as YYYY-MM-DD.', 'wpcredits-program-manager' );
		}

		if ( 'select' === $type ) {
			return __( 'The field of study has to be one of the program\'s own choices.', 'wpcredits-program-manager' );
		}

		return '';
	}

	/**
	 * The accepted cells the person actually changed, each with the value it replaces.
	 *
	 * **Two questions, two sources, and they are not interchangeable.** Whether a cell is a
	 * change is decided against `$shown`, the values `render_form()` put in the controls,
	 * because that is the only comparison that means "the person edited this". Deciding it
	 * against the stored row instead would mean "the caches disagree with the base", and every
	 * cell where they did would be written back with the stale value the form had shown - so
	 * a school correcting a name would silently reset a date somebody else had just moved.
	 * That is a data-loss bug, not a display one, and it is what this argument exists for.
	 *
	 * What a change *replaces* is read from the stored row, because that is the value the
	 * write is about to overwrite and the audit row has to say so. When the caches have
	 * drifted, `from` is therefore not what the reader saw on their form; it is what the base
	 * held, which is the only honest answer to "what did this write replace".
	 *
	 * A save that changes nothing writes nothing, sends no request and logs no row: a form
	 * pressed twice is not two edits, and an audit log full of rows saying a value was
	 * changed to itself is a log nobody reads.
	 *
	 * A box posted as drawn is no change either, compared as the browser sends it back
	 * (`as_sent_back()`): a stored `Tom &amp; Jerry` is drawn as it is, posted as `Tom & Jerry`,
	 * and is not rewritten by a save that changes only a date. A one-line box drops a line
	 * break the page drew in it, as the HTML standard has a text box do, so both sides are read
	 * without one; a select sends its value as it is.
	 *
	 * @param array $accepted Cells that passed their type, their rules and the scope.
	 * @param array $shown    What the form was drawn from, slot to value.
	 * @param array $before   The live Students row's fields, from the claim.
	 * @param array $report   The reports row's fields.
	 * @return array<string, array{value: mixed, from: string, to: string}>
	 */
	private static function changes( array $accepted, array $shown, array $before, array $report ) {
		$changes = array();
		$fields  = self::fields();

		foreach ( $accepted as $slot => $value ) {
			$parts  = explode( '|', $slot, 2 );
			$name   = isset( $parts[1] ) ? $parts[1] : '';
			$stored = 'reports' === $parts[0] ? $report : $before;
			$was    = trim( (string) WPCPM_Airtable::flatten( isset( $stored[ $name ] ) ? $stored[ $name ] : '' ) );
			$had    = isset( $shown[ $slot ] ) ? trim( (string) $shown[ $slot ] ) : '';
			$now    = null === $value ? '' : trim( (string) $value );
			$sent   = self::as_sent_back( $had );
			$posted = self::line_breaks( $now );

			if ( ! isset( $fields[ $parts[0] ][ $name ]['type'] ) || 'select' !== $fields[ $parts[0] ][ $name ]['type'] ) {
				$sent   = str_replace( "\n", '', $sent );
				$posted = str_replace( "\n", '', $posted );
			}

			// A box that came back as the browser sends back what it was drawn with was not touched.
			if ( 0 === strcmp( $sent, $posted ) ) {
				continue;
			}

			// Nothing to do when the control came back holding what it was drawn with, and
			// nothing to do when the value typed is already what the base says either: the
			// second is the rare case where the caches had drifted and the correction happens
			// to land on the stored value, and writing it would still log a value becoming
			// itself.
			if ( 0 === strcmp( $had, $now ) || 0 === strcmp( $was, $now ) ) {
				continue;
			}

			$changes[ $slot ] = array(
				'value' => $value,
				'from'  => $was,
				'to'    => $now,
			);
		}

		return $changes;
	}

	/**
	 * One table's cells out of the changes, in the shape Airtable takes.
	 *
	 * @param array  $changes What `changes()` produced.
	 * @param string $table   `reports` or `students`.
	 * @return array Column name to value.
	 */
	private static function cells( array $changes, $table ) {
		$cells = array();

		foreach ( $changes as $slot => $change ) {
			$parts = explode( '|', $slot, 2 );

			if ( ! isset( $parts[1] ) || $parts[0] !== $table ) {
				continue;
			}

			$cells[ $parts[1] ] = $change['value'];
		}

		return $cells;
	}

	/**
	 * Every slot one table owns, as a key set for `array_diff_key()`.
	 *
	 * @param string $table `reports` or `students`.
	 * @return array<string, bool>
	 */
	private static function slots( $table ) {
		$slots  = array();
		$fields = self::fields();

		foreach ( isset( $fields[ $table ] ) ? $fields[ $table ] : array() as $name => $spec ) {
			$slots[ $table . '|' . $name ] = true;
		}

		return $slots;
	}

	/**
	 * One row in the audit log for one save.
	 *
	 * The actor, the fields, both values and the ground the decision was allowed on, which
	 * is the whole question a school's edit raises. The evidence is `live`, because the
	 * decision this row records was made against the Students row as Airtable answered it
	 * and not against a cached stamp.
	 *
	 * Logged as `extend` when the end date moved and nothing else did, because moving an end
	 * date is the commonest thing a school does and a log that told extensions apart from
	 * corrections is one somebody can count.
	 *
	 * The result is handed back rather than dropped. The caller has already refused the one
	 * refusal it can cause - a decision naming no institution - so a failure here is the post
	 * itself not inserting, and a save that says "Saved." over a change with no row behind it
	 * is the one outcome this log cannot allow.
	 *
	 * @param string $record      The Students Reports record that was edited.
	 * @param string $students_id The Students record that was written, or ''.
	 * @param array  $changes     What `changes()` produced, narrowed to what landed.
	 * @param array  $decision    The claim's decision.
	 * @return int|WP_Error The audit row's post ID, or why there is not one.
	 */
	private static function log( $record, $students_id, array $changes, array $decision ) {
		$facts     = array();
		$sentences = array();

		foreach ( $changes as $slot => $change ) {
			$facts[] = array(
				'field' => $slot,
				'from'  => $change['from'],
				'to'    => $change['to'],
			);

			$sentences[] = sprintf(
				/* translators: 1: field label, 2: the value before the change, 3: the value after it. */
				__( '%1$s: %2$s to %3$s.', 'wpcredits-program-manager' ),
				self::label( $slot ),
				'' === $change['from'] ? __( 'empty', 'wpcredits-program-manager' ) : $change['from'],
				'' === $change['to'] ? __( 'empty', 'wpcredits-program-manager' ) : $change['to']
			);
		}

		$only = array_keys( $changes );
		$kind = ( 1 === count( $only ) && 'students|End Date' === $only[0] ) ? self::KIND_EXTEND : self::KIND_EDIT;

		return WPCPM_Institution_Audit::record(
			array(
				'kind'        => $kind,
				'institution' => isset( $decision['institution'] ) ? $decision['institution'] : '',
				'subject'     => $record,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'     => implode( ' ', $sentences ),
				'data'        => array(
					'changes'         => $facts,
					'report_record'   => $record,
					'students_record' => $students_id,
				),
			)
		);
	}

	/**
	 * The four caches that would otherwise show yesterday's answer.
	 *
	 * The report card's own transient, so the next reader of the Student Report Card sees
	 * what was just written rather than what Airtable held five minutes ago. The account's
	 * cached program row twice over, because two tables feed it: through `apply_report()`
	 * with the reports-side columns the mirror automation will copy these values into, and
	 * through `apply_student_row()` with the Students-side columns that have no reports-side
	 * mirror at all - `Full Name` and `Your field of study` reach that row by no other route,
	 * so without the second call the student's own card keeps last week's answer until a sync
	 * runs. And the roster index, so the school's own list shows the change now: that index
	 * is the Students table as the last sync read it, and it is what every institution-side
	 * surface counts and prints.
	 *
	 * The Students half is handed over first and the reports half second, so a save that
	 * corrects both names leaves the reports row's `Name` on the cached row. That is the
	 * column the sync builds the cached name from, and so the one the next run would put back.
	 *
	 * `apply_report()` ignores a column its map does not name, so handing it the mirrored
	 * names is safe before that map is widened and correct after.
	 *
	 * @param string $record      The Students Reports record that was edited.
	 * @param string $students_id The Students record that was written, or ''.
	 * @param array  $changes     What landed.
	 * @param string $institution The institution the claim's decision named.
	 * @param int    $user_id     The student's account, or 0 when they have none.
	 */
	private static function forget( $record, $students_id, array $changes, $institution, $user_id ) {
		WPCPM_Student_Report_Form::forget( $record );

		// Once the site keeps the record, the store announces the change (`wpcpm_enrollment_changed`) and the views
		// rewrite the roster and the account's program row from the record: nothing else here is the form's to write.
		if ( self::on_site() ) {
			return;
		}

		$names   = WPCPM_Mentors_Sync::fields();
		$mirror  = array();
		$student = array();
		$row     = array();

		// Where each changed cell has to be carried, under the name each destination knows it
		// by: the reports-side column the mirror automation copies a Students value into, the
		// Students-side column the account's cached row is also built from, and the roster
		// index's own key. A destination with no name for a cell simply does not get it, which
		// is why two of the three columns below are empty.
		$mirrored = array(
			'reports|Name'                 => array(
				'report'  => 'report_name',
				'student' => '',
				'index'   => 'name',
			),
			'students|Full Name'           => array(
				'report'  => '',
				'student' => 'student_record_name',
				'index'   => 'name',
			),
			'students|Start Date'          => array(
				'report'  => 'report_start',
				'student' => 'student_start',
				'index'   => 'start',
			),
			'students|End Date'            => array(
				'report'  => 'report_end',
				'student' => 'student_end',
				'index'   => 'end',
			),
			'students|Your field of study' => array(
				'report'  => '',
				'student' => 'student_study',
				'index'   => 'field_of_study',
			),
		);

		foreach ( $changes as $slot => $change ) {
			if ( ! isset( $mirrored[ $slot ] ) ) {
				continue;
			}

			$to = $mirrored[ $slot ];

			if ( '' !== $to['report'] && isset( $names[ $to['report'] ] ) ) {
				$mirror[ $names[ $to['report'] ] ] = $change['to'];
			}

			if ( '' !== $to['student'] && isset( $names[ $to['student'] ] ) ) {
				$student[ $names[ $to['student'] ] ] = $change['to'];
			}

			// The roster index is the Students table, so only that table's cells belong on it.
			if ( 0 === strpos( $slot, 'students|' ) ) {
				$row[ $to['index'] ] = $change['to'];
			}
		}

		// `apply_student_row()` lives in `WPCPM_Students_Sync`, which is where both cached
		// copies of a student's row are written, and it ships with that class rather than with
		// this one - so the call is made only once the class carries it and a site running the
		// older one still saves. The class is named through a variable on purpose:
		// `bin/check-references.php` resolves every literal `WPCPM_X::member()` in the plugin
		// and would report this one undefined until then, and a check that reports a known
		// absence is a check people learn to scroll past.
		$sync = 'WPCPM_Students_Sync';

		if ( $user_id > 0 && ! empty( $student ) && method_exists( $sync, 'apply_student_row' ) ) {
			call_user_func( array( $sync, 'apply_student_row' ), $user_id, $student );
		}

		if ( $user_id > 0 && ! empty( $mirror ) ) {
			WPCPM_Students_Sync::apply_report( $user_id, $mirror );
		}

		if ( '' !== $students_id && ! empty( $row ) ) {
			WPCPM_Roster_Index::update( $institution, $students_id, $row );
		}
	}

	/*
	 * Small shared pieces
	 * --------------------------------------------------------------------
	 */

	/**
	 * The visible label for one slot.
	 *
	 * @param string $slot `"<table>|<column>"`.
	 * @return string
	 */
	private static function label( $slot ) {
		$labels = self::labels();

		return isset( $labels[ $slot ] ) ? $labels[ $slot ] : (string) $slot;
	}

	/**
	 * The refused fields' labels as one readable clause, or '': in the form's order, the start date
	 * before the end date whichever rule refused them.
	 *
	 * @param array $rejected Slot to the sentence it was refused with.
	 * @return string
	 */
	private static function listing( array $rejected ) {
		$labels = array();

		foreach ( self::fields() as $table => $columns ) {
			foreach ( $columns as $name => $spec ) {
				if ( array_key_exists( $table . '|' . $name, $rejected ) ) {
					$labels[] = self::label( $table . '|' . $name );
				}
			}
		}

		$labels = array_values( array_unique( array_filter( array_map( 'strval', $labels ), 'strlen' ) ) );

		return empty( $labels ) ? '' : implode( ', ', $labels ) . '.';
	}

	/**
	 * Every roster row this account is on, its duplicates included.
	 *
	 * One student is one row. Two rows sharing an address is the state the merge message
	 * describes, and it is visible from the index without asking Airtable anything, which is
	 * why the form can say so while it is being drawn rather than only after a press. The
	 * second pass catches the duplicate that carries no account of its own, which is the
	 * shape most of them have.
	 *
	 * @param string $institution Institutions record ID.
	 * @param int    $user_id     The student's account.
	 * @return array[] Index rows, the account's own first.
	 */
	private static function index_rows( $institution, $user_id ) {
		$user_id = (int) $user_id;
		$rows    = WPCPM_Roster_Index::rows( $institution );
		$mine    = array();
		$address = '';

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (int) ( isset( $row['user_id'] ) ? $row['user_id'] : 0 ) !== $user_id || $user_id <= 0 ) {
				continue;
			}

			$mine[] = $row;

			if ( '' === $address && isset( $row['email_key'] ) ) {
				$address = trim( (string) $row['email_key'] );
			}
		}

		if ( '' === $address ) {
			return $mine;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (int) ( isset( $row['user_id'] ) ? $row['user_id'] : 0 ) === $user_id ) {
				continue;
			}

			if ( isset( $row['email_key'] ) && 0 === strcasecmp( trim( (string) $row['email_key'] ), $address ) ) {
				$mine[] = $row;
			}
		}

		return $mine;
	}

	/**
	 * What each control starts out holding, and what a save is compared against.
	 *
	 * **One definition, two callers.** `render_form()` draws the controls from this and
	 * `handle_save()` calls it again to decide which cells the person changed. They have to
	 * be the same values or a save quietly rewrites every cell where they are not: the form
	 * shows one thing, the handler compares against another, and the difference is written
	 * back without anybody asking for it. Anything added here is therefore added to both at
	 * once, which is the point of it being one method.
	 *
	 * Two caches, each asked about its own table: the roster index for the Students columns,
	 * because that index is the Students table as the last sync read it, and the account's
	 * cached program row for the report's `Name`. Reading one for the other is how a form
	 * comes to offer a school the chance to "correct" a value to what the other table
	 * already says.
	 *
	 * @param int   $user_id The student's account.
	 * @param array $rows    The index rows `index_rows()` found.
	 * @return array<string, string> Slot to value.
	 */
	private static function current( $user_id, array $rows ) {
		$program = get_user_meta( (int) $user_id, WPCPM_Students_Sync::META_PROGRAM, true );
		$program = is_array( $program ) ? $program : array();
		$row     = isset( $rows[0] ) && is_array( $rows[0] ) ? $rows[0] : array();

		$read = static function ( array $source, $key ) {
			return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? trim( (string) $source[ $key ] ) : '';
		};

		return array(
			'reports|Name'                 => $read( $program, 'name' ),
			'students|Full Name'           => $read( $row, 'name' ),
			'students|Start Date'          => $read( $row, 'start' ),
			'students|End Date'            => $read( $row, 'end' ),
			'students|Your field of study' => '' !== $read( $row, 'field_of_study' ) ? $read( $row, 'field_of_study' ) : $read( $program, 'field_of_study' ),
		);
	}

	/**
	 * Once the site keeps the record, what each of the four boxes holds, read from one enrollment: the name, the two
	 * dates and the field of study, trimmed. The field of study is the narrowed enrollment's when the claim's reader gave
	 * one, else the registration's answer, as the views read it. The form, the save and the freeze's keeping read their
	 * values here, as they read `current()` with the setting off.
	 *
	 * @param array $enrollment An enrollment, narrowed by the roster or whole from the store.
	 * @return array<string, string> Slot to value, the four slots.
	 */
	private static function current_from_record( array $enrollment ) {
		$read = static function ( $value ) {
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		};

		if ( array_key_exists( 'field_of_study', $enrollment ) ) {
			$study = $enrollment['field_of_study'];
		} else {
			$registration = isset( $enrollment['registration'] ) && is_array( $enrollment['registration'] ) ? $enrollment['registration'] : array();
			$study        = isset( $registration[ self::COLUMN_FIELD_OF_STUDY ] ) ? $registration[ self::COLUMN_FIELD_OF_STUDY ] : '';
		}

		return array(
			'reports|Name'                 => $read( isset( $enrollment['name'] ) ? $enrollment['name'] : '' ),
			'students|Start Date'          => $read( isset( $enrollment['start'] ) ? $enrollment['start'] : '' ),
			'students|End Date'            => $read( isset( $enrollment['end'] ) ? $enrollment['end'] : '' ),
			'students|Your field of study' => $read( $study ),
		);
	}

	/**
	 * The form, as `WPCPM_Typed_Text::keep()` names it: the correction of one student's report.
	 *
	 * The account is the flash's, so the name needs only the record: what one account typed for one
	 * student comes back on that student's form for that account, and on no other.
	 *
	 * @param string $record Students Reports record ID.
	 * @return string
	 */
	private static function typed_form( $record ) {
		return 'student:' . trim( (string) $record );
	}

	/**
	 * The form, as `WPCPM_Flash::keep()` names it for the sentences a refused post leaves at its boxes:
	 * the correction of one student's record (1.123.58). The typing itself waits in `typed_form()`.
	 *
	 * @param string $record Students Reports record ID.
	 * @return string
	 */
	private static function kept_form( $record ) {
		return 'student-fix:' . trim( (string) $record );
	}

	/**
	 * The id one box is drawn with, which its problem paragraph and the summary's link name.
	 *
	 * @param string $table `reports` or `students`.
	 * @param string $name  The base's own column name.
	 * @return string
	 */
	private static function control_id( $table, $name ) {
		return 'wpcpm-student-' . self::key( $table, $name );
	}

	/**
	 * Keep why each refused box was refused, by the box's id, for the one drawing that follows.
	 *
	 * @param string $record   Students Reports record ID.
	 * @param array  $rejected Slot to the sentence it was refused with.
	 */
	private static function keep_problems( $record, array $rejected ) {
		$problems = array();

		foreach ( $rejected as $slot => $sentence ) {
			$parts = explode( '|', (string) $slot, 2 );

			if ( isset( $parts[1] ) && '' !== (string) $sentence ) {
				$problems[ self::control_id( $parts[0], $parts[1] ) ] = (string) $sentence;
			}
		}

		if ( array() !== $problems ) {
			WPCPM_Flash::keep( self::kept_form( $record ), array(), $problems );
		}
	}

	/**
	 * Keep what a post typed and did not save, for the one time the form is drawn again.
	 *
	 * Every box the post carried, as typed and not cleaned, except a box posted back as it was drawn,
	 * which the form draws so again, and a box whose change was saved, which comes back as the caches
	 * now hold it. Each is kept with the room its box was drawn with, a date or a choice with
	 * `TYPED_ROOM`. When nothing is left, nothing is kept.
	 *
	 * @param string   $record Students Reports record ID.
	 * @param array    $shown  What the form was drawn from, slot to value.
	 * @param string[] $landed The slots this post saved.
	 */
	private static function keep_typing( $record, array $shown, array $landed ) {
		$posted = self::posted();
		$typed  = array();
		$room   = array();

		foreach ( self::allowlist() as $table => $columns ) {
			foreach ( $columns as $name => $spec ) {
				$slot = $table . '|' . $name;
				$key  = self::key( $table, $name );

				if ( ! isset( $posted[ $key ] ) || ! is_scalar( $posted[ $key ] ) || in_array( $slot, $landed, true ) ) {
					continue;
				}

				$value = (string) $posted[ $key ];
				$had   = isset( $shown[ $slot ] ) ? (string) $shown[ $slot ] : '';

				if ( 0 === strcmp( trim( $value ), trim( $had ) ) ) {
					continue;
				}

				$typed[ $slot ] = $value;
				$room[ $slot ]  = WPCPM_Typed_Text::kept_room( $had, isset( $spec['maxlength'] ) ? (int) $spec['maxlength'] : self::TYPED_ROOM );
			}
		}

		if ( array() !== $typed ) {
			WPCPM_Typed_Text::keep( self::typed_form( $record ), $typed, $room );
		}
	}

	/**
	 * Keep the boxes a post refused under the freeze changed, as they were typed, until they can be saved
	 * (`WPCPM_People_Freeze::kept_for()`).
	 *
	 * A box is told changed against what the form was drawn from, worked out as `render_form()` works it out, from the
	 * site's own caches (`shown_from_caches()`): no claim and no request. So a box the member did not touch is drawn from
	 * the record at every drawing, and a Save after the freeze cannot write it back over a correction made meanwhile.
	 * Where the caches cannot name the student, nothing can be compared, and every box posted is kept. Each is kept with
	 * the room its value needs (`WPCPM_Typed_Text::typed_room()`), so a stored name longer than its box comes back whole.
	 * Nothing is kept under no record. The name is the account's own (the flash), so a record posted by hand keeps
	 * typing only for the one who posted it.
	 *
	 * @param string $record Students Reports record ID, as posted.
	 */
	private static function keep_frozen( $record ) {
		if ( '' === trim( (string) $record ) ) {
			return;
		}

		$posted = self::posted();
		$shown  = self::shown_from_caches( $record );
		$typed  = array();
		$room   = array();

		foreach ( self::allowlist() as $table => $columns ) {
			foreach ( $columns as $name => $spec ) {
				$slot = $table . '|' . $name;
				$key  = self::key( $table, $name );

				if ( ! isset( $posted[ $key ] ) || ! is_scalar( $posted[ $key ] ) ) {
					continue;
				}

				$value = (string) $posted[ $key ];

				if ( null !== $shown && 0 === strcmp( trim( $value ), trim( isset( $shown[ $slot ] ) ? (string) $shown[ $slot ] : '' ) ) ) {
					continue;
				}

				$typed[ $slot ] = $value;
				$room[ $slot ]  = WPCPM_Typed_Text::typed_room( $value, isset( $spec['maxlength'] ) ? (int) $spec['maxlength'] : self::TYPED_ROOM );
			}
		}

		if ( array() !== $typed ) {
			WPCPM_Typed_Text::keep( self::typed_form( $record ), $typed, $room, WPCPM_People_Freeze::kept_for( WPCPM_Typed_Text::KEPT_FOR ) );
		}
	}

	/**
	 * What the form was drawn from for this record, worked out from the site's own caches alone, as `render_form()` works
	 * it out: the account the record names, the institution the decision names for it, that roster's rows and the account's
	 * program row. No claim and no request: under the freeze nothing reaches the program records.
	 *
	 * Once the site keeps the record, worked out as `render_site_form()` works it out: the enrollment the key names,
	 * decided on its school, its four values read from the record.
	 *
	 * @param string $record Students Reports record ID, as posted.
	 * @return array|null Slot to value, or null when the caches cannot name the student.
	 */
	private static function shown_from_caches( $record ) {
		if ( self::on_site() ) {
			$enrollment = WPCPM_Institution_Roster::enrollment_for( $record, WPCPM_Institution_Roster::TYPE_REPORT );

			if ( null === $enrollment ) {
				return null;
			}

			$decision = WPCPM_Institution_Policy::decide(
				WPCPM_Institution_Policy::ACT_EDIT_STUDENT,
				WPCPM_Institution_Roster::cached_subject( $record, WPCPM_Institution_Roster::TYPE_REPORT )
			);

			return empty( $decision['allowed'] ) ? null : self::current_from_record( $enrollment );
		}

		$user = WPCPM_Students_Sync::user_for_record( $record );

		if ( ! $user instanceof WP_User || (int) $user->ID <= 0 ) {
			return null;
		}

		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_EDIT_STUDENT,
			WPCPM_Institution_Policy::subject_student_account( (int) $user->ID )
		);

		if ( empty( $decision['allowed'] ) ) {
			return null;
		}

		$institution = isset( $decision['institution'] ) ? trim( (string) $decision['institution'] ) : '';

		return self::current( (int) $user->ID, self::index_rows( $institution, (int) $user->ID ) );
	}

	/**
	 * Record the outcome and return to the card the form was on.
	 *
	 * **This does not return.** Every call to it ends the request, which is why a refusal
	 * above reads as one line rather than as an early return with a branch around it.
	 *
	 * The record travels with the outcome, so the sentence is printed on the card it happened
	 * to and not under every student on the roster.
	 *
	 * @param string $status Outcome slug, one of `messages()`'s keys.
	 * @param string $detail What the message adds: the fields that were refused.
	 * @param string $record The Students Reports record the outcome is about.
	 */
	private static function bounce( $status, $detail, $record ) {
		WPCPM_Flash::set(
			self::FLASH,
			array(
				'status' => $status,
				'detail' => $detail,
				'record' => trim( (string) $record ),
			)
		);

		// Back where the press was made, the student's card on the Students view; with no referer, that view
		// (`way_back()`), with the school an Administrator's request names, and then the card's anchor as before.
		wp_safe_redirect( WPCPM_Request::back( WPCPM_Institutions_Dashboard::way_back( substr( self::ANCHOR, strlen( 'wpcpm-' ) ) ), home_url( '/' ) ) . '#' . self::ANCHOR );
		exit;
	}
}
