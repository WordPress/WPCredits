<?php
/**
 * An enrollment's states, their one words, and the moves between them.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The nine states an enrollment can be in, and the one table of who may move it where (design of
 * 20 November 2026, section 3.3).
 *
 * **One state, one name everywhere.** Each state has one set of words, the ones every screen prints,
 * the school pages included: where `WPCPM_Program::status_words()` already prints a word for a
 * status ("Graduated", "Not continuing", "Did not complete"), the state's words are the same.
 *
 * **A track status is never named here.** The Students table's Status holds a track's own status
 * for an enrolled student, and one track carries a school's name, so the caller passes the track
 * statuses the site runs (the keys of `WPCPM_Tracks::live()`) to `from_airtable()`. The fixed
 * statuses below are the base's own words for the other states.
 *
 * **Grounds are the audit's** (`WPCPM_Institution_Audit`): `manager` makes every move of the table,
 * `system` the same, `student` only Enrolled to Pending graduation, `member` only Enrolled to Dropped
 * out and to Graduated. Any other ground makes none.
 *
 * **Reopen** moves a closed state back to the current state it was closed from. `allowed()` cannot
 * know that state, so it allows any closed state to any current state on `manager` and `system`, and
 * the move itself narrows it.
 *
 * **Every move is `move()`** (task A6): under the person's lock (`WPCPM_Enrollments::with_lock()`), it
 * reads the enrollment again, checks the move against the state read there, writes the state, the
 * current flag, closed-from and the reason, writes one history row (`WPCPM_Institution_Audit::
 * record_enrollment()`, kind `enrollment_moved`), lets the lock go, and then fires
 * `wpcpm_enrollment_moved`. The lock is not re-entrant, so no caller holding the person's lock may
 * call it.
 *
 * The table's part is pure: `states()` to `moves_from()` read and write nothing, and their only
 * WordPress call is `__()`. Only `move()` reads and writes.
 */
final class WPCPM_Enrollment_States {

	const REGISTERED         = 'registered';
	const ENROLLED           = 'enrolled';
	const PAUSED             = 'paused';
	const PENDING            = 'pending';
	const GRADUATED          = 'graduated';
	const DROPPED_OUT        = 'dropped_out';
	const NOT_MOVING_FORWARD = 'not_moving_forward';
	const FAILED             = 'failed';
	const SPAM               = 'spam';

	/**
	 * A Duplicated row: not a state, and it makes no enrollment.
	 */
	const ARCHIVED = 'archived';

	/**
	 * The reasons a move to Dropped out is filed under, as stored and in this order: the Students table's "Dropped out
	 * reason" choices.
	 */
	const DROPPED_OUT_REASONS = array( 'Withdrew', 'No participation' );

	/**
	 * The Students table's Status words for "Waiting for a decision", besides the empty cell.
	 */
	private const AIRTABLE_INTERESTED = 'Interested';

	/**
	 * The Status of a student getting started on the 150-hour track: enrolled, though no track
	 * holds it.
	 */
	private const AIRTABLE_SELF_ONBOARDING = 'In Sensei Self-onboarding';

	/**
	 * The Status of a duplicated row.
	 */
	private const AIRTABLE_DUPLICATED = 'Duplicated';

	/**
	 * The moves of design 3.3's table, but Reopen, each state's in the table's order.
	 *
	 * @var array<string, string[]>
	 */
	private const MOVES = array(
		self::REGISTERED => array( self::ENROLLED, self::NOT_MOVING_FORWARD, self::SPAM ),
		self::ENROLLED   => array( self::PAUSED, self::PENDING, self::GRADUATED, self::DROPPED_OUT, self::NOT_MOVING_FORWARD, self::FAILED ),
		self::PAUSED     => array( self::ENROLLED, self::DROPPED_OUT, self::NOT_MOVING_FORWARD ),
		self::PENDING    => array( self::GRADUATED, self::ENROLLED ),
	);

	/**
	 * The moves each narrow ground makes. `manager` and `system` make every move.
	 *
	 * @var array<string, array<string, string[]>>
	 */
	private const NARROW = array(
		'student' => array(
			self::ENROLLED => array( self::PENDING ),
		),
		'member'  => array(
			self::ENROLLED => array( self::GRADUATED, self::DROPPED_OUT ),
		),
	);

	/**
	 * The grounds that make every move, Reopen included.
	 *
	 * @var string[]
	 */
	private const FULL_GROUNDS = array( 'manager', 'system' );

	/**
	 * The fields a move writes, in the order it writes them: the state last, so a move cut short leaves the
	 * state it started from, and `move()` puts the rest back.
	 *
	 * @var string[]
	 */
	private const MOVE_FIELDS = array( WPCPM_Enrollments::META_REASON, WPCPM_Enrollments::META_CLOSED_FROM, WPCPM_Enrollments::META_CURRENT, WPCPM_Enrollments::META_STATE );

	/**
	 * The nine states, in design 3.3's order.
	 *
	 * @return array<string, array> State => `words` (translated), `tone` ('amber', 'green', 'red' or
	 *                              '' for neutral), `current` (bool), `airtable` (the Status words a
	 *                              writer hands on; '' for Waiting for a decision, and for Enrolled,
	 *                              whose words are the track's own status).
	 */
	public static function states(): array {
		return array(
			self::REGISTERED         => array(
				'words'    => __( 'Waiting for a decision', 'wpcredits-program-manager' ),
				'tone'     => 'amber',
				'current'  => true,
				'airtable' => '',
			),
			self::ENROLLED           => array(
				'words'    => __( 'Enrolled', 'wpcredits-program-manager' ),
				'tone'     => 'green',
				'current'  => true,
				'airtable' => '',
			),
			self::PAUSED             => array(
				'words'    => __( 'Paused', 'wpcredits-program-manager' ),
				'tone'     => '',
				'current'  => true,
				'airtable' => 'Paused',
			),
			self::PENDING            => array(
				'words'    => __( 'Pending graduation', 'wpcredits-program-manager' ),
				'tone'     => 'amber',
				'current'  => true,
				'airtable' => 'Pending graduation',
			),
			self::GRADUATED          => array(
				'words'    => __( 'Graduated', 'wpcredits-program-manager' ),
				'tone'     => '',
				'current'  => false,
				'airtable' => 'Graduate',
			),
			self::DROPPED_OUT        => array(
				'words'    => __( 'Dropped out', 'wpcredits-program-manager' ),
				'tone'     => '',
				'current'  => false,
				'airtable' => 'Dropped out',
			),
			self::NOT_MOVING_FORWARD => array(
				'words'    => __( 'Not continuing', 'wpcredits-program-manager' ),
				'tone'     => '',
				'current'  => false,
				'airtable' => 'Not moving forward',
			),
			self::FAILED             => array(
				'words'    => __( 'Did not complete', 'wpcredits-program-manager' ),
				'tone'     => '',
				'current'  => false,
				'airtable' => 'Fail',
			),
			self::SPAM               => array(
				'words'    => __( 'Spam', 'wpcredits-program-manager' ),
				'tone'     => 'red',
				'current'  => false,
				'airtable' => 'SPAM',
			),
		);
	}

	/**
	 * A state's one words.
	 *
	 * @param string $state A state key.
	 * @return string The translated words, or '' for an unknown state.
	 */
	public static function words( $state ): string {
		$row = self::row( $state );

		return $row ? $row['words'] : '';
	}

	/**
	 * A state's tone, as `WPCPM_UI::tag()` takes it.
	 *
	 * @param string $state A state key.
	 * @return string 'amber', 'green', 'red', or '' for neutral and for an unknown state.
	 */
	public static function tone( $state ): string {
		$row = self::row( $state );

		return $row ? $row['tone'] : '';
	}

	/**
	 * Whether a state is current (the enrollment is still running).
	 *
	 * @param string $state A state key.
	 * @return bool
	 */
	public static function is_current( $state ): bool {
		$row = self::row( $state );

		return $row ? $row['current'] : false;
	}

	/**
	 * The four current states, in design 3.3's order.
	 *
	 * @return string[]
	 */
	public static function current_states(): array {
		return array( self::REGISTERED, self::ENROLLED, self::PAUSED, self::PENDING );
	}

	/**
	 * The five closed states, in design 3.3's order.
	 *
	 * @return string[]
	 */
	public static function closed_states(): array {
		return array( self::GRADUATED, self::DROPPED_OUT, self::NOT_MOVING_FORWARD, self::FAILED, self::SPAM );
	}

	/**
	 * The state a Students table Status holds.
	 *
	 * The empty cell and Interested are Waiting for a decision; a track status the caller passes,
	 * and In Sensei Self-onboarding, are Enrolled; the base's own words for the other states map to
	 * them; Duplicated is `ARCHIVED`. Anything else, a cohort's name among them, holds no state.
	 * Words are compared trimmed and case-sensitive, as the base sends them.
	 *
	 * @param string $status         The Status cell.
	 * @param array  $track_statuses The track statuses the site runs (the keys of `WPCPM_Tracks::live()`).
	 * @return string A state key, `ARCHIVED`, or '' when no state holds the status.
	 */
	public static function from_airtable( $status, array $track_statuses ): string {
		if ( null === $status ) {
			$status = '';
		}

		if ( ! is_string( $status ) ) {
			return '';
		}

		$status = trim( $status );

		if ( '' === $status || self::AIRTABLE_INTERESTED === $status ) {
			return self::REGISTERED;
		}

		if ( self::AIRTABLE_DUPLICATED === $status ) {
			return self::ARCHIVED;
		}

		foreach ( self::states() as $state => $row ) {
			if ( '' !== $row['airtable'] && $row['airtable'] === $status ) {
				return $state;
			}
		}

		if ( self::AIRTABLE_SELF_ONBOARDING === $status ) {
			return self::ENROLLED;
		}

		foreach ( $track_statuses as $track ) {
			if ( is_string( $track ) && trim( $track ) === $status ) {
				return self::ENROLLED;
			}
		}

		return '';
	}

	/**
	 * The Status words a writer hands on for a state.
	 *
	 * @param string $state        A state key.
	 * @param string $track_status The track's own status, for an Enrolled enrollment.
	 * @return string The track's status for Enrolled, the state's fixed words otherwise, and '' for
	 *                Waiting for a decision and an unknown state.
	 */
	public static function airtable_words( $state, $track_status = '' ): string {
		if ( self::ENROLLED === $state ) {
			return is_string( $track_status ) ? trim( $track_status ) : '';
		}

		$row = self::row( $state );

		return $row ? $row['airtable'] : '';
	}

	/**
	 * Whether a move is allowed on a ground, by design 3.3's table.
	 *
	 * A closed state to any current state is Reopen, allowed on `manager` and `system`; the move
	 * itself allows only the state the enrollment was closed from.
	 *
	 * @param string $from   The state the enrollment is in.
	 * @param string $to     The state it would move to.
	 * @param string $ground The audit's ground the move is made on.
	 * @return bool
	 */
	public static function allowed( $from, $to, $ground ): bool {
		return in_array( $to, self::moves_from( $from, $ground ), true );
	}

	/**
	 * The states an enrollment may move to from a state, on a ground, in the table's order.
	 *
	 * @param string $from   The state the enrollment is in.
	 * @param string $ground The audit's ground the move is made on.
	 * @return string[] State keys; empty for an unknown state or ground.
	 */
	public static function moves_from( $from, $ground ): array {
		if ( ! is_string( $from ) || ! is_string( $ground ) ) {
			return array();
		}

		if ( in_array( $ground, self::FULL_GROUNDS, true ) ) {
			if ( isset( self::MOVES[ $from ] ) ) {
				return self::MOVES[ $from ];
			}

			return in_array( $from, self::closed_states(), true ) ? self::current_states() : array();
		}

		return isset( self::NARROW[ $ground ][ $from ] ) ? self::NARROW[ $ground ][ $from ] : array();
	}

	/**
	 * Move an enrollment to another state: the one way its state changes (design 3.3).
	 *
	 * Finds the enrollment by its key or an old Airtable ID (`WPCPM_Enrollments::find_by_key()`, live ones
	 * only: a removed enrollment counts as gone and is `wpcpm_enr_unknown`), takes the person's lock (the
	 * post's author, or the stored address of a person with no account), reads the enrollment again under
	 * it, and refuses a move the state read there does not allow:
	 *
	 * - a state that is none: `wpcpm_enr_state`;
	 * - a move the table has on no ground: `wpcpm_move_refused`, the two states' words in it;
	 * - a move the table has, on a ground that does not make it: `wpcpm_move_ground`;
	 * - Reopen to any state but the enrollment's closed-from, and from a closed state with no
	 *   closed-from (it can never be reopened): `wpcpm_move_refused`;
	 * - Reopen while the person holds another current enrollment, the person seen both ways
	 *   (`WPCPM_Enrollments::current_of_person()`): `wpcpm_move_reopen`;
	 * - a move to Dropped out with no reason: `wpcpm_move_reason`;
	 * - a `from` given, the state the caller's page showed, that is not the state read under the lock: the
	 *   enrollment was changed while the page was open, `wpcpm_move_changed`, and nothing is written, so the page
	 *   shows it as it is now. With no `from`, the state read under the lock is the one moved from, as before;
	 * - an `expect` given, whose field has another value under the lock than the caller's page showed: the same
	 *   `wpcpm_move_changed`.
	 *
	 * Then writes the reason (to Dropped out), closed-from (the state left, when the move closes the
	 * enrollment; deleted on Reopen), the current flag (`1` at a current state, deleted at a closed one),
	 * and the state last. A write the database refuses puts back what this move wrote and answers
	 * `wpcpm_enr_write`, with no history row and no action.
	 *
	 * The history row is written under the lock, as part of the move: a move the history cannot hold did
	 * not happen (design 3.7). When the log refuses the row, what this move wrote is put back, and the
	 * answer is `wpcpm_enr_write`, with no row and no action, so the same move made again is taken. Only
	 * when the database will not put the state itself back does the record stay moved with no row: then
	 * the action still fires, so whatever follows the state keeps up, and the answer is `wpcpm_enr_write`
	 * carrying `array( 'moved' => true )`, as `WPCPM_Enrollments::patch()` carries what stayed written. Once
	 * the lock is let go, fires `wpcpm_enrollment_moved` with the enrollment's own key, the state before
	 * and after, and the actor.
	 *
	 * **For readers.** Whether an enrollment is current is read from its state
	 * (`is_current( $record['state'] )`), never from the `current` flag alone: between two of a move's
	 * writes the flag can lag the state for a moment. The reason is shown only at Dropped out: it is kept
	 * on the record through a Reopen, and the history holds it.
	 * An erased enrollment (`WPCPM_Enrollments::is_erased()`) keeps neither a supplied reason nor a note in the move's
	 * writes or history.
	 *
	 * **The actor** is a whole number of zero or more, as an integer or its digits; one left out is 0, the
	 * system. Any other value would be read as the system's, so it is refused before the lock with
	 * `wpcpm_move_ground`: a change nobody stands behind is nobody's to make.
	 *
	 * @param mixed $key  An enrollment key, or a Students or Students Reports ID it came from.
	 * @param mixed $to   The state to move to.
	 * @param array $args `actor` (int, 0 for the system), `ground` (one of the audit's grounds), `reason`
	 *                    (string, required to Dropped out; trimmed), `note` (string, kept in the history
	 *                    row's data only), `from` (the state the page that asked for the move showed, a key of
	 *                    `states()`; left out or null, none is compared), `expect` (field => the value the page showed,
	 *                    compared as trimmed text; left out, none is compared).
	 * @return true|WP_Error True once moved, its row written and announced; or why it was not moved: `wpcpm_enr_unknown`, `wpcpm_enr_state`, `wpcpm_move_refused`,
	 *                       `wpcpm_move_ground`, `wpcpm_move_reopen`, `wpcpm_move_reason`, `wpcpm_move_changed`,
	 *                       `wpcpm_person_locked`, `wpcpm_enr_erasing` (an enrollment being erased,
	 *                       `WPCPM_Enrollments::erasing_refusal()`), `wpcpm_enr_write`. A `wpcpm_enr_write` whose data is
	 *                       `array( 'moved' => true )` is a move left made: its row was refused and the database
	 *                       would not put the state back, so it was announced with no history row.
	 */
	public static function move( $key, $to, array $args = array() ) {
		$actor = isset( $args['actor'] ) ? self::actor_id( $args['actor'] ) : 0;

		if ( null === $actor ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		$ground = isset( $args['ground'] ) && is_string( $args['ground'] ) ? $args['ground'] : '';
		$reason = isset( $args['reason'] ) && is_string( $args['reason'] ) ? trim( $args['reason'] ) : '';
		$note   = isset( $args['note'] ) && is_string( $args['note'] ) ? trim( $args['note'] ) : '';
		$shown  = isset( $args['from'] ) ? $args['from'] : null;
		$expect = isset( $args['expect'] ) && is_array( $args['expect'] ) ? $args['expect'] : array();

		$post_id = WPCPM_Enrollments::find_by_key( $key );

		// The enrollment as the database holds it now, not this request's copy of it.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
		}

		$record = 0 !== $post_id ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $record || $record['removed'] ) {
			return self::unknown();
		}

		if ( null === self::row( $to ) ) {
			return new WP_Error( 'wpcpm_enr_state', __( 'That is not a state of an enrollment.', 'wpcredits-program-manager' ) );
		}

		$email  = is_string( $record['email'] ) ? $record['email'] : '';
		$lock   = WPCPM_Enrollments::lock_name( $record['user_id'], $email );
		$result = WPCPM_Enrollments::with_lock(
			$record['user_id'],
			$email,
			static function () use ( $post_id, $to, $lock, $actor, $ground, $reason, $note, $shown, $expect ) {
				return self::move_locked( $post_id, $to, $lock, $actor, $ground, $reason, $note, $shown, $expect );
			}
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		do_action( 'wpcpm_enrollment_moved', $result['key'], $result['from'], $result['to'], $actor );

		// A move whose row was refused and whose state the database would not put back: it stays made, announced
		// above so whatever follows the state keeps up, and the answer says the history could not hold it.
		return isset( $result['error'] ) ? $result['error'] : true;
	}

	/**
	 * The part of `move()` made under the person's lock: the enrollment read again, the checks, the writes and the
	 * history row.
	 *
	 * @param int    $post_id The enrollment's post.
	 * @param string $to      The state to move to, a state.
	 * @param string $lock    The name of the lock held.
	 * @param int    $actor   Who moves it.
	 * @param string $ground  The ground it is moved on.
	 * @param string $reason  Why, trimmed.
	 * @param string $note    A note for the history row, trimmed.
	 * @param mixed  $shown   The state the caller's page showed, or null for none to compare.
	 * @param array  $expect  Field => the value the caller's page showed.
	 * @return array|WP_Error `array( 'key', 'from', 'to' )` once moved and recorded, with `error` beside them for a
	 *                        move left made because its state would not go back after its row was refused; or why
	 *                        not.
	 */
	private static function move_locked( $post_id, $to, $lock, $actor, $ground, $reason, $note, $shown = null, array $expect = array() ) {
		// The enrollment as the database holds it now, not this request's copy of it.
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
		}

		$record = WPCPM_Enrollments::get( $post_id );

		if ( null === $record || $record['removed'] ) {
			return self::unknown();
		}

		$email = is_string( $record['email'] ) ? $record['email'] : '';

		// The account or the address changed between the first read and the lock: the lock held is another person's.
		if ( WPCPM_Enrollments::lock_name( $record['user_id'], $email ) !== $lock ) {
			return new WP_Error( 'wpcpm_person_locked', __( 'Somebody else is changing this student\'s record. Try again in a minute.', 'wpcredits-program-manager' ) );
		}

		// An enrollment being erased is its erasure's alone: nothing of it moves until the erasure finishes.
		$erasing = WPCPM_Enrollments::erasing_refusal( $post_id );

		if ( null !== $erasing ) {
			return $erasing;
		}

		$from = is_string( $record['state'] ) ? $record['state'] : '';

		$changed = null !== $shown && $shown !== $from;

		foreach ( $expect as $field => $value ) {
			$changed = $changed || ! isset( $record[ $field ] ) || ! is_scalar( $record[ $field ] ) || trim( (string) $record[ $field ] ) !== trim( (string) $value );
		}

		// A page drawn before somebody else moved the enrollment, or changed what the page showed: nothing is saved, and the
		// page shows it as it is now.
		if ( $changed ) {
			return new WP_Error( 'wpcpm_move_changed', __( 'This enrollment was changed while the page was open, so nothing was saved. Here it is as it is now.', 'wpcredits-program-manager' ) );
		}

		if ( ! self::allowed( $from, $to, self::FULL_GROUNDS[0] ) ) {
			return self::refused( $from, $to );
		}

		if ( ! self::allowed( $from, $to, $ground ) ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		$reopen = in_array( $from, self::closed_states(), true );

		if ( $reopen ) {
			// Back only to the state it was closed from; one closed with none recorded can never be reopened.
			if ( $to !== $record['closed_from'] ) {
				return self::refused( $from, $to );
			}

			// The person seen both ways, as the store's writers see them (`current_of_person()`).
			if ( 0 !== WPCPM_Enrollments::current_of_person( $record['user_id'], $email, $post_id ) ) {
				return new WP_Error( 'wpcpm_move_reopen', __( 'This student already has a current enrollment. Close it first, or change its track.', 'wpcredits-program-manager' ) );
			}
		}

		if ( self::DROPPED_OUT === $to && '' === $reason ) {
			return new WP_Error( 'wpcpm_move_reason', __( 'Choose a reason.', 'wpcredits-program-manager' ) );
		}

		if ( WPCPM_Enrollments::is_erased( $record ) ) {
			$reason = '';
			$note   = '';
		}

		$closes = ! self::is_current( $to );
		$writes = array(
			WPCPM_Enrollments::META_CURRENT => $closes ? null : '1',
			WPCPM_Enrollments::META_STATE   => $to,
		);

		if ( self::DROPPED_OUT === $to && '' !== $reason ) {
			$writes[ WPCPM_Enrollments::META_REASON ] = $reason;
		}

		if ( $closes ) {
			$writes[ WPCPM_Enrollments::META_CLOSED_FROM ] = $from;
		} elseif ( $reopen ) {
			$writes[ WPCPM_Enrollments::META_CLOSED_FROM ] = null;
		}

		$before = self::write_move( $post_id, $writes );

		if ( null === $before ) {
			return self::write_refused();
		}

		$data = array(
			'from'   => $from,
			'to'     => $to,
			'reason' => self::DROPPED_OUT === $to ? $reason : '',
		);

		if ( '' !== $note ) {
			$data['note'] = $note;
		}

		$row = WPCPM_Institution_Audit::record_enrollment(
			array(
				'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED,
				'enrollment' => $record['key'],
				'subject'    => $record['key'],
				'actor'      => $actor,
				'ground'     => $ground,
				'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
				'message'    => self::DROPPED_OUT === $to && '' !== $reason
					? self::dropped_out_message( $from, $reason )
					/* translators: 1: the state the enrollment left, 2: the state it moved to, each in its words. */
					: sprintf( __( 'Moved from %1$s to %2$s.', 'wpcredits-program-manager' ), self::words( $from ), self::words( $to ) ),
				'data'       => $data,
			)
		);

		$moved = array(
			'key'  => $record['key'],
			'from' => $from,
			'to'   => $to,
		);

		// A move the history cannot hold did not happen: put back, nothing announced. Only when the state itself
		// will not go back is the record left moved with no row: announced, and the refusal carries `moved` (as
		// `WPCPM_Enrollments::patch()` carries what stayed written).
		if ( is_wp_error( $row ) ) {
			$back = self::put_back( $post_id, $before );

			if ( $back ) {
				return self::write_refused();
			}

			$moved['error'] = self::write_refused( array( 'moved' => true ) );
		}

		return $moved;
	}

	/**
	 * The history's sentence for a move to Dropped out (design 9.4): one period at its end, none added after a
	 * reason that ends in "?" or "!".
	 *
	 * @param string $from   The state left.
	 * @param string $reason Why, trimmed.
	 * @return string
	 */
	private static function dropped_out_message( $from, $reason ): string {
		$reason = rtrim( $reason, '.' );

		if ( '' !== $reason && in_array( substr( $reason, -1 ), array( '?', '!' ), true ) ) {
			/* translators: 1: the state the enrollment left, in its words, 2: why the student dropped out, ending in its own question or exclamation mark. */
			return sprintf( __( 'Moved from %1$s to Dropped out: %2$s', 'wpcredits-program-manager' ), self::words( $from ), $reason );
		}

		/* translators: 1: the state the enrollment left, in its words, 2: why the student dropped out. */
		return sprintf( __( 'Moved from %1$s to Dropped out: %2$s.', 'wpcredits-program-manager' ), self::words( $from ), $reason );
	}

	/**
	 * An actor's ID as given: an integer of zero or more, or the digits of one.
	 *
	 * @param mixed $value The `actor` given.
	 * @return int|null The ID, or null for a value that is no whole number of zero or more.
	 */
	private static function actor_id( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}

		if ( is_string( $value ) && ctype_digit( $value ) && (string) (int) $value === $value ) {
			return (int) $value;
		}

		return null;
	}

	/**
	 * The refusal for a write the database did not take, the enrollment store's own.
	 *
	 * @param array|null $data `array( 'moved' => true )` for a move left made with no history row; none for a move
	 *                         that left the record as it was.
	 * @return WP_Error
	 */
	private static function write_refused( $data = null ): WP_Error {
		$error = __( 'The enrollment could not be written. Try again in a while.', 'wpcredits-program-manager' );

		return null === $data ? new WP_Error( 'wpcpm_enr_write', $error ) : new WP_Error( 'wpcpm_enr_write', $error, $data );
	}

	/**
	 * Write a move's fields in `MOVE_FIELDS`' order, and put back what was written when the database refuses one.
	 *
	 * @param int   $post_id The enrollment's post.
	 * @param array $writes  Meta key => the value to write, or null to delete the row.
	 * @return array|null The rows each written key held before (meta key => rows), for `put_back()`; null when a
	 *                    write was refused, what was written already put back.
	 */
	private static function write_move( $post_id, array $writes ): ?array {
		$before = array();

		foreach ( self::MOVE_FIELDS as $meta_key ) {
			if ( ! array_key_exists( $meta_key, $writes ) ) {
				continue;
			}

			$rows = get_post_meta( $post_id, $meta_key, false );

			if ( ! self::write_one( $post_id, $meta_key, $writes[ $meta_key ] ) ) {
				// What this move wrote goes back as it was, so a refused move leaves the record whole.
				self::put_back( $post_id, $before );

				return null;
			}

			$before[ $meta_key ] = $rows;
		}

		return $before;
	}

	/**
	 * Put back the keys a move wrote, the last first, each to the rows it held before.
	 *
	 * @param int   $post_id The enrollment's post.
	 * @param array $before  Meta key => the rows it held before, in the order written.
	 * The state is put back first. When the database refuses it, nothing else is put back: the record stays moved,
	 * and the current flag, closed-from and the reason keep the move's values, which agree with the state.
	 *
	 * @return bool Whether the state is as it was: true when its key went back or was not written, false when the
	 *              database refused to put it back, so the record stays moved.
	 */
	private static function put_back( $post_id, array $before ): bool {
		foreach ( array_reverse( $before, true ) as $meta_key => $rows ) {
			$back = self::write_one( $post_id, $meta_key, array() === $rows ? null : $rows[0] );

			if ( ! $back && WPCPM_Enrollments::META_STATE === $meta_key ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Write or delete one meta row, and say whether the database holds what was asked afterwards.
	 *
	 * @param int         $post_id  The enrollment's post.
	 * @param string      $meta_key A meta key.
	 * @param string|null $value    The value, or null to delete the row.
	 * @return bool
	 */
	private static function write_one( $post_id, $meta_key, $value ): bool {
		if ( null === $value ) {
			return delete_post_meta( $post_id, $meta_key ) || array() === get_post_meta( $post_id, $meta_key, false );
		}

		// Slashed because core unslashes post meta on its way in; update_post_meta() answers false for a value it
		// already holds as well as for a refused write.
		return false !== update_post_meta( $post_id, $meta_key, wp_slash( $value ) ) || (string) get_post_meta( $post_id, $meta_key, true ) === (string) $value;
	}

	/**
	 * The refusal of a move the table does not hold, in the two states' words.
	 *
	 * @param string $from The state read.
	 * @param string $to   The state asked for.
	 * @return WP_Error
	 */
	private static function refused( $from, $to ): WP_Error {
		/* translators: 1: the state the enrollment is in, 2: the state asked for, each in its words. */
		return new WP_Error( 'wpcpm_move_refused', sprintf( __( 'This enrollment cannot move from %1$s to %2$s.', 'wpcredits-program-manager' ), self::words( $from ), self::words( $to ) ) );
	}

	/**
	 * The refusal for an enrollment that is not found, or was removed.
	 *
	 * @return WP_Error
	 */
	private static function unknown(): WP_Error {
		return new WP_Error( 'wpcpm_enr_unknown', __( 'The enrollment was not found.', 'wpcredits-program-manager' ) );
	}

	/**
	 * One state's row of `states()`.
	 *
	 * @param string $state A state key.
	 * @return array|null The row, or null for an unknown state.
	 */
	private static function row( $state ) {
		if ( ! is_string( $state ) ) {
			return null;
		}

		$states = self::states();

		return isset( $states[ $state ] ) ? $states[ $state ] : null;
	}
}
