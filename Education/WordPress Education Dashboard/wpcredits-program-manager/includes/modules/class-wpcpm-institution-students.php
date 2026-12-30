<?php
/**
 * Institutions module - graduate and withdraw, and the three guards on that one write.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The status changes a school may make for itself, and what stops every other one.
 *
 * This is the module's one write that nobody can take back. Every other institution-side write
 * corrects a cell somebody can correct again; this one moves `Status` on the Students table, and
 * the base answers a status change with mail. `Certificate notice after graduation` and
 * `Dropped out notice` are Airtable automations that reach the student directly, and the audit
 * log cannot see them: a row here saying the site wrote a value is not evidence of what the
 * student received. So this class is three guards and a single `update_records()` call.
 *
 * **Guard 1: one state or two, and they are the whole list.** `states()` offers `Dropped out`,
 * and `Graduate` beside it only while `graduation_offered()` says so, which by default it does
 * not: Administrators record graduations in the program records. `Paused` and
 * `Pending graduation` are tracked statuses since decision 21, so the first design's reason for
 * leaving them out - a student moved to either lost their role at the next sync - no longer
 * holds. They stay out because pausing a student and holding them at pending graduation are the
 * program's calls about its own process, not a school's. The handler matches the posted state
 * against `states()` before anything reaches the network, so a POST naming any status the list
 * does not hold spends no request and writes nothing.
 *
 * **Guard 2: the row is read live and has to agree, in `WPCPM_Mentor_Checker_Runner::promote()`'s
 * shape.** `claim()` returns the Students row as the base holds it now, `check()` reads its
 * `Status` and answers one of four ways: already the target, leave it alone; `Paused`, refuse and
 * say why; not a tracked active status, refuse and name what the row says; otherwise write. The
 * re-read is the point. The roster index a school presses the button from is the Students table
 * as the last sync read it, and between that sync and the press a program manager, a form
 * submission or one of the base's forty automations may have moved the row.
 *
 * **Why `Paused` refuses by name.** The automation that carries a Students status through to the
 * Students Reports row, `wflUYImI8OEvVuc4R`, is restricted to view `viwzSJspvACLnhXom`, and
 * `Paused` is not in that view. A Paused row marked `Graduate` would therefore fire the
 * certificate mail - that automation watches the Students row itself - while the reports row, the
 * student's account and their mentor's list all went on saying Paused. The four rows of one partner
 * institution reading `Paused` on Students and `Not moving forward` on Students Reports are
 * what that gap already produces without anybody pressing anything. The refusal comes out, with
 * its test, on the day the base owner adds `Paused` to the view (open question 4). What a school
 * reads says why in its own terms, that the student would be emailed while the rest of their
 * records went on saying paused, and does not name the view: its ID is here for the Administrator
 * who has to find it in the base.
 *
 * **Guard 3: the confirm names the mail.** `confirm()` names the student, says Airtable will
 * email them and that the mail cannot be recalled, and says the change is logged under the
 * presser's name. There is no un-graduate on a school's screen: a program manager changes it in
 * Airtable, and both the card and every refusal say so out loud rather than leaving a school
 * hunting for a control that was never built.
 *
 * **The Students table and nothing else.** One `update_records()` call, one cell. The reports row
 * is not written here even though it carries a `Status` of its own: one authority per field is
 * the rule the whole module is built on, decision 19 makes the Students table the institution
 * side's authority, and a site that wrote both would be racing the automation for the second one.
 *
 * **Once the site keeps the record** (`WPCPM_People::on_site()`), nothing here asks Airtable anything. The card is
 * drawn from the enrollment the claim's reader answers (`WPCPM_Institution_Roster::enrollment_for()`), and a press moves
 * the enrollment the claim decided on through the record's own writers: Dropped out by
 * `WPCPM_Enrollment_States::move()`, with one of `WPCPM_Enrollment_States::DROPPED_OUT_REASONS` chosen in the card's
 * panel, and Graduated by `WPCPM_Student_Graduation::graduate()`, today. A school moves a student only from Enrolled,
 * which is the store's own rule for the `member` ground, so Paused and Pending graduation are refused as the program's
 * calls rather than by the view's reason, which is Airtable's. The card carries the state it was drawn from, and a press
 * on an enrollment that has moved since is refused before anything is written. Nothing here sends: the move's
 * listeners do. No roster row is written: the roster follows the record (`WPCPM_People_Views` rebuilds it on the move).
 */
final class WPCPM_Institution_Students {

	/** The one change. Nonce keyed to the Students record being moved. */
	const ACTION_CHANGE = 'wpcpm_change_student_status';

	/** Flash channel. Carries the record it is about, so one card prints it and not every card. */
	const FLASH = 'institution_student_status';

	/** The card's anchor, so a press lands back on the card it came from. */
	const ANCHOR = 'wpcpm-student-status';

	/** The posted field naming which of `states()` was pressed. With the setting off nothing else in the form is read. */
	const FIELD_STATE = 'state';

	/** Once the site keeps the record, the posted field naming why a student dropped out. */
	const FIELD_REASON = 'reason';

	/** Once the site keeps the record, the posted field carrying the state the card was drawn from. */
	const FIELD_DRAWN = 'drawn_state';

	/** Once the site keeps the record, the posted field carrying the key of the enrollment the card was drawn for. */
	const FIELD_DRAWN_KEY = 'drawn_enrollment';

	/** The state key for `Graduate`. */
	const STATE_GRADUATED = 'graduated';

	/** The state key for `Dropped out`. */
	const STATE_WITHDRAWN = 'withdrawn';

	/**
	 * The `WPCPM_Mentors_Sync::fields()` key holding the Students table's status column.
	 *
	 * A key rather than the string, for the reason `WPCPM_Institution_Roster::KEY_WITHHELD` is
	 * one: the base's spelling of a column is settled in a single file, and a second copy of it
	 * here is a bug waiting for the day somebody renames the column in only one of them.
	 */
	const KEY_STATUS = 'student_status';

	/**
	 * The status this refuses by name, and the view that is the reason.
	 *
	 * Written out as a literal because it is the base's own value and not a setting: a site that
	 * renamed the choice would be a different base, and the automation named in the class
	 * docblock would have to be re-read anyway.
	 */
	const PAUSED = 'Paused';

	/** The one cell this class writes, in the vocabulary `WPCPM_Institution_Policy::scope()` narrows. */
	const SLOT = 'students|Status';

	/** Outcome: the row already carries the target status, so nothing was written. */
	const OUT_ALREADY = 'status-already';

	/** Outcome: the row says `Paused`, which the mirror automation's view does not hold. */
	const OUT_PAUSED = 'status-paused';

	/** Outcome: the row is not on a tracked active status, so its status is the program's to set. */
	const OUT_UNTRACKED = 'status-untracked';

	/** Outcome, once the site keeps the record: the enrollment is paused or waiting to graduate, which are the program's. */
	const OUT_PROGRAM = 'status-program';

	/** Outcome, once the site keeps the record: the enrollment moved after the card was drawn, so nothing was written. */
	const OUT_CHANGED = 'status-changed';

	/** Outcome, once the site keeps the record: the page was drawn before its card said what it was drawn from, so nothing was written. */
	const OUT_STALE = 'status-stale';

	/** Outcome, once the site keeps the record: recorded as dropped out, with no tutor's address on the record to email. */
	const OUT_WITHDRAWN_NO_TUTOR = 'status-withdrawn-no-tutor';

	/** Outcome, once the site keeps the record: recorded as dropped out, with no contact address on the school's record. */
	const OUT_WITHDRAWN_NO_CONTACTS = 'status-withdrawn-no-contacts';

	/** Outcome, once the site keeps the record: recorded as dropped out, with neither a contact nor a tutor address to email. */
	const OUT_WITHDRAWN_STUDENT_ONLY = 'status-withdrawn-student-only';

	/** Outcome, once the site keeps the record: recorded as graduated, with no mentor on the record to email. */
	const OUT_GRADUATED_NO_MENTOR = 'status-graduated-no-mentor';

	/** Audit kind: a school recorded one of its students as graduated. */
	const KIND_GRADUATED = 'student_graduated';

	/** Audit kind: a school recorded one of its students as dropped out. */
	const KIND_WITHDRAWN = 'student_withdrawn';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_CHANGE, array( __CLASS__, 'handle_change' ) );
	}

	/*
	 * Guard 1: the list
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether the site keeps the record (`WPCPM_People::on_site()`), asked the same way everywhere in this class.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Whether a school may mark one of its own students as graduated.
	 *
	 * **Off, for the time being.** The owner switched the option off on 29 September 2026:
	 * Administrators record graduations in the program records, as before, and a school still marks a
	 * student as dropped out. The `wpcpm_institution_graduation_offered` filter offers it
	 * again, and so would a later release that flips the default.
	 *
	 * Everything below follows this one answer, so nothing has to be touched twice. `states()`
	 * leaves the graduated state out while the answer is no, and `states()` is what the controls
	 * are drawn from, what the handler matches a posted state against before anything reaches the
	 * network, and so the only way to an audit row filed under `KIND_GRADUATED`. While the answer
	 * is no, a graduation posted from an older page is refused with a sentence saying the option
	 * is switched off, and a graduate's card still says the placement is already recorded as
	 * finished, exactly as it does while the option is offered (`blocked_by()`). The label, the
	 * dialog, the sentences and the audit kind keep their graduated entries for the day it is
	 * offered again.
	 *
	 * @return bool
	 */
	public static function graduation_offered() {
		/**
		 * Filter whether a school may mark one of its students as graduated from the Institution
		 * Dashboard.
		 *
		 * @param bool $offered False by default: Administrators record graduations in the program records.
		 */
		return (bool) apply_filters( 'wpcpm_institution_graduation_offered', false );
	}

	/**
	 * The states a school may move one of its own students to, and what each writes.
	 *
	 * **This map is the list, and the list is one or two, by `graduation_offered()`.**
	 * `Dropped out` is always on it, and `Graduate` only while that answers yes. The renderer
	 * draws a control per entry and the handler matches the posted value against the keys, so
	 * nothing outside it has a button to press or a branch to reach, a graduation included while
	 * it is not offered. Adding another entry is a one-line diff here and a failing assertion in
	 * `bin/test-institution-graduate.php` until somebody has decided it belongs.
	 *
	 * Deliberately absent, and the reason is not a technical one:
	 *
	 * - `Paused`. Pausing a student is the program deciding to hold its own process for a
	 *   while, usually for something the school is not party to.
	 * - `Pending graduation`. It means the program has not finished checking the work yet, so a
	 *   school setting it would be a school marking its own homework as marked.
	 *
	 * Both are tracked statuses today (decision 21), which is what makes it worth saying that
	 * their absence is a decision rather than an oversight left over from the first design.
	 *
	 * @return array<string, string> State key to the value written to the Students table.
	 */
	public static function states() {
		$states = self::all_states();

		if ( ! self::graduation_offered() ) {
			unset( $states[ self::STATE_GRADUATED ] );
		}

		return $states;
	}

	/**
	 * Both states and what each writes, whether or not graduating is offered.
	 *
	 * `states()` is this map less what is switched off, so the base's two values are written
	 * once. It is read on its own only to recognize a row, never to draw or accept a change:
	 * `blocked_by()` needs to know a `Graduate` row when there is no graduate control to ask.
	 *
	 * @return array<string, string> State key to the value written to the Students table.
	 */
	private static function all_states() {
		return array(
			self::STATE_GRADUATED => 'Graduate',
			self::STATE_WITHDRAWN => 'Dropped out',
		);
	}

	/**
	 * What each control is called on the card.
	 *
	 * Kept apart from `states()` so that map stays exactly the values written to Airtable and
	 * nothing else: a label added to it would be one more thing to read past when checking what a
	 * school may write.
	 *
	 * @return array<string, string> State key to its visible label.
	 */
	public static function labels() {
		return array(
			self::STATE_GRADUATED => __( 'Mark as graduated', 'wpcredits-program-manager' ),
			self::STATE_WITHDRAWN => __( 'Mark as dropped out', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The audit kind each state files its row under.
	 *
	 * One kind per state rather than one kind carrying the value, because "who graduated our
	 * students" is a question a manager asks of the log directly, and a list filtered by kind
	 * answers it without reading every row's data.
	 *
	 * @return array<string, string> State key to audit kind.
	 */
	public static function kinds() {
		return array(
			self::STATE_GRADUATED => self::KIND_GRADUATED,
			self::STATE_WITHDRAWN => self::KIND_WITHDRAWN,
		);
	}

	/**
	 * The Students table's status column, by the name the base gives it.
	 *
	 * `''` when `WPCPM_Mentors_Sync::fields()` names none, which the handler treats as a refusal
	 * rather than as a column called nothing. `fields()` runs through the `wpcpm_mentors_fields`
	 * filter, so a site can take the key away; a write of `array( '' => 'Graduate' )` would be a
	 * 422 for the whole record at best, and this fails before the request instead.
	 *
	 * Not trimmed. One column in this base really is called `Tutor ` with a trailing space, so a
	 * reader that tidied a column name would be a reader that silently stopped resolving it.
	 *
	 * @return string The column name, or ''.
	 */
	public static function column() {
		$fields = WPCPM_Mentors_Sync::fields();

		return ( isset( $fields[ self::KEY_STATUS ] ) && is_string( $fields[ self::KEY_STATUS ] ) ) ? $fields[ self::KEY_STATUS ] : '';
	}

	/*
	 * Guard 2: the re-read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Whether this change may be written, given what the row says right now.
	 *
	 * **The caller passes the status it read live, never the one the roster index holds.** The
	 * index is the Students table as the last sync read it, and this decision is about what the
	 * base says at the moment of the press. `WPCPM_Mentor_Checker_Runner::promote()` is the shape
	 * being copied, including the order: the target is tested first, so a row that already says
	 * `Graduate` is answered "already, left unchanged" rather than falling through to the source
	 * test and being told it is not on the program.
	 *
	 * `Paused` is tested before the tracked-status test, and that order matters on a site whose
	 * saved `student_statuses` has not been through `WPCPM_Settings::maybe_upgrade()` yet: with
	 * `Paused` missing from the list a paused row would be refused as merely untracked, and the
	 * school would be told to ask a program manager without ever learning that the row is paused
	 * or that the mirror automation is the reason.
	 *
	 * The renderer asks this too, so a control is never drawn for a change the handler is going
	 * to refuse. One predicate, two callers.
	 *
	 * @param string $state  One of `states()`' keys.
	 * @param string $status The `Status` the Students row carries now.
	 * @return array{write: bool, outcome: string, detail: string} `outcome` keys `messages()` and
	 *         `notes()`; `detail` is what the row says, for a sentence that quotes it.
	 */
	public static function check( $state, $status ) {
		$states = self::states();
		$state  = (string) $state;
		$status = trim( (string) $status );

		// Guard 1 again, so this predicate cannot be asked a question with no answer. A caller
		// that reached here with an unknown state gets a refusal rather than a write.
		if ( ! isset( $states[ $state ] ) ) {
			return self::verdict( false, self::OUT_UNTRACKED, $status );
		}

		// Once the site keeps the record, `$status` is the enrollment's state key, and the store's rule is the rule: a
		// school moves a student only from Enrolled. A finished enrollment, the target among them, is already recorded;
		// Paused and Pending graduation are the program's; Waiting for a decision, or no state, is not on the program.
		if ( self::on_site() ) {
			if ( in_array( $status, WPCPM_Enrollment_States::closed_states(), true ) ) {
				return self::verdict( false, self::OUT_ALREADY, $status );
			}

			if ( WPCPM_Enrollment_States::ENROLLED === $status ) {
				return self::verdict( true, 'status-' . $state, $status );
			}

			$program = in_array( $status, array( WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::PENDING ), true );

			return self::verdict( false, $program ? self::OUT_PROGRAM : self::OUT_UNTRACKED, $status );
		}

		if ( 0 === strcmp( $status, $states[ $state ] ) ) {
			return self::verdict( false, self::OUT_ALREADY, $status );
		}

		if ( 0 === strcmp( $status, self::PAUSED ) ) {
			return self::verdict( false, self::OUT_PAUSED, $status );
		}

		// The tracked active statuses, from the settings both syncs build their formulas from, so
		// the roster, the two syncs and this guard cannot disagree about what "on the program"
		// means. A finished status is caught here: `Graduate` cannot be withdrawn and
		// `Dropped out` cannot be graduated from a school's screen, which is the same rule the
		// missing un-graduate control states.
		$active = WPCPM_Mentors_Sync::tracked_statuses()['active'];

		if ( ! in_array( $status, $active, true ) ) {
			return self::verdict( false, self::OUT_UNTRACKED, $status );
		}

		return self::verdict( true, 'status-' . $state, $status );
	}

	/**
	 * The verdict shape, in one place so every branch of `check()` returns the same keys.
	 *
	 * @param bool   $write   Whether the write may happen.
	 * @param string $outcome The slug `messages()` and `notes()` are keyed by.
	 * @param string $status  What the row says now.
	 * @return array{write: bool, outcome: string, detail: string}
	 */
	private static function verdict( $write, $outcome, $status ) {
		return array(
			'write'   => (bool) $write,
			'outcome' => (string) $outcome,
			'detail'  => (string) $status,
		);
	}

	/**
	 * Which single reason to print when no change is offered.
	 *
	 * Built from `check()`'s own answers rather than from a second walk over the statuses,
	 * because a second walk is a second place to get the order wrong. With graduating offered, a
	 * row at `Graduate` answers `already` for one state and `untracked` for the other, and "the
	 * records already say Graduate" is the sentence a school can act on; a paused row answers
	 * `paused` for every state and that sentence outranks everything.
	 *
	 * **A graduate's card reads the same while graduating is not offered.** `check()` is then
	 * asked about withdrawing alone, which a `Graduate` row answers `untracked`, so the one answer
	 * it would have given for the graduated state is added here from the value `all_states()`
	 * holds. The card still says the placement is already recorded as finished, and never tells
	 * a school that its graduate is not on the program.
	 *
	 * @param string[] $outcomes What `check()` answered for each state.
	 * @param string   $status   What the roster row says.
	 * @return string One outcome slug.
	 */
	private static function blocked_by( array $outcomes, $status ) {
		if ( in_array( self::OUT_PAUSED, $outcomes, true ) ) {
			return self::OUT_PAUSED;
		}

		if ( in_array( self::OUT_PROGRAM, $outcomes, true ) ) {
			return self::OUT_PROGRAM;
		}

		// Compared as `check()` compares, trimmed and exact, so the two readings of a `Graduate`
		// row cannot drift apart; once the site keeps the record, the state key.
		$graduated = self::on_site() ? WPCPM_Enrollment_States::GRADUATED : self::all_states()[ self::STATE_GRADUATED ];
		$graduate  = 0 === strcmp( trim( (string) $status ), $graduated );

		if ( $graduate || in_array( self::OUT_ALREADY, $outcomes, true ) ) {
			return self::OUT_ALREADY;
		}

		return self::OUT_UNTRACKED;
	}

	/*
	 * Guard 3: what the press says it will do
	 * --------------------------------------------------------------------
	 */

	/**
	 * What the confirm dialog asks, naming the student and the mail.
	 *
	 * **The mail is the whole reason there is a dialog.** Marking a student changes one cell here
	 * and sends them a letter from the program that nobody can recall, so the sentence names the
	 * student it is about, says the mail is going out, and says the change is logged under the
	 * presser's name. It also says there is no undo on this screen, because the moment somebody
	 * presses this by mistake the next thing they will do is look for the control that puts it
	 * back, and there is not one.
	 *
	 * "them" rather than "her" or "him": the program's records hold no pronoun, and a dialog that
	 * guessed one would be wrong for somebody on every roster.
	 *
	 * Once the site keeps the record, the question says what the site sends, since the site is what sends it, and names
	 * only who it emails: the institution's contacts, the tutor and the mentor are named only when the records hold an
	 * address the notice will reach (`copies()`).
	 *
	 * @param string $state  One of `states()`' keys.
	 * @param string $name   The student's name as the card knows it.
	 * @param array  $copies Once the site keeps the record, who else is emailed, as `copies()` answers; missing is nobody.
	 * @return string The dialog text, or '' for a state that is neither of the two.
	 */
	public static function confirm( $state, $name, array $copies = array() ) {
		$name = trim( (string) $name );
		$name = '' !== $name ? $name : __( 'this student', 'wpcredits-program-manager' );

		if ( self::on_site() && self::STATE_GRADUATED === $state && empty( $copies['mentor'] ) ) {
			return sprintf(
				/* translators: %s: the student's name. */
				__( 'Mark %s as graduated? The site emails them their certificate notice now, and the email cannot be recalled. The change is logged under your name.', 'wpcredits-program-manager' ),
				$name
			);
		}

		if ( self::on_site() && self::STATE_GRADUATED === $state ) {
			return sprintf(
				/* translators: %s: the student's name. */
				__( 'Mark %s as graduated? The site emails them their certificate notice now, with their mentor in copy, and the email cannot be recalled. The change is logged under your name.', 'wpcredits-program-manager' ),
				$name
			);
		}

		if ( self::on_site() && self::STATE_WITHDRAWN === $state ) {
			$contacts = ! empty( $copies['contacts'] );
			$tutor    = ! empty( $copies['tutor'] );

			if ( $contacts && $tutor ) {
				return sprintf(
					/* translators: %s: the student's name. */
					__( 'Mark %s as dropped out? The site emails the student, the institution\'s contacts and the tutor now, and the email cannot be recalled. The change is logged under your name.', 'wpcredits-program-manager' ),
					$name
				);
			}

			if ( $contacts ) {
				return sprintf(
					/* translators: %s: the student's name. */
					__( 'Mark %s as dropped out? The site emails the student and the institution\'s contacts now, and the email cannot be recalled. The change is logged under your name.', 'wpcredits-program-manager' ),
					$name
				);
			}

			if ( $tutor ) {
				return sprintf(
					/* translators: %s: the student's name. */
					__( 'Mark %s as dropped out? The site emails the student and the tutor now, and the email cannot be recalled. The change is logged under your name.', 'wpcredits-program-manager' ),
					$name
				);
			}

			return sprintf(
				/* translators: %s: the student's name. */
				__( 'Mark %s as dropped out? The site emails the student now, and the email cannot be recalled. The change is logged under your name.', 'wpcredits-program-manager' ),
				$name
			);
		}

		if ( self::STATE_GRADUATED === $state ) {
			return sprintf(
				/* translators: %s: the student's name. */
				__( 'Mark %s as graduated? The program records will email them a certificate notice that cannot be recalled, and the change is logged under your name. There is no un-graduate on this screen: an Administrator changes it back in the program records.', 'wpcredits-program-manager' ),
				$name
			);
		}

		if ( self::STATE_WITHDRAWN === $state ) {
			return sprintf(
				/* translators: %s: the student's name. */
				__( 'Mark %s as dropped out? The program records will email them a notice that cannot be recalled, and the change is logged under your name. There is no undo on this screen: an Administrator changes it back in the program records.', 'wpcredits-program-manager' ),
				$name
			);
		}

		return '';
	}

	/*
	 * The card
	 * --------------------------------------------------------------------
	 */

	/**
	 * The withdraw control for one student, and the graduate one while `graduation_offered()`
	 * says so, drawn inside the student card.
	 *
	 * Nothing at all when the decision refuses, which is the module's first call pattern: the
	 * card the reader came from is the answer, and a refused reader is not shown a disabled
	 * control telling them what they may not do.
	 *
	 * No Airtable read happens here. The status the controls are decided from is the roster
	 * index's, because that index is the Students table as the last sync read it, so drawing a
	 * roster of forty cards costs no requests. The index can be a day behind, which is exactly
	 * why `handle_change()` asks `check()` again against the live row: this is a card, not a
	 * fence.
	 *
	 * Once the site keeps the record, the card is drawn from the enrollment the claim's reader answers for the key
	 * (`WPCPM_Institution_Roster::enrollment_for()`), the one `handle_change()`'s claim decides on, so a Students ID two
	 * enrollments share draws the enrollment the press would move. A key no live enrollment holds draws nothing.
	 *
	 * @param string $record  The student's Students record ID; once the site keeps the record, an enrollment key.
	 * @param array  $context {
	 *     What the card already knows.
	 *
	 *     @type string $name The student's display name, for the confirm dialog.
	 * }
	 */
	public static function render_form( $record, array $context ) {
		$record = trim( (string) $record );
		$site   = self::on_site();

		// A row with no Students record has nothing to key the nonce to and nothing to claim.
		// The card already says the program's records are incomplete for this student. Once the site keeps the record,
		// the key is taken only as an enrollment key: a Students ID, a Students Reports ID or a key the site made.
		if ( $site ? ! WPCPM_People_Keys::is_enrollment_key( $record ) : ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			return;
		}

		// The same cheap decision `claim()` makes as its own step 2, asked through the same
		// method, so a control cannot be drawn that the handler's first step would refuse.
		$decision = WPCPM_Institution_Policy::decide(
			WPCPM_Institution_Policy::ACT_CHANGE_STATUS,
			WPCPM_Institution_Roster::cached_subject( $record, WPCPM_Institution_Roster::TYPE_STUDENT )
		);

		if ( empty( $decision['allowed'] ) ) {
			return;
		}

		// `fields` is null for every ground this module ships, so this narrows nothing today. It
		// is here for the reason every other renderer in the module has it: a field-scoped ground
		// added later has to narrow every surface without one of them being edited, and the one
		// that was not is the one that leaks.
		if ( empty( WPCPM_Institution_Policy::scope( $decision, array( self::SLOT => true ) ) ) ) {
			return;
		}

		$drawn_for = array();

		if ( $site ) {
			// The enrollment the press would move, whose state and key the card carries back as what it was drawn from. A
			// key no live enrollment holds draws nothing.
			$enrollment = WPCPM_Institution_Roster::enrollment_for( $record, WPCPM_Institution_Roster::TYPE_STUDENT );

			if ( null === $enrollment ) {
				return;
			}

			$status = isset( $enrollment['state'] ) && is_string( $enrollment['state'] ) ? trim( $enrollment['state'] ) : '';
			$name   = self::name( $context, array( 'name' => isset( $enrollment['name'] ) ? $enrollment['name'] : '' ) );
			// Who else the site emails, so each question names only them.
			$drawn_for = array( 'key' => isset( $enrollment['key'] ) && is_string( $enrollment['key'] ) ? $enrollment['key'] : '' ) + self::copies( $enrollment );
		} else {
			// **Not a value from the caller.** The handler files its audit row under the institution
			// the DECISION names and reads the roster of that institution; this draws from the same
			// one, so the status the button was decided from and the status the handler compares
			// against are the same table's.
			$institution = isset( $decision['institution'] ) ? trim( (string) $decision['institution'] ) : '';
			$row         = self::index_row( $institution, $record );
			$status      = isset( $row['status'] ) ? trim( (string) $row['status'] ) : '';
			$name        = self::name( $context, $row );
		}

		$offered  = array();
		$outcomes = array();

		foreach ( self::states() as $state => $target ) {
			$verdict = self::check( $state, $status );

			if ( ! empty( $verdict['write'] ) ) {
				$offered[] = $state;
			}

			$outcomes[] = $verdict['outcome'];
		}

		// Everything above is asked once: who may see the controls, the status they are decided from and which states are
		// offered. The card is drawn with the shared parts.
		self::render_card_parts( $record, $offered, $outcomes, $status, $name, $drawn_for );
	}

	/**
	 * The card on the shared parts (Institution Dashboard, design 6.1): its own card fold, "Finishing this placement", under
	 * today's anchor, then the outcome of the last press in today's markup, and either today's sentence saying why nothing is
	 * offered or the lede, one Decide row and the way back to the program contact. In the row, Mark as graduated is primary
	 * (only while `graduation_offered()` says so) and Mark as dropped out is danger, each its own form that posts at once
	 * with today's browser question, the same fields and the same nonce (`nonce_action()`, `render_hidden()`).
	 *
	 * Once the site keeps the record, each form also carries the state the card was drawn from and the key of the
	 * enrollment it was drawn for, each question names only who the site emails, and Mark as dropped out opens a panel
	 * that asks the reason, one of `WPCPM_Enrollment_States::DROPPED_OUT_REASONS` as stored, before its own button posts.
	 *
	 * @param string   $record   The student's Students record ID.
	 * @param string[] $offered  The states offered, as `render_form()` worked them out.
	 * @param string[] $outcomes What `check()` answered for each state.
	 * @param string   $status   What the roster row says; once the site keeps the record, the enrollment's state.
	 * @param string   $name     The student's name, for the browser question.
	 * @param array    $drawn_for Once the site keeps the record, the enrollment the card is drawn for: `key`, and `tutor`
	 *                            and `mentor` as `copies()` answers them. Empty with the setting off.
	 */
	private static function render_card_parts( $record, array $offered, array $outcomes, $status, $name, array $drawn_for = array() ) {
		$labels  = self::labels();
		$message = self::message_html( $record );
		// Closed over its buttons, which email the student and cannot be undone from here, and its row names them (owner, 30
		// December 2026); open where it holds something to read: why nothing is offered, or what the last press came to.
		$shut = ! empty( $offered ) && '' === $message;

		WPCPM_Dashboard_Card::open(
			array(
				'key'           => 'student-status',
				'title'         => __( 'Finishing this placement', 'wpcredits-program-manager' ),
				'prefix'        => 'wpcpm-',
				'id_on'         => 'section',
				'section_class' => '',
				'open'          => ! $shut,
				'stays_shut'    => $shut,
				'state'         => implode( ', ', array_intersect_key( $labels, array_flip( $offered ) ) ),
			)
		);

		echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().

		if ( empty( $offered ) ) {
			$note = self::note_text( self::blocked_by( $outcomes, $status ), $status );

			if ( '' !== $note ) {
				echo WPCPM_UI::intro( $note ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
			}

			WPCPM_Dashboard_Card::close();

			return;
		}

		$decisions = array();
		$drawn     = self::on_site() ? (string) $status : null;
		$drawn_key = isset( $drawn_for['key'] ) ? (string) $drawn_for['key'] : '';

		foreach ( $offered as $state ) {
			$decision = array(
				'key'        => $state,
				'label'      => isset( $labels[ $state ] ) ? $labels[ $state ] : $state,
				'kind'       => self::STATE_GRADUATED === $state ? 'primary' : 'danger',
				'form_attrs' => array(
					'method'          => 'post',
					'action'          => admin_url( 'admin-post.php' ),
					'data-wpcpm-once' => true,
					'data-wpcpm-busy' => __( 'Saving...', 'wpcredits-program-manager' ),
				),
				'hidden'     => static function () use ( $record, $state, $drawn, $drawn_key ) {
					echo WPCPM_UI::nonce( self::nonce_action( $record, $state ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
					self::render_hidden( $record, $state, $drawn, $drawn_key );
				},
				'confirm'    => self::confirm( $state, $name, $drawn_for ),
			);

			// A decision with fields is an opener in the row and a panel holding the form (`WPCPM_UI::decide()`).
			if ( null !== $drawn && self::STATE_WITHDRAWN === $state ) {
				$decision['fields'] = WPCPM_UI::field(
					array(
						'type'    => 'select',
						'id'      => 'wpcpm-reason-' . $record,
						'name'    => self::FIELD_REASON,
						'label'   => __( 'Reason', 'wpcredits-program-manager' ),
						'need'    => 'required',
						'options' => array( '' => __( 'Choose a reason', 'wpcredits-program-manager' ) ) + array_combine( WPCPM_Enrollment_States::DROPPED_OUT_REASONS, WPCPM_Enrollment_States::DROPPED_OUT_REASONS ),
					)
				);
			}

			$decisions[] = $decision;
		}

		echo WPCPM_UI::intro( self::lede( count( $offered ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		$html = WPCPM_UI::decide(
			array(
				'id'        => 'wpcpm-decide-student-' . $record,
				'decisions' => $decisions,
			)
		);

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::decide() and WPCPM_UI::field(); the hidden inputs in render_hidden().
		echo WPCPM_UI::intro( self::way_back_sentence(), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		WPCPM_Dashboard_Card::close();
	}

	/**
	 * The card's lede: one sentence for one control, so the card never speaks of two while it draws one; while graduating is
	 * not offered, one is all a card can draw. Both branches print it, and once the site keeps the record it says the site
	 * emails the student, since the site is what sends it.
	 *
	 * @param int $offered How many controls the card draws.
	 * @return string
	 */
	private static function lede( $offered ) {
		if ( self::on_site() ) {
			return 1 === (int) $offered
				? __( 'This one is yours to record when a placement ends. The site emails the student straight away, and it cannot be undone from here.', 'wpcredits-program-manager' )
				: __( 'These two are yours to record when a placement ends. Both email the student straight away, and neither can be undone from here.', 'wpcredits-program-manager' );
		}

		return 1 === (int) $offered
			? __( 'This one is yours to record when a placement ends. It sends the student a letter from the program records straight away, and it cannot be undone from here.', 'wpcredits-program-manager' )
			: __( 'These two are yours to record when a placement ends. Both send the student a letter from the program records straight away, and neither can be undone from here.', 'wpcredits-program-manager' );
	}

	/**
	 * The sentence under the controls: nothing here puts a press back, and who does. Both branches print it.
	 *
	 * @return string
	 */
	private static function way_back_sentence() {
		return __( 'Recorded the wrong one? Nothing on this screen puts it back. Tell your program contact, who changes it in the program records.', 'wpcredits-program-manager' );
	}

	/**
	 * One control's nonce action: keyed to the record and the state together, so a token
	 * for graduating one student is neither a token for withdrawing them nor a token for anybody else.
	 *
	 * @param string $record The student's Students record ID.
	 * @param string $state  One of `states()`' keys.
	 * @return string
	 */
	private static function nonce_action( $record, $state ) {
		return self::ACTION_CHANGE . '_' . $record . '_' . $state;
	}

	/**
	 * One control's hidden fields after its nonce: the action, the record and the state, and once the site keeps the
	 * record the state the card was drawn from and the key of the enrollment it was drawn for. The Decide row prints the
	 * nonce with core's name and value and no id (`WPCPM_UI::nonce()`), since its forms share a page.
	 *
	 * @param string      $record    The student's Students record ID; once the site keeps the record, an enrollment key.
	 * @param string      $state     One of `states()`' keys.
	 * @param string|null $drawn     The enrollment's state as the card was drawn from it; null with the setting off.
	 * @param string      $drawn_key The key of the enrollment the card was drawn for; unused with the setting off.
	 */
	private static function render_hidden( $record, $state, $drawn = null, $drawn_key = '' ) {
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_CHANGE ) );
		printf( '<input type="hidden" name="record" value="%s" />', esc_attr( $record ) );

		$fields = null === $drawn ? array( self::FIELD_STATE => $state ) : array(
			self::FIELD_STATE     => $state,
			self::FIELD_DRAWN     => $drawn,
			self::FIELD_DRAWN_KEY => (string) $drawn_key,
		);

		foreach ( $fields as $field => $value ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( $field ), esc_attr( $value ) );
		}
	}

	/**
	 * Why no control is drawn, as the sentence the card prints: the outcome's note, then what the records say where it
	 * quotes them; '' for an outcome with no note.
	 *
	 * @param string $outcome One of the OUT_* slugs.
	 * @param string $status  What the roster row says.
	 * @return string
	 */
	private static function note_text( $outcome, $status ) {
		$notes = self::notes();

		return isset( $notes[ $outcome ] ) ? $notes[ $outcome ] . self::says( $outcome, $status ) : '';
	}

	/**
	 * The clause that quotes what the program records say, or ''.
	 *
	 * Only the two outcomes whose sentence is about a value get one. A row with no status at all
	 * gets nothing quoted rather than an empty pair of words, because "the records say ." reads
	 * as a bug and is one.
	 *
	 * The quote is in the words the roster prints the same status in (`WPCPM_Program::status_words()`),
	 * so a card cannot say "Graduate" under a roster row that says "Graduated". It is the words
	 * only: the outcome was decided on the status as the records spell it. Once the site keeps the record, the status
	 * is the enrollment's state and the words are the state's own (`WPCPM_Enrollment_States::words()`); a state with no
	 * words is quoted not at all.
	 *
	 * @param string $outcome One of the OUT_* slugs.
	 * @param string $status  What the row says, as the records spell it; once the site keeps the record, a state key.
	 * @return string
	 */
	private static function says( $outcome, $status ) {
		$status = trim( (string) $status );

		if ( '' === $status || ! in_array( $outcome, array( self::OUT_ALREADY, self::OUT_UNTRACKED ), true ) ) {
			return '';
		}

		$words = self::on_site() ? WPCPM_Enrollment_States::words( $status ) : WPCPM_Program::status_words( $status );

		if ( self::on_site() && '' === $words ) {
			return '';
		}

		return ' ' . sprintf(
			/* translators: %s: the status stored in the program records, in the words the roster shows it in. */
			__( 'They say: %s.', 'wpcredits-program-manager' ),
			$words
		);
	}

	/**
	 * The student's name, from the card first and the roster row second.
	 *
	 * The card has already resolved a display name across the account, the cached program row and
	 * the index; this takes that answer rather than resolving a fourth one, so the dialog names
	 * the student the way the card above it does. A row with neither is named generically by
	 * `confirm()`, which is better than naming a record ID at somebody.
	 *
	 * @param array $context The caller's context.
	 * @param array $row     The roster index row.
	 * @return string
	 */
	private static function name( array $context, array $row ) {
		$given = isset( $context['name'] ) && is_scalar( $context['name'] ) ? trim( (string) $context['name'] ) : '';

		if ( '' !== $given ) {
			return $given;
		}

		return isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) $row['name'] ) : '';
	}

	/**
	 * One roster index row, or an empty array.
	 *
	 * @param string $institution Institutions record ID.
	 * @param string $record      Students record ID.
	 * @return array
	 */
	private static function index_row( $institution, $record ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			return array();
		}

		$rows = WPCPM_Roster_Index::rows( $institution );

		return ( isset( $rows[ $record ] ) && is_array( $rows[ $record ] ) ) ? $rows[ $record ] : array();
	}

	/**
	 * The outcome of the last press, on the card it happened on, taken once: the dashboards' shared outcome
	 * (`WPCPM_Dashboard_Card::message()`) in today's class: a success is heard politely, a refusal alerts, and either is the focus target assets/js/forms.js moves to on load, as the
	 * Administrator Dashboard draws its outcomes.
	 *
	 * @param string $record The Students record this card is about.
	 * @return string Escaped markup, or '' with nothing to say here.
	 */
	private static function message_html( $record ) {
		$flash   = WPCPM_Flash::take( self::FLASH );
		$outcome = is_array( $flash ) && isset( $flash['outcome'] ) ? sanitize_key( (string) $flash['outcome'] ) : '';
		$detail  = is_array( $flash ) && isset( $flash['detail'] ) ? (string) $flash['detail'] : '';
		$about   = is_array( $flash ) && isset( $flash['record'] ) ? trim( (string) $flash['record'] ) : '';

		// Routing, not authorization: which card prints a sentence, never who may read one.
		if ( '' === $outcome || 0 !== strcmp( trim( (string) $record ), $about ) ) {
			return '';
		}

		$messages = self::messages();

		// A sentence worded by the freeze is empty once the freeze is lifted, and is then not printed at all.
		if ( ! isset( $messages[ $outcome ] ) || '' === $messages[ $outcome ][1] ) {
			return '';
		}

		return WPCPM_Dashboard_Card::message( $messages[ $outcome ][0], $messages[ $outcome ][1] . self::says( $outcome, $detail ), 'wpcpm-institution__status-message' );
	}

	/*
	 * What the outcomes say
	 * --------------------------------------------------------------------
	 */

	/**
	 * The sentence a refused state gets on the card, before anybody presses anything.
	 *
	 * Kept apart from `messages()` because these are read by somebody who has not pressed a
	 * button: "nothing was changed" would be an answer to a question they did not ask. Same keys,
	 * so a test can assert neither map has an outcome the other does not.
	 *
	 * @return array<string, string>
	 */
	public static function notes() {
		return array(
			self::OUT_ALREADY   => __( 'This placement is already recorded as finished, so there is nothing to record here. An Administrator changes it in the program records.', 'wpcredits-program-manager' ),
			self::OUT_PAUSED    => self::paused_sentence(),
			self::OUT_UNTRACKED => __( 'This student is not on the program right now, so how their placement ended is an Administrator\'s to record.', 'wpcredits-program-manager' ),
			self::OUT_PROGRAM   => __( 'This student\'s placement is paused or waiting to graduate, so how it ends is an Administrator\'s to record.', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What each outcome says after a press.
	 *
	 * Every refusal opens by saying what did and did not happen, because the reader has just
	 * pressed a button and cannot see the server. The two successes are separate sentences rather
	 * than one with the value filled in, because "recorded as graduated" and "recorded as dropped
	 * out" are the two things somebody will read to check they pressed the right one. Once the site keeps the record,
	 * the two say what the site sends, since the site is what sends it, and each has other forms for records with no
	 * mentor, or no contact or tutor address, to email, so a sentence names only who is emailed.
	 *
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function messages() {
		$manager = __( 'An Administrator changes it in the program records.', 'wpcredits-program-manager' );
		$site    = self::on_site();

		if ( $site ) {
			$graduated = __( 'Saved. This student is recorded as graduated, and the site emails them their certificate notice, with their mentor in copy. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' );
			$withdrawn = __( 'Saved. This student is recorded as dropped out, and the site emails them, the institution\'s contacts and their tutor. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' );
		} else {
			$graduated = __( 'Saved. This student is recorded as graduated, and their certificate notice is on its way from the program records. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' );
			$withdrawn = __( 'Saved. This student is recorded as dropped out, and the program records have sent them their own notice. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' );
		}

		$messages = array(
			'status-' . self::STATE_GRADUATED => array( 'success', $graduated . ' ' . $manager ),
			'status-' . self::STATE_WITHDRAWN => array( 'success', $withdrawn . ' ' . $manager ),
			self::OUT_ALREADY                 => array( 'info', __( 'Nothing was changed: the program records already say this.', 'wpcredits-program-manager' ) ),
			self::OUT_PAUSED                  => array( 'error', __( 'Nothing was changed.', 'wpcredits-program-manager' ) . ' ' . self::paused_sentence() ),
			self::OUT_UNTRACKED               => array( 'error', __( 'Nothing was changed: this student is not on the program right now, so how their placement ended is an Administrator\'s to record.', 'wpcredits-program-manager' ) ),
			self::OUT_PROGRAM                 => array( 'error', __( 'Nothing was changed: this student\'s placement is paused or waiting to graduate, so how it ends is an Administrator\'s to record.', 'wpcredits-program-manager' ) ),
			self::OUT_CHANGED                 => array( 'error', __( 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.', 'wpcredits-program-manager' ) ),
			'status-reason'                   => array( 'error', __( 'Nothing was changed: choose a reason.', 'wpcredits-program-manager' ) ),
			'status-busy'                     => array( 'error', __( 'Nothing was changed: somebody else was changing this student\'s record at that moment. Try again in a minute.', 'wpcredits-program-manager' ) ),
			'status-unknown'                  => array( 'error', __( 'Nothing was changed: that is not a change this screen makes. Graduated and dropped out are the two it records; everything else about a student\'s status is the program\'s.', 'wpcredits-program-manager' ) ),
			'status-graduation-off'           => array( 'error', __( 'Nothing was changed: marking a student as graduated is switched off on this screen for now. Administrators record graduations in the program records.', 'wpcredits-program-manager' ) ),
			'status-refused'                  => array( 'error', WPCPM_Institution_Policy::refusal()->get_error_message() ),
			'status-unreadable'               => array( 'error', __( 'Nothing was changed: the program records could not be read just now, so the site did not write anything it could not check first. Try again in a moment.', 'wpcredits-program-manager' ) ),
			'status-airtable'                 => array( 'error', __( 'Nothing was changed: the program records refused the change. Try again, and tell your program contact if it happens twice.', 'wpcredits-program-manager' ) ),
			'status-no-row'                   => array( 'error', __( 'Nothing was changed: the program records hold no student row to write this to. An Administrator completes the record first.', 'wpcredits-program-manager' ) ),
			'status-column'                   => array( 'error', __( 'Nothing was changed: this site cannot tell which column in the program records holds a student\'s status, so it did not guess. Tell your program contact.', 'wpcredits-program-manager' ) ),
			'status-unfiled'                  => array( 'error', __( 'Nothing was changed: this student\'s row in the program records is not linked to any institution, so there is nothing to record the change against and this screen does not make a change it cannot record. An Administrator links the row first.', 'wpcredits-program-manager' ) ),
			'status-unlogged'                 => array( 'error', __( 'The change reached the program records, but the entry saying who made it could not be written, so it is not in this institution\'s history. Tell your program contact, and do not press this again until they have looked.', 'wpcredits-program-manager' ) ),
			// Filled when it is printed, in the reader's own time; empty once the freeze is lifted. Nothing was typed, so it
			// is the freeze's card line, not the sentence that promises the typing is kept.
			'status-frozen'                   => array( 'error', class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::card_line() : '' ),
		);

		if ( $site ) {
			$messages[ self::OUT_GRADUATED_NO_MENTOR ]    = array( 'success', __( 'Saved. This student is recorded as graduated, and the site emails them their certificate notice. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' ) . ' ' . $manager );
			$messages[ self::OUT_WITHDRAWN_NO_TUTOR ]     = array( 'success', __( 'Saved. This student is recorded as dropped out, and the site emails them and the institution\'s contacts. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' ) . ' ' . $manager );
			$messages[ self::OUT_WITHDRAWN_NO_CONTACTS ]  = array( 'success', __( 'Saved. This student is recorded as dropped out, and the site emails them and their tutor. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' ) . ' ' . $manager );
			$messages[ self::OUT_WITHDRAWN_STUDENT_ONLY ] = array( 'success', __( 'Saved. This student is recorded as dropped out, and the site emails them. It cannot be recalled from here, and neither can the change.', 'wpcredits-program-manager' ) . ' ' . $manager );
			$messages[ self::OUT_STALE ]                  = array( 'error', __( 'The page was out of date, so nothing was saved. Here it is as it is now.', 'wpcredits-program-manager' ) );
		}

		return $messages;
	}

	/**
	 * The paused refusal, written once and printed in two places.
	 *
	 * It gives the school the whole of the reason in its own terms: the student would be emailed
	 * while the rest of their records went on saying paused, and the way out is the program's
	 * contact taking them off pause. A sentence that said only "this student is paused" would
	 * send a school to ask for the pause to be lifted without anybody learning why the page
	 * would not simply write the cell. The view the mirror automation is restricted to is the
	 * technical form of that reason and is the Administrator's to find in the base, so its ID
	 * is in the class docblock and not in what a school reads.
	 *
	 * @return string
	 */
	private static function paused_sentence() {
		return __( 'The program records say this student is paused, so this page cannot record a change for them: they would be emailed while the rest of their records went on saying paused. Ask your contact at the program to take them off pause first.', 'wpcredits-program-manager' );
	}

	/*
	 * The write
	 * --------------------------------------------------------------------
	 */

	/**
	 * Move one student's `Status` on the Students table, and nowhere else.
	 *
	 * The order is the whole of the security. The nonce is first, before the record is used for
	 * anything, because `claim()` makes an HTTP request on this site's Airtable credentials and a
	 * cross-site POST must not be able to cause one. Guard 1 is next, because it is free: a
	 * posted state outside `states()` is refused before a single byte reaches the network. Then
	 * `claim()`, which decides from cache, reads the live Students row and decides again against
	 * the link that row carries. Only then is guard 2 asked, against the row that came back.
	 *
	 * The claim settles two things at once and both are taken from it and from nowhere else:
	 * **which Students record** may be written, and **which institution** the audit row is filed
	 * under.
	 *
	 * Once the site keeps the record, the claim reads the site's own record and settles **which enrollment** is moved.
	 * Before it, a withdrawal's reason must be one of `WPCPM_Enrollment_States::DROPPED_OUT_REASONS` as stored, and the
	 * page must say what it was drawn from: a page that posts no drawn state or no drawn enrollment was drawn before the
	 * card carried them and is answered as out of date, and one that posts something other than a state and an
	 * enrollment key posts nothing this card draws. Neither costs a read. After the claim, a press whose enrollment is
	 * already at the state it asks for is answered that the records already say so: the same press made twice. Then the
	 * enrollment the claim decided on must be the one the page was drawn for, still in the state it was drawn from, or
	 * nothing is written: somebody changed it while the page was open. Then `change_on_site()`.
	 */
	public static function handle_change() {
		// Read to key the token and for nothing else. Whether this record is real, whose it is
		// and whether it may be written are all decided below.
		$record = WPCPM_Request::posted_text( 'record' );
		$state  = WPCPM_Request::posted_key( self::FIELD_STATE );

		check_admin_referer( self::ACTION_CHANGE . '_' . $record . '_' . $state );

		$states = self::states();

		// **Guard 1.** Before `claim()` on purpose: a hand-written POST naming `Paused`,
		// `Pending graduation` or anything else this screen does not offer costs no Airtable
		// request at all, so the guard cannot be turned into a way of making this site fetch. A
		// graduation posted from a page drawn while it was offered is refused here the same way,
		// with a sentence of its own: the school pressed a button it could see, and is told the
		// option is switched off rather than that this screen never made the change.
		if ( ! isset( $states[ $state ] ) ) {
			self::bounce( self::STATE_GRADUATED === $state ? 'status-graduation-off' : 'status-unknown', '', $record );
		}

		// While the record is frozen for the move nothing is read or written, the claim included, which reads the live
		// Students row, and the member is told until when (`WPCPM_People_Freeze::card_line()`). The form posts the
		// state's button, and once the site keeps the record a reason picked from a list, so there is no typing to keep.
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			self::bounce( 'status-frozen', '', $record );
		}

		$site      = self::on_site();
		$reason    = '';
		$drawn     = '';
		$drawn_key = '';
		$column    = '';

		if ( $site ) {
			// The reason as the list stores it, letter for letter: the record files it as given.
			if ( self::STATE_WITHDRAWN === $state ) {
				$reason = WPCPM_Request::posted_text( self::FIELD_REASON );

				if ( ! in_array( $reason, WPCPM_Enrollment_States::DROPPED_OUT_REASONS, true ) ) {
					self::bounce( 'status-reason', '', $record );
				}
			}

			// What the card was drawn from: the enrollment's state and its key. A page drawn before the card carried them
			// posts neither, and is only out of date.
			if ( ! isset( $_POST[ self::FIELD_DRAWN ], $_POST[ self::FIELD_DRAWN_KEY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by check_admin_referer() above.
				self::bounce( self::OUT_STALE, '', $record );
			}

			// A state key and an enrollment key, or nothing this card posts.
			$drawn     = WPCPM_Request::posted_text( self::FIELD_DRAWN );
			$drawn_key = WPCPM_Request::posted_text( self::FIELD_DRAWN_KEY );

			if ( '' === WPCPM_Enrollment_States::words( $drawn ) || ! WPCPM_People_Keys::is_enrollment_key( $drawn_key ) ) {
				self::bounce( 'status-unknown', '', $record );
			}
		} else {
			$column = self::column();

			// Fails closed before the network, for the reason `column()` gives: a write naming no
			// column is a write this class does not make.
			if ( '' === $column ) {
				self::bounce( 'status-column', '', $record );
			}
		}

		$claim = WPCPM_Institution_Roster::claim(
			$record,
			WPCPM_Institution_Policy::ACT_CHANGE_STATUS,
			WPCPM_Institution_Roster::TYPE_STUDENT
		);

		if ( is_wp_error( $claim ) ) {
			// The one refusal is the one refusal, byte for byte. Anything else is the base being
			// unreachable, which is a different sentence: a reader told "that record is not on
			// your roster" because Airtable timed out goes looking for a permissions fault that
			// does not exist.
			self::bounce(
				WPCPM_Institution_Policy::REFUSAL_CODE === $claim->get_error_code() ? 'status-refused' : 'status-unreadable',
				'',
				$record
			);
		}

		$decision = isset( $claim['decision'] ) && is_array( $claim['decision'] ) ? $claim['decision'] : array();
		$fields   = isset( $claim['record']['fields'] ) && is_array( $claim['record']['fields'] ) ? $claim['record']['fields'] : array();

		if ( $site ) {
			// The enrollment the claim decided on, and only that one: a Students ID two enrollments share names the one
			// the claim allowed, never the other.
			$enrollment = isset( $claim['enrollment'] ) && is_array( $claim['enrollment'] ) ? $claim['enrollment'] : array();

			if ( ! isset( $enrollment['key'], $enrollment['state'] ) || ! is_string( $enrollment['key'] ) || '' === $enrollment['key'] ) {
				self::bounce( 'status-no-row', '', $record );
			}
		} else {
			$students_id = self::claimed_students_id( $claim );

			if ( '' === $students_id ) {
				self::bounce( 'status-no-row', '', $record );
			}
		}

		$institution = isset( $decision['institution'] ) ? trim( (string) $decision['institution'] ) : '';

		// Refused before the write, because a change on this path that cannot be logged is one
		// this class does not make - and this one sends the student a letter. The manager ground
		// allows an institution-less subject, so a student whose live row has lost its link would
		// otherwise be graduated with nothing written down at all, and there is nothing honest to
		// put in that row's place: the roster index's answer would be a guess.
		if ( ! WPCPM_Mentors_Sync::is_record_id( $institution ) ) {
			self::bounce( 'status-unfiled', '', $record );
		}

		// The same narrowing the renderer applies, so a field-scoped ground added later closes
		// the handler as well as the card.
		if ( empty( WPCPM_Institution_Policy::scope( $decision, array( self::SLOT => true ) ) ) ) {
			self::bounce( 'status-refused', '', $record );
		}

		if ( $site ) {
			$target = self::STATE_GRADUATED === $state ? WPCPM_Enrollment_States::GRADUATED : WPCPM_Enrollment_States::DROPPED_OUT;

			// The enrollment the page was drawn for is already at the state this press asks for: the same press made
			// twice. Nothing is written, and the card says the records already say so.
			if ( $drawn_key === $enrollment['key'] && $target === $enrollment['state'] ) {
				self::bounce( self::OUT_ALREADY, $enrollment['state'], $record );
			}

			// Moved by somebody else since the page was drawn, or the claim now decides on another enrollment than the one
			// the page was drawn for: nothing is written, and the card drawn next shows the enrollment as it is now.
			if ( $drawn_key !== $enrollment['key'] || $drawn !== $enrollment['state'] ) {
				self::bounce( self::OUT_CHANGED, '', $record );
			}

			$verdict = self::check( $state, $enrollment['state'] );

			if ( empty( $verdict['write'] ) ) {
				self::bounce( $verdict['outcome'], $verdict['detail'], $record );
			}

			self::change_on_site( $record, $state, $enrollment, $decision, $reason, $drawn );
		}

		// **Guard 2**, on the row the claim just read rather than on the roster index the button
		// was drawn from.
		$before  = WPCPM_Airtable::flatten( isset( $fields[ $column ] ) ? $fields[ $column ] : '' );
		$verdict = self::check( $state, $before );

		if ( empty( $verdict['write'] ) ) {
			self::bounce( $verdict['outcome'], $verdict['detail'], $record );
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );

		// One table, one cell. The Students Reports row carries a `Status` of its own and is not
		// written here: decision 19 makes the Students table the institution side's authority,
		// and automation `wflUYImI8OEvVuc4R` is what carries this value across.
		$result = $airtable->update_records(
			$settings['students_table'],
			array(
				array(
					'id'     => $students_id,
					'fields' => array( $column => $states[ $state ] ),
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			self::bounce( 'status-airtable', '', $record );
		}

		$logged = self::log( $students_id, $state, $before, $column, $decision );

		self::forget( $institution, $students_id, $states[ $state ] );

		// The guard above rules out the one refusal this handler can cause, so reaching here
		// means the log itself failed - a post that would not insert. Said out loud rather than
		// swallowed: the change is in the base, the student has been emailed, and "Saved." over a
		// change nobody can be held to is the sentence the log exists to prevent.
		if ( is_wp_error( $logged ) ) {
			self::bounce( 'status-unlogged', '', $record );
		}

		self::bounce( $verdict['outcome'], '', $record );
	}

	/**
	 * The Students record the claim proves, or ''.
	 *
	 * **The identity of what is about to be written.** `claim()` read this row live and allowed the action on the
	 * `Educational Institutions` link that row carries, so this record ID is the only Students record this request
	 * holds an authorization for. Taken from the claim and not from the request, which named the record but proved
	 * nothing.
	 *
	 * @param array $claim What `WPCPM_Institution_Roster::claim()` answered.
	 * @return string
	 */
	private static function claimed_students_id( array $claim ) {
		$students_id = isset( $claim['record']['id'] ) ? trim( (string) $claim['record']['id'] ) : '';

		return WPCPM_Mentors_Sync::is_record_id( $students_id ) ? $students_id : '';
	}

	/**
	 * The change once the site keeps the record: the claimed enrollment moved by the record's own writers, one row in
	 * the school's history, and back to the card. **This does not return.**
	 *
	 * Dropped out is `WPCPM_Enrollment_States::move()`, with the reason chosen and the state the page was drawn from as
	 * the state it moves from. Graduated is `WPCPM_Student_Graduation::graduate()`, today, which allows a member only
	 * while graduating is offered. Either writes the enrollment's own history row and announces the move
	 * (`wpcpm_enrollment_moved`), and the emails and the school's roster follow from that announcement: nothing here
	 * sends, asks Airtable or writes a roster row.
	 *
	 * A refusal says which: the person's record busy, the freeze, or the enrollment changed meanwhile, each with its own
	 * sentence, and anything else as the record refusing the change. A move left made whose own row was refused is
	 * still a move made: the move is announced, the school's row is written, and the card says it is saved, since the
	 * history the school reads is that row. Only that row refused makes the school's history short.
	 *
	 * @param string $record     What the press named, for the card the outcome is printed on.
	 * @param string $state      One of `states()`' keys.
	 * @param array  $enrollment The enrollment the claim decided on.
	 * @param array  $decision   The claim's decision.
	 * @param string $reason     One of `WPCPM_Enrollment_States::DROPPED_OUT_REASONS`, for a withdrawal.
	 * @param string $drawn      The state the page was drawn from.
	 * @return never
	 */
	private static function change_on_site( $record, $state, array $enrollment, array $decision, $reason, $drawn ) {
		$key    = $enrollment['key'];
		$actor  = get_current_user_id();
		$ground = isset( $decision['ground'] ) ? (string) $decision['ground'] : '';

		if ( self::STATE_GRADUATED === $state ) {
			$result = WPCPM_Student_Graduation::graduate(
				$key,
				gmdate( 'Y-m-d' ),
				array(
					'actor'  => $actor,
					'ground' => $ground,
				)
			);
		} elseif ( self::STATE_WITHDRAWN === $state ) {
			$result = WPCPM_Enrollment_States::move(
				$key,
				WPCPM_Enrollment_States::DROPPED_OUT,
				array(
					'actor'  => $actor,
					'ground' => $ground,
					'reason' => $reason,
					'from'   => $drawn,
				)
			);
		} else {
			// Not a change this card makes: guard 1 keeps any other state out, and this keeps it out again.
			self::bounce( 'status-unknown', '', $record );
		}

		$data  = is_wp_error( $result ) ? $result->get_error_data() : null;
		$moved = is_wp_error( $result ) ? 'wpcpm_enr_write' === $result->get_error_code() && is_array( $data ) && ! empty( $data['moved'] ) : ( true === $result || 'graduated' === $result );

		if ( ! $moved ) {
			$refusals = array(
				'wpcpm_person_locked' => 'status-busy',
				'wpcpm_people_frozen' => 'status-frozen',
				'wpcpm_move_changed'  => self::OUT_CHANGED,
			);
			$code     = is_wp_error( $result ) ? $result->get_error_code() : '';

			self::bounce( isset( $refusals[ $code ] ) ? $refusals[ $code ] : 'status-airtable', '', $record );
		}

		$institution = isset( $decision['institution'] ) ? trim( (string) $decision['institution'] ) : '';
		$logged      = self::log( $key, $state, $enrollment['state'], '', $decision );

		self::forget( $institution, $key, '' );

		if ( is_wp_error( $logged ) ) {
			self::bounce( 'status-unlogged', '', $record );
		}

		// Saved, in the sentence that names only who the site emails.
		$copies = self::copies( $enrollment );

		if ( self::STATE_WITHDRAWN === $state && empty( $copies['contacts'] ) ) {
			self::bounce( empty( $copies['tutor'] ) ? self::OUT_WITHDRAWN_STUDENT_ONLY : self::OUT_WITHDRAWN_NO_CONTACTS, '', $record );
		}

		if ( self::STATE_WITHDRAWN === $state && empty( $copies['tutor'] ) ) {
			self::bounce( self::OUT_WITHDRAWN_NO_TUTOR, '', $record );
		}

		if ( self::STATE_GRADUATED === $state && empty( $copies['mentor'] ) ) {
			self::bounce( self::OUT_GRADUATED_NO_MENTOR, '', $record );
		}

		self::bounce( 'status-' . $state, '', $record );
	}

	/**
	 * Who else the site emails about an enrollment, as the records hold them, so a sentence names nobody the notice does
	 * not reach. Each is yes only for an address `is_email()` takes, as the notices copy them:
	 *
	 * - `tutor`: the tutor's address on the enrollment, which a leaving notice copies. Read from the store, since the
	 *   claim's reader keeps it on the site, and answered as yes or no only; no when the store cannot say.
	 * - `contacts`: the contact address on the school's record (`WPCPM_Institutions_Index::row()`), which a leaving
	 *   notice copies; no when the index cannot say.
	 * - `mentor`: the mentor the certificate notice copies (`mentor_reached()`).
	 *
	 * @param array $enrollment The enrollment as the claim's reader answers it.
	 * @return array{tutor: bool, contacts: bool, mentor: bool}
	 */
	private static function copies( array $enrollment ) {
		$stored  = class_exists( 'WPCPM_Enrollments' ) && isset( $enrollment['post_id'] ) ? WPCPM_Enrollments::get( $enrollment['post_id'] ) : null;
		$tutor   = is_array( $stored ) && isset( $stored['tutor']['email'] ) ? $stored['tutor']['email'] : '';
		$school  = class_exists( 'WPCPM_Institutions_Index' ) && isset( $enrollment['institution'] ) && is_string( $enrollment['institution'] ) ? WPCPM_Institutions_Index::row( $enrollment['institution'] ) : null;
		$contact = is_array( $school ) && isset( $school['contact_email'] ) ? $school['contact_email'] : '';

		return array(
			'tutor'    => self::is_address( $tutor ),
			'contacts' => self::is_address( $contact ),
			'mentor'   => self::mentor_reached( $enrollment ),
		);
	}

	/**
	 * Whether the certificate notice reaches the enrollment's mentor: the live mentor record of the enrollment's mentor
	 * key, read from the record (`WPCPM_People::mentor()`), with an address of its own, or else an account whose address
	 * is one. A key with no record, a record an Administrator removed, and a record and account with no address reach
	 * nobody; so does any key while the mentor records are not loaded.
	 *
	 * @param array $enrollment The enrollment as the claim's reader answers it.
	 * @return bool
	 */
	private static function mentor_reached( array $enrollment ) {
		$key = isset( $enrollment['mentor'] ) && is_string( $enrollment['mentor'] ) ? trim( $enrollment['mentor'] ) : '';

		if ( '' === $key || ! class_exists( 'WPCPM_Mentor_Records' ) ) {
			return false;
		}

		$mentor = WPCPM_People::mentor( $key, WPCPM_People::SOURCE_RECORD );

		if ( null === $mentor ) {
			return false;
		}

		if ( self::is_address( $mentor['email'] ) ) {
			return true;
		}

		$account = $mentor['user_id'] > 0 ? get_user_by( 'id', $mentor['user_id'] ) : false;

		return $account instanceof WP_User && self::is_address( $account->user_email );
	}

	/**
	 * Whether a value is an address a notice would copy: a string that, trimmed, `is_email()` takes.
	 *
	 * @param mixed $value The value as stored.
	 * @return bool
	 */
	private static function is_address( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		return '' !== $value && (bool) is_email( $value );
	}

	/**
	 * One audit row, naming the actor, both values and the ground.
	 *
	 * What this row cannot say is whether the student got the letter. The mail is Airtable's, the
	 * log cannot see the automations, and a row here is evidence that this site wrote a cell and
	 * of nothing that happened afterwards. That is worth knowing before somebody reads a graduate
	 * row as proof a certificate went out.
	 *
	 * Once the site keeps the record, the row names the enrollment's key and its two states, in the states' words in the
	 * message, and nothing about the person: the reason is on the enrollment's own row.
	 *
	 * @param string $subject  The Students record that was written; once the site keeps the record, the enrollment's key.
	 * @param string $state    One of `states()`' keys.
	 * @param string $from     What the cell said before the write; once the site keeps the record, the state left.
	 * @param string $column   The column that was written; '' once the site keeps the record.
	 * @param array  $decision The claim's decision.
	 * @return int|WP_Error The audit row's post ID, or why there is not one.
	 */
	private static function log( $subject, $state, $from, $column, array $decision ) {
		$states = self::states();
		$kinds  = self::kinds();

		/* translators: 1: the status before the change, 2: the status after it. */
		$format = __( 'Status: %1$s to %2$s.', 'wpcredits-program-manager' );

		if ( self::on_site() ) {
			$to      = self::STATE_GRADUATED === $state ? WPCPM_Enrollment_States::GRADUATED : WPCPM_Enrollment_States::DROPPED_OUT;
			$message = sprintf( $format, WPCPM_Enrollment_States::words( $from ), WPCPM_Enrollment_States::words( $to ) );
			$data    = array(
				'field'      => 'state',
				'from'       => $from,
				'to'         => $to,
				'enrollment' => $subject,
			);
		} else {
			$message = sprintf( $format, '' === $from ? __( 'empty', 'wpcredits-program-manager' ) : $from, $states[ $state ] );
			$data    = array(
				'field'           => $column,
				'from'            => $from,
				'to'              => $states[ $state ],
				'students_record' => $subject,
			);
		}

		return WPCPM_Institution_Audit::record(
			array(
				'kind'        => isset( $kinds[ $state ] ) ? $kinds[ $state ] : '',
				'institution' => isset( $decision['institution'] ) ? $decision['institution'] : '',
				'subject'     => $subject,
				'actor'       => get_current_user_id(),
				'ground'      => isset( $decision['ground'] ) ? $decision['ground'] : '',
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'     => $message,
				'data'        => $data,
			)
		);
	}

	/**
	 * The caches that would otherwise show the status this student had a moment ago.
	 *
	 * The roster index, because that index **is** the Students table as the last sync read it and
	 * it is the one this write actually changed: the school's own list, its group headings and
	 * its counts all read it, so without this the row stays under "current students" until
	 * tomorrow's sync.
	 *
	 * The Student Report Card's transient is dropped for each report record the row names, so the
	 * next reader of that card fetches rather than serving a snapshot taken before the press.
	 * That is a chance and not a promise: the reports row is rewritten by automation
	 * `wflUYImI8OEvVuc4R` and not by this site, and it may not have run yet.
	 *
	 * **The account's own cached program row is deliberately left alone.** Its status comes from
	 * the Students Reports row, which this site did not write; filling it in here would put a
	 * value on a student's own card that no table may ever carry, and it is the one cache a
	 * student reads about themselves.
	 *
	 * Once the site keeps the record, no roster row is written here: the roster follows the record, rebuilt for each
	 * school the person's enrollments name when the move is announced (`WPCPM_People_Views`). The Student Report Card's
	 * transient is dropped for the enrollment's key.
	 *
	 * @param string $institution Institutions record ID the decision named.
	 * @param string $students_id The Students record that was written; once the site keeps the record, the enrollment's
	 *                            key.
	 * @param string $to          The value that was written; unused once the site keeps the record.
	 */
	private static function forget( $institution, $students_id, $to ) {
		if ( self::on_site() ) {
			WPCPM_Student_Report_Form::forget( $students_id );
			return;
		}

		$row = self::index_row( $institution, $students_id );

		WPCPM_Roster_Index::update( $institution, $students_id, array( 'status' => $to ) );

		$reports = ( isset( $row['reports'] ) && is_array( $row['reports'] ) ) ? $row['reports'] : array();

		foreach ( $reports as $report ) {
			if ( is_string( $report ) && WPCPM_Mentors_Sync::is_record_id( $report ) ) {
				WPCPM_Student_Report_Form::forget( $report );
			}
		}
	}

	/**
	 * Record the outcome and return to the card the press came from.
	 *
	 * **This does not return.** Every call to it ends the request, which is why a refusal above
	 * reads as one line rather than as an early return with a branch around it.
	 *
	 * The record travels with the outcome, so the sentence is printed on the card it happened to
	 * and not under every student on the roster.
	 *
	 * @param string $outcome Outcome slug, one of `messages()`' keys.
	 * @param string $detail  What the message quotes: the status the row carries.
	 * @param string $record  The Students record the outcome is about.
	 * @return never
	 */
	private static function bounce( $outcome, $detail, $record ) {
		WPCPM_Flash::set(
			self::FLASH,
			array(
				// `outcome` and not `status`: on this card `status` is the student's Airtable
				// status, and one word meaning two things in one array is how the wrong one gets
				// printed at somebody.
				'outcome' => $outcome,
				'detail'  => $detail,
				'record'  => trim( (string) $record ),
			)
		);

		// Back where the press was made, the student's card on the Students view; with no referer, that view
		// (`way_back()`), with the school an Administrator's request names, and then the card's anchor as before.
		wp_safe_redirect( WPCPM_Request::back( WPCPM_Institutions_Dashboard::way_back( substr( self::ANCHOR, strlen( 'wpcpm-' ) ) ), home_url( '/' ) ) . '#' . self::ANCHOR );
		exit;
	}
}
